#!/usr/bin/env python3
"""
StudyPrep Local AI Microservice (FastAPI)
Endpoints:
  - GET  /health
  - POST /ai/extract-layout  (PyMuPDF + optional DocLayout-YOLO -> JSON layout + cropped images)
  - POST /ai/tts             (edge-tts single & multi-speaker dialogue with 400ms pauses)
"""

import asyncio
import base64
import io
import os
import re
import sys
from typing import Any, Dict, List, Optional, Union

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

try:
    import edge_tts  # type: ignore[import-not-found]
except Exception:  # pragma: no cover
    edge_tts = None

try:
    from doclayout_yolo import YOLOv10  # type: ignore[import-not-found]
except Exception:  # pragma: no cover
    YOLOv10 = None

try:
    from pydub import AudioSegment  # type: ignore[import-not-found]
except Exception:  # pragma: no cover
    AudioSegment = None

import fitz  # PyMuPDF
from pdf_toeic_extract import extract_pdf  # type: ignore[import-not-found]

app = FastAPI(title="StudyPrep AI Worker", version="1.0.0")

# Minimal valid MPEG1 Layer3 128kbps 44.1kHz silent frame (~26ms per frame, 15 frames ≈ 392ms)
SILENT_MP3_FRAME = bytes.fromhex(
    "fffb90640000000000000000000000000000000000000000000000000000000000000000"
    + "00" * 381
)
SILENCE_400MS_MP3 = SILENT_MP3_FRAME * 15

SPEAKER_TURN_RE = re.compile(
    r"(?:^|\n|\s)((?:W|M|Woman|Man)(?:\d|\-[A-Za-z]+)?)\s*:\s*",
    re.IGNORECASE,
)


class ExtractLayoutRequest(BaseModel):
    pdf_path: str
    image_output_dir: str
    import_scope: str = "AUTO"


class TtsRequest(BaseModel):
    text: str = Field(..., min_length=1)
    mode: str = "single"  # single | dialogue
    rate: float = 1.0
    voices: Optional[Union[List[str], Dict[str, str]]] = None
    output_path: Optional[str] = None


def _rate_to_edge_str(rate: float) -> str:
    clamped = max(0.5, min(2.0, float(rate)))
    pct = int(round((clamped - 1.0) * 100))
    return f"{pct:+d}%"


def _resolve_voices(voices: Optional[Union[List[str], Dict[str, str]]]) -> Dict[str, str]:
    defaults = {
        "female": "en-US-JennyNeural",
        "male": "en-US-GuyNeural",
        "male2": "en-US-AndrewNeural",
    }
    if isinstance(voices, dict):
        return {
            "female": str(voices.get("female") or defaults["female"]),
            "male": str(voices.get("male") or defaults["male"]),
            "male2": str(voices.get("male2") or defaults["male2"]),
        }
    if isinstance(voices, list) and len(voices) > 0:
        return {
            "female": str(voices[0]),
            "male": str(voices[1]) if len(voices) > 1 else defaults["male"],
            "male2": str(voices[2]) if len(voices) > 2 else defaults["male2"],
        }
    return defaults


async def _synthesize_edge_chunk(text: str, voice: str, rate_str: str) -> bytes:
    if edge_tts is None:
        raise RuntimeError("edge-tts package is not installed")
    communicate = edge_tts.Communicate(text, voice, rate=rate_str)
    buf = io.BytesIO()
    async for chunk in communicate.stream():
        if chunk.get("type") == "audio":
            buf.write(chunk["data"])
    return buf.getvalue()


def _split_dialogue_turns(text: str, voice_map: Dict[str, str]) -> List[tuple]:
    cleaned = re.sub(r"---[\s\S]*$", "", text).strip()
    matches = list(SPEAKER_TURN_RE.finditer(cleaned))
    if not matches:
        return [(cleaned, voice_map["female"])]

    turns: List[tuple] = []
    preamble = cleaned[: matches[0].start()].strip()
    if preamble:
        turns.append((preamble, voice_map["female"]))

    for idx, m in enumerate(matches):
        end_pos = matches[idx + 1].start() if idx + 1 < len(matches) else len(cleaned)
        turn_text = cleaned[m.end() : end_pos].strip()
        if not turn_text:
            continue
        lbl = m.group(1).upper()
        if lbl.startswith("W"):
            voice = voice_map["female"]
        elif lbl == "M2":
            voice = voice_map["male2"]
        else:
            voice = voice_map["male"]
        turns.append((turn_text, voice))
    return turns or [(cleaned, voice_map["female"])]


def _concat_mp3_with_pause(segments: List[bytes], pause_ms: int = 400) -> bytes:
    valid_segments = [s for s in segments if s]
    if not valid_segments:
        return b""
    if len(valid_segments) == 1:
        return valid_segments[0]

    if AudioSegment is not None:
        try:
            combined = AudioSegment.empty()
            silence = AudioSegment.silent(duration=pause_ms)
            for idx, seg_bytes in enumerate(valid_segments):
                if idx > 0:
                    combined += silence
                combined += AudioSegment.from_file(io.BytesIO(seg_bytes), format="mp3")
            out = io.BytesIO()
            combined.export(out, format="mp3")
            return out.getvalue()
        except Exception:
            pass

    return SILENCE_400MS_MP3.join(valid_segments)


def _augment_with_doclayout_yolo(
    result: Dict[str, Any], pdf_path: str, image_output_dir: str
) -> Dict[str, Any]:
    weights_path = os.getenv("DOCLAYOUT_YOLO_WEIGHTS", "").strip()
    if YOLOv10 is None or not weights_path or not os.path.isfile(weights_path):
        return result

    try:
        model = YOLOv10(weights_path)
        doc = fitz.open(pdf_path)
        for page_info in result.get("pages", []):
            p_no = int(page_info.get("page_no", 1))
            if page_info.get("is_directions_or_example") or p_no < 1 or p_no > len(doc):
                continue
            f_page = doc[p_no - 1]
            pix = f_page.get_pixmap(dpi=130)
            from PIL import Image

            pil_img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
            preds = model.predict(pil_img, imgsz=1024, conf=0.35, verbose=False)
            if not preds:
                continue
            boxes = preds[0].boxes
            names = getattr(preds[0], "names", {})
            scale_x = float(f_page.rect.width) / max(1, pix.width)
            scale_y = float(f_page.rect.height) / max(1, pix.height)
            for b_idx, box in enumerate(boxes):
                cls_id = int(box.cls[0])
                label = str(names.get(cls_id, "")).lower()
                if label not in ("table", "figure"):
                    continue
                x0, y0, x1, y1 = [float(v) for v in box.xyxy[0].tolist()]
                crop = pil_img.crop((int(x0), int(y0), int(x1), int(y1)))
                if crop.width < 80 or crop.height < 80:
                    continue
                fname = f"yolo_p{p_no}_{label}_{b_idx + 1}.png"
                out_path = os.path.join(image_output_dir, fname)
                crop.save(out_path, format="PNG")
                page_info.setdefault("context_images", []).append(
                    {
                        "type": "context_image" if label == "table" else "listening_graphic",
                        "file_name": fname,
                        "path": out_path,
                        "page": p_no,
                        "x0": round(x0 * scale_x, 2),
                        "y0": round(y0 * scale_y, 2),
                        "x1": round(x1 * scale_x, 2),
                        "y1": round(y1 * scale_y, 2),
                    }
                )
    except Exception:
        return result

    return result


@app.get("/health")
def health() -> Dict[str, Any]:
    return {
        "ok": True,
        "doclayout_yolo": YOLOv10 is not None,
        "edge_tts": edge_tts is not None,
    }


@app.post("/ai/extract-layout")
def extract_layout(req: ExtractLayoutRequest) -> Dict[str, Any]:
    if not os.path.isfile(req.pdf_path):
        raise HTTPException(status_code=404, detail=f"PDF not found: {req.pdf_path}")

    os.makedirs(req.image_output_dir, exist_ok=True)
    result = extract_pdf(req.pdf_path, req.image_output_dir, req.import_scope)
    if result.get("error"):
        raise HTTPException(status_code=422, detail=str(result["error"]))

    return _augment_with_doclayout_yolo(result, req.pdf_path, req.image_output_dir)


@app.post("/ai/tts")
async def synthesize_tts(req: TtsRequest) -> Dict[str, Any]:
    if edge_tts is None:
        raise HTTPException(status_code=503, detail="edge-tts is not installed on worker")

    voice_map = _resolve_voices(req.voices)
    rate_str = _rate_to_edge_str(req.rate)
    mode = req.mode.strip().lower()

    if mode == "dialogue":
        turns = _split_dialogue_turns(req.text, voice_map)
        segments = await asyncio.gather(
            *[_synthesize_edge_chunk(t_text, t_voice, rate_str) for t_text, t_voice in turns]
        )
        mp3_bytes = _concat_mp3_with_pause(list(segments), pause_ms=400)
    else:
        mp3_bytes = await _synthesize_edge_chunk(req.text.strip(), voice_map["female"], rate_str)

    if not mp3_bytes:
        raise HTTPException(status_code=500, detail="Empty audio generated")

    if req.output_path:
        os.makedirs(os.path.dirname(os.path.abspath(req.output_path)), exist_ok=True)
        with open(req.output_path, "wb") as f_out:
            f_out.write(mp3_bytes)
        return {
            "ok": True,
            "output_path": req.output_path,
            "bytes": len(mp3_bytes),
        }

    return {
        "ok": True,
        "audio_base64": base64.b64encode(mp3_bytes).decode("ascii"),
        "bytes": len(mp3_bytes),
    }


if __name__ == "__main__":
    import uvicorn  # type: ignore[import-not-found]

    uvicorn.run(app, host="127.0.0.1", port=int(os.getenv("AI_WORKER_PORT", "8001")))
