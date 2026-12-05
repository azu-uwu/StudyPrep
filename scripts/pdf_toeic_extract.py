#!/usr/bin/env python3
"""
TOEIC PDF Layout Extractor (PyMuPDF + pdfplumber)
-------------------------------------------------
Extracts text blocks (with 2-column reading-order sorting), tables, and
embedded images (with bounding-box coordinates) from a TOEIC PDF booklet
or Answer/Transcript PDF.

Usage:
    python pdf_toeic_extract.py <pdf_path> <image_output_dir>
"""

import html
import json
import os
import re
import sys
import unicodedata
from typing import Any, Dict, List

try:
    import pymupdf as fitz  # type: ignore[import-not-found]
except ImportError:
    import fitz  # type: ignore[import-not-found]

import pdfplumber  # type: ignore[import-not-found]
from PIL import Image  # type: ignore[import-not-found]


def auto_crop_photo_box(pil_img: Image.Image) -> Image.Image:
    """
    Find the largest non-white rectangular content block in a Part 1 scan half-page
    (skipping the small question number '1.'..'6.' separated by whitespace above)
    and tight-crop around the photograph with 3px padding.
    """
    gray = pil_img.convert("L")
    w, h = gray.size
    if w < 100 or h < 100:
        return pil_img

    # Downsample to 200px width for fast (< 0.05s) bounding-box detection
    thumb_w = 200
    thumb_h = max(1, int(h * thumb_w / w))
    small = gray.resize((thumb_w, thumb_h))
    sw, sh = small.size
    scale_x = w / float(sw)
    scale_y = h / float(sh)
    pixels = small.load()

    # Count non-white pixels (RGB/L < 240) per row
    row_counts = []
    for y in range(sh):
        cnt = 0
        for x in range(sw):
            if pixels[x, y] < 240:
                cnt += 1
        row_counts.append(cnt)

    # Rows belonging to a photo have substantial horizontal density (>= 18% of width)
    min_row_dark = max(12, int(sw * 0.18))
    bands = []
    in_band = False
    band_start = 0
    gap_tol = 4
    gap_count = 0

    for y, cnt in enumerate(row_counts):
        if cnt >= min_row_dark:
            if not in_band:
                in_band = True
                band_start = y
            gap_count = 0
        elif in_band:
            gap_count += 1
            if gap_count > gap_tol:
                bands.append((band_start, y - gap_count))
                in_band = False
    if in_band:
        bands.append((band_start, sh - 1))

    if not bands:
        return pil_img

    # Pick the tallest vertical band (the actual photograph frame, not small text lines)
    best_y0, best_y1 = max(bands, key=lambda b: b[1] - b[0])
    if (best_y1 - best_y0) < int(sh * 0.25):
        return pil_img

    # Find horizontal bounds inside the chosen vertical band
    col_counts = []
    min_col_dark = max(4, int((best_y1 - best_y0) * 0.12))
    for x in range(sw):
        cnt = 0
        for y in range(best_y0, best_y1 + 1):
            if pixels[x, y] < 240:
                cnt += 1
        col_counts.append(cnt)

    active_cols = [x for x, c in enumerate(col_counts) if c >= min_col_dark]
    if not active_cols:
        return pil_img

    best_x0 = active_cols[0]
    best_x1 = active_cols[-1]

    pad = 3
    crop_x0 = max(0, int(best_x0 * scale_x) - pad)
    crop_y0 = max(0, int(best_y0 * scale_y) - pad)
    crop_x1 = min(w, int((best_x1 + 1) * scale_x) + pad)
    crop_y1 = min(h, int((best_y1 + 1) * scale_y) + pad)

    if (crop_x1 - crop_x0) < 200 or (crop_y1 - crop_y0) < 150:
        return pil_img

    return pil_img.crop((crop_x0, crop_y0, crop_x1, crop_y1))


def has_photograph_region(pil_img: Image.Image) -> bool:
    """
    Detect whether a half-page scan crop contains an actual Part 1 photograph
    (tall contiguous dense band >= 28% of half-page height) rather than Directions text.
    """
    gray = pil_img.convert("L")
    w, h = gray.size
    if w < 100 or h < 100:
        return False

    thumb_w = 200
    thumb_h = max(1, int(h * thumb_w / w))
    small = gray.resize((thumb_w, thumb_h))
    sw, sh = small.size
    pixels = small.load()

    min_row_dark = max(24, int(sw * 0.25))
    best_span = 0
    best_start = 0
    best_end = 0
    in_band = False
    band_start = 0
    gap_count = 0

    row_counts: List[int] = []
    for y in range(sh):
        cnt = 0
        for x in range(sw):
            if pixels[x, y] < 215:
                cnt += 1
        row_counts.append(cnt)
        if cnt >= min_row_dark:
            if not in_band:
                in_band = True
                band_start = y
            gap_count = 0
        elif in_band:
            gap_count += 1
            if gap_count > 0:
                span = (y - gap_count) - band_start
                if span > best_span:
                    best_span = span
                    best_start = band_start
                    best_end = y - gap_count
                in_band = False
    if in_band:
        span = (sh - 1) - band_start
        if span > best_span:
            best_span = span
            best_start = band_start
            best_end = sh - 1

    if best_span < int(sh * 0.28):
        return False

    avg_density = sum(row_counts[best_start : best_end + 1]) / max(1, (best_end - best_start + 1) * sw)
    return avg_density >= 0.30


WATERMARK_PATTERNS = [
    re.compile(r"Hien\s*Nhung\s*TOEIC", re.IGNORECASE),
    re.compile(r"Teach\s*By\s*Heart", re.IGNORECASE),
    re.compile(r"ETS\s*토익\s*정기시험[^\n]*", re.IGNORECASE),
    re.compile(r"\b(?:Hien|Nhung|Nh|Teach|By|Heart)\b(?=\s+(?:Hien|Nhung|Nh|Teach|By|Heart)\b)", re.IGNORECASE),
]


def build_html_table(rows_cells: List[List[str]]) -> str:
    """Convert cleaned table rows into a clean HTML <table class="table table-bordered table-sm my-2">."""
    if not rows_cells:
        return ""
    header = rows_cells[0]
    body = rows_cells[1:]
    parts = ['<table class="table table-bordered table-sm my-2">']
    parts.append("<thead><tr>" + "".join(f"<th>{html.escape(c)}</th>" for c in header) + "</tr></thead>")
    if body:
        parts.append("<tbody>")
        for r in body:
            parts.append("<tr>" + "".join(f"<td>{html.escape(c)}</td>" for c in r) + "</tr>")
        parts.append("</tbody>")
    parts.append("</table>")
    return "".join(parts)


def build_html_box(box_text: str) -> str:
    """Convert a framed single-cell document box (Email, Review, Notice, Form) into a clean HTML table."""
    escaped = html.escape(box_text.strip())
    escaped = escaped.replace("\r\n", "\n").replace("\r", "\n").replace("\n", "<br>")
    return f'<table class="table table-bordered my-2"><tbody><tr><td>{escaped}</td></tr></tbody></table>'


def _boxes_overlap_ratio(a: tuple, b: tuple) -> float:
    ax0, ay0, ax1, ay1 = a
    bx0, by0, bx1, by1 = b
    ix0 = max(ax0, bx0)
    iy0 = max(ay0, by0)
    ix1 = min(ax1, bx1)
    iy1 = min(ay1, by1)
    if ix1 <= ix0 or iy1 <= iy0:
        return 0.0
    inter = (ix1 - ix0) * (iy1 - iy0)
    area_a = max(1.0, (ax1 - ax0) * (ay1 - ay0))
    return inter / area_a


def detect_vector_boxes(
    f_page: Any,
    sorted_blocks: List[Dict[str, Any]],
    existing_tables: List[Dict[str, Any]],
    page_width: float,
    page_height: float,
) -> List[Dict[str, Any]]:
    """
    Layer 2: Detect framed document boxes (Email, Web Review, Notice, Form, Receipt)
    via PyMuPDF page.get_drawings() rectangles (width > 180pt, height > 60pt).
    """
    try:
        drawings = f_page.get_drawings()
    except Exception:
        return []

    candidate_rects: List[tuple] = []
    for d in drawings:
        rect = d.get("rect")
        if rect is not None:
            rw = float(rect.width)
            rh = float(rect.height)
            if rw > 180.0 and rh > 60.0 and not (rw >= page_width * 0.94 and rh >= page_height * 0.90):
                candidate_rects.append((float(rect.x0), float(rect.y0), float(rect.x1), float(rect.y1)))
            continue
        for item in d.get("items", ()):
            if item[0] == "re":
                r = item[1]
                rw = float(r.width)
                rh = float(r.height)
                if rw > 180.0 and rh > 60.0 and not (rw >= page_width * 0.94 and rh >= page_height * 0.90):
                    candidate_rects.append((float(r.x0), float(r.y0), float(r.x1), float(r.y1)))

    if not candidate_rects:
        return []

    # Sort largest outer boxes first and deduplicate nested/near-duplicate borders
    candidate_rects.sort(key=lambda r: (r[2] - r[0]) * (r[3] - r[1]), reverse=True)
    deduped_rects: List[tuple] = []
    for rect in candidate_rects:
        if any(_boxes_overlap_ratio(rect, kept) >= 0.75 for kept in deduped_rects):
            continue
        if any(_boxes_overlap_ratio(rect, (t["x0"], t["y0"], t["x1"], t["y1"])) >= 0.55 for t in existing_tables):
            continue
        deduped_rects.append(rect)

    boxes_out: List[Dict[str, Any]] = []
    for idx, (bx0, by0, bx1, by1) in enumerate(deduped_rects):
        inner_blocks = []
        for b in sorted_blocks:
            cx = (b["x0"] + b["x1"]) / 2.0
            cy = (b["y0"] + b["y1"]) / 2.0
            if (bx0 - 4.0) <= cx <= (bx1 + 4.0) and (by0 - 4.0) <= cy <= (by1 + 4.0):
                inner_blocks.append(b)
        if not inner_blocks:
            continue

        box_text = "\n".join(b["text"].strip() for b in inner_blocks if b["text"].strip()).strip()
        if not box_text:
            continue
        # Skip boxes that actually wrap a question stem + options instead of a passage
        if re.search(r"(?:^|\n)\s*\d{3}\s*[\.\)]\s+.*\(\s*A\s*\)", box_text, re.DOTALL):
            continue

        lines = [ln.strip() for ln in box_text.splitlines() if ln.strip()]
        boxes_out.append(
            {
                "table_index": len(existing_tables) + idx,
                "kind": "box",
                "x0": round(bx0, 2),
                "y0": round(by0, 2),
                "x1": round(bx1, 2),
                "y1": round(by1, 2),
                "rows": lines,
                "rows_matrix": [[box_text]],
                "text": box_text,
                "html": build_html_box(box_text),
            }
        )

    return boxes_out


def clean_watermark_text(text: str) -> str:
    """Normalize Unicode NFKC (fixing broken ligatures fi/fl) and remove repeating watermarks."""
    cleaned = unicodedata.normalize("NFKC", text).replace("\u200b", "")
    for pat in WATERMARK_PATTERNS:
        cleaned = pat.sub("", cleaned)
    cleaned = re.sub(r"[ \t]{2,}", " ", cleaned)
    return cleaned.strip()


def detect_two_column(blocks: List[Dict[str, Any]], page_width: float) -> bool:
    """Detect whether a page uses a two-column layout based on block x-coordinates."""
    if len(blocks) < 4 or page_width <= 0:
        return False

    split_x = page_width * 0.48
    left_blocks = [b for b in blocks if b["x0"] < split_x and b["x1"] <= page_width * 0.56]
    right_blocks = [b for b in blocks if b["x0"] >= split_x]

    return len(left_blocks) >= 2 and len(right_blocks) >= 2


def sort_blocks_reading_order(
    blocks: List[Dict[str, Any]], page_width: float, is_two_column: bool
) -> List[Dict[str, Any]]:
    """Sort blocks in natural reading order (left column x0 < 0.48*W first, then right column)."""
    if not is_two_column:
        return sorted(blocks, key=lambda b: (round(b["y0"], 1), round(b["x0"], 1)))

    split_x = page_width * 0.48
    header_blocks = []
    left_blocks = []
    right_blocks = []

    for b in blocks:
        # Full-width banners / headers (e.g., "Questions 147-150 refer to...")
        if b["x0"] < page_width * 0.42 and b["x1"] > page_width * 0.58:
            header_blocks.append(b)
        elif b["x0"] < split_x:
            left_blocks.append(b)
        else:
            right_blocks.append(b)

    header_blocks.sort(key=lambda b: round(b["y0"], 1))
    left_blocks.sort(key=lambda b: (round(b["y0"], 1), round(b["x0"], 1)))
    right_blocks.sort(key=lambda b: (round(b["y0"], 1), round(b["x0"], 1)))

    top_y = min([b["y0"] for b in left_blocks + right_blocks], default=99999.0)
    top_headers = [b for b in header_blocks if b["y0"] <= top_y + 15]
    other_headers = [b for b in header_blocks if b["y0"] > top_y + 15]

    for b in left_blocks:
        b["column"] = "left"
    for b in right_blocks:
        b["column"] = "right"
    for b in top_headers + other_headers:
        b["column"] = "full"

    return top_headers + left_blocks + right_blocks + other_headers


def join_wrapped_reading_group_headers(blocks: List[Dict[str, Any]]) -> List[Dict[str, Any]]:
    """Keep split Questions N-M refer to headers intact across text lines and adjacent blocks."""
    normalized_blocks = [dict(block) for block in blocks]

    for block in normalized_blocks:
        text = str(block.get("text", ""))
        text = re.sub(
            r"(?im)^\s*(Questions?\s+\d{3}\s*[-–—])\s*[\r\n]+\s*(\d{3}\s+refer\s+to\b)",
            r"\1\2",
            text,
        )
        text = re.sub(
            r"(?im)^\s*(Questions?)\s*[\r\n]+\s*(\d{3}\s*[-–—]\s*\d{3}\s+refer\s+to\b)",
            r"\1 \2",
            text,
        )
        block["text"] = text

    for index in range(1, len(normalized_blocks)):
        previous_text = str(normalized_blocks[index - 1].get("text", ""))
        current_text = str(normalized_blocks[index].get("text", ""))
        previous_match = re.search(
            r"(?is)(Questions?\s+\d{3}\s*[-–—]\s*)$",
            previous_text,
        )
        current_match = re.match(r"(?is)^\s*(\d{3}\s+refer\s+to\b.*)$", current_text)
        if previous_match is None:
            previous_match = re.search(r"(?is)(Questions?)\s*$", previous_text)
            current_match = re.match(r"(?is)^\s*(\d{3}\s*[-–—]\s*\d{3}\s+refer\s+to\b.*)$", current_text)

        if previous_match is None or current_match is None:
            continue

        previous_text = previous_text[:previous_match.start()] + previous_match.group(1)
        normalized_blocks[index - 1]["text"] = previous_text + " " + current_match.group(1)
        normalized_blocks[index]["text"] = current_text[current_match.end():].lstrip()

    return [block for block in normalized_blocks if str(block.get("text", "")).strip()]


def has_table_grid_lines(f_page: Any, min_lines: int = 4) -> bool:
    """Fast PyMuPDF check for >= 4 horizontal/vertical table lines before calling pdfplumber."""
    try:
        drawings = f_page.get_drawings()
    except Exception:
        return True

    hv_lines = 0
    for d in drawings:
        for item in d.get("items", ()):
            kind = item[0]
            if kind == "l":
                p1, p2 = item[1], item[2]
                dx = abs(p1.x - p2.x)
                dy = abs(p1.y - p2.y)
                if (dy <= 1.5 and dx >= 12.0) or (dx <= 1.5 and dy >= 12.0):
                    hv_lines += 1
            elif kind == "re":
                rect = item[1]
                w = abs(rect.width)
                h = abs(rect.height)
                if w >= 12.0 and h >= 8.0:
                    hv_lines += 4
                elif (h <= 2.0 and w >= 12.0) or (w <= 2.0 and h >= 12.0):
                    hv_lines += 1
            if hv_lines >= min_lines:
                return True

    return hv_lines >= min_lines


PART6_7_START_RE = re.compile(
    r"(?:Questions?\s+1(?:3[1-9]|[4-9]\d|200)\b|\b1(?:3[1-9]|[4-9]\d)\s*[\.\)]|\bPART\s*[67]\b)",
    re.IGNORECASE,
)
PART7_START_RE = re.compile(r"(?:Questions?\s+147\b|\b147\s*[\.\)]|\bPART\s*7\b)", re.IGNORECASE)
PRE_PART7_BOOKLET_RE = re.compile(
    r"(?:\bPART\s*[1-6]\b|Questions?\s+(?:3[2-9]|[4-9]\d|1[0-3]\d|14[0-6])\s*[-–—]|\b10[1-9]\s*[\.\)]|\b1[1-4]\d\s*[\.\)])",
    re.IGNORECASE,
)
ANSWER_SCRIPT_TABLE_RE = re.compile(
    r"(?:\bS?STT\b|Transcript|Đáp\s*án|Giải\s*thích|Answer\s*Key|SCRIPT\s+AND\s+KEY|\bSCRIPT\b.*\bKEY\b)",
    re.IGNORECASE,
)


def _merge_nearby_bboxes(bboxes: List[tuple], gap: float = 8.0) -> List[tuple]:
    """Merge overlapping or adjacent bounding boxes (within `gap` pt) into unified regions."""
    if not bboxes:
        return []
    rects = list(bboxes)
    merged = True
    while merged:
        merged = False
        next_rects: List[tuple] = []
        used = [False] * len(rects)
        for i in range(len(rects)):
            if used[i]:
                continue
            ax0, ay0, ax1, ay1 = rects[i]
            used[i] = True
            changed = True
            while changed:
                changed = False
                for j in range(len(rects)):
                    if used[j]:
                        continue
                    bx0, by0, bx1, by1 = rects[j]
                    if not (ax1 + gap < bx0 or bx1 + gap < ax0 or ay1 + gap < by0 or by1 + gap < ay0):
                        ax0 = min(ax0, bx0)
                        ay0 = min(ay0, by0)
                        ax1 = max(ax1, bx1)
                        ay1 = max(ay1, by1)
                        used[j] = True
                        changed = True
                        merged = True
            next_rects.append((ax0, ay0, ax1, ay1))
        rects = next_rects
    return rects


def _bbox_iou(a: tuple, b: tuple) -> float:
    ax0, ay0, ax1, ay1 = a
    bx0, by0, bx1, by1 = b
    ix0 = max(ax0, bx0)
    iy0 = max(ay0, by0)
    ix1 = min(ax1, bx1)
    iy1 = min(ay1, by1)
    if ix1 <= ix0 or iy1 <= iy0:
        return 0.0
    inter = (ix1 - ix0) * (iy1 - iy0)
    area_a = max(1.0, (ax1 - ax0) * (ay1 - ay0))
    area_b = max(1.0, (bx1 - bx0) * (by1 - by0))
    return inter / max(1.0, area_a + area_b - inter)


def detect_scan_table_boxes(f_page: Any, dpi: int = 100) -> List[tuple]:
    """Detect closed rectangular black-bordered tables/forms on a scanned PDF page."""
    scale = 72.0 / dpi
    pix = f_page.get_pixmap(dpi=dpi, colorspace=fitz.csGRAY)
    W, H = pix.width, pix.height
    samples = pix.samples

    y_min = int(H * 0.07)
    y_max = int(H * 0.93)
    x_min = int(W * 0.03)
    x_max = int(W * 0.97)
    min_w = int(W * 0.40)
    min_h = int(H * 0.08)
    max_h = int(H * 0.65)
    thresh = 195

    h_segs: List[tuple] = []
    band_h = 4
    y = y_min
    while y < y_max - band_h:
        run_start = None
        gap = 0
        for x in range(x_min, x_max):
            is_dark = False
            for dy in range(band_h):
                if samples[(y + dy) * W + x] < thresh:
                    is_dark = True
                    break
            if is_dark:
                if run_start is None:
                    run_start = x
                gap = 0
            else:
                if run_start is not None:
                    gap += 1
                    if gap > 3:
                        run_end = x - gap
                        if run_end - run_start + 1 >= min_w:
                            h_segs.append((y + band_h // 2, run_start, run_end))
                        run_start = None
                        gap = 0
        if run_start is not None:
            run_end = x_max - 1 - gap
            if run_end - run_start + 1 >= min_w:
                h_segs.append((y + band_h // 2, run_start, run_end))
        y += 2

    merged_h: List[tuple] = []
    for cy, x0, x1 in h_segs:
        if merged_h and abs(cy - merged_h[-1][0]) <= 6 and abs(x0 - merged_h[-1][1]) <= 18 and abs(x1 - merged_h[-1][2]) <= 18:
            py, px0, px1 = merged_h[-1]
            merged_h[-1] = (cy, min(px0, x0), max(px1, x1))
        else:
            merged_h.append((cy, x0, x1))

    if len(merged_h) < 2:
        return []

    def has_vert_line(x_target: int, y0: int, y1: int) -> bool:
        height = y1 - y0 + 1
        if height <= 0:
            return False
        lx0 = max(0, x_target - 10)
        lx1 = min(W - 1, x_target + 10)
        dark_rows = 0
        for yy in range(y0, y1 + 1):
            row_off = yy * W
            for cx in range(lx0, lx1 + 1):
                if samples[row_off + cx] < thresh:
                    dark_rows += 1
                    break
        return dark_rows >= height * 0.72

    candidates: List[tuple] = []
    n = len(merged_h)
    for i in range(n):
        y0, x0_a, x1_a = merged_h[i]
        for j in range(n - 1, i, -1):
            y1, x0_b, x1_b = merged_h[j]
            bh = y1 - y0
            if bh < min_h:
                break
            if bh > max_h:
                continue
            if abs(x0_a - x0_b) > 22 or abs(x1_a - x1_b) > 22:
                continue
            bx0 = min(x0_a, x0_b)
            bx1 = max(x1_a, x1_b)
            bw = bx1 - bx0
            if bw < min_w:
                continue
            if bw > W * 0.85 and bh > H * 0.85:
                continue
            if has_vert_line(bx0, y0, y1) and has_vert_line(bx1, y0, y1):
                candidates.append((bx0 * scale, y0 * scale, bx1 * scale, y1 * scale))

    candidates.sort(key=lambda b: (b[2] - b[0]) * (b[3] - b[1]), reverse=True)
    kept: List[tuple] = []
    for c in candidates:
        cx0, cy0, cx1, cy1 = c
        c_area = max(1.0, (cx1 - cx0) * (cy1 - cy0))
        skip = False
        for kx0, ky0, kx1, ky1 in kept:
            if cx0 >= kx0 - 10 and cy0 >= ky0 - 10 and cx1 <= kx1 + 10 and cy1 <= ky1 + 10:
                skip = True
                break
            ix0, iy0 = max(cx0, kx0), max(cy0, ky0)
            ix1, iy1 = min(cx1, kx1), min(cy1, ky1)
            if ix1 > ix0 and iy1 > iy0:
                inter = (ix1 - ix0) * (iy1 - iy0)
                k_area = max(1.0, (kx1 - kx0) * (ky1 - ky0))
                if inter / min(c_area, k_area) > 0.45:
                    skip = True
                    break
        if not skip:
            kept.append(c)
    kept.sort(key=lambda b: (b[1], b[0]))
    return kept


def _extract_plumber_tables_with_settings(
    p_page: Any,
    table_settings: Dict[str, Any],
    page_width: float,
    page_height: float,
    min_rows: int = 1,
    min_cols: int = 1,
) -> List[Dict[str, Any]]:
    if p_page is None:
        return []
    out: List[Dict[str, Any]] = []
    try:
        found = p_page.find_tables(table_settings=table_settings) or []
    except Exception:
        return []

    for tbl in found:
        rows = tbl.extract() or []
        cleaned_rows = []
        cleaned_cell_matrix: List[List[str]] = []
        for row in rows:
            cells = []
            for cell in row:
                cell_lines = [
                    clean_watermark_text(" ".join(ln.split()))
                    for ln in str(cell or "").replace("\u200b", "").splitlines()
                ]
                cell_lines = [ln for ln in cell_lines if ln]
                cells.append("\n".join(cell_lines))
            if any(cells):
                cleaned_rows.append(" | ".join(cells))
                cleaned_cell_matrix.append(cells)
        if not cleaned_rows:
            continue
        col_count = max((len(r) for r in cleaned_cell_matrix), default=0)
        if len(cleaned_cell_matrix) < min_rows or col_count < min_cols:
            continue
        bbox = tbl.bbox or (0, 0, page_width, page_height)
        bw = float(bbox[2]) - float(bbox[0])
        if min_cols >= 2 and (bw < 120.0 or bw > page_width * 0.94):
            continue
        out.append(
            {
                "kind": "table",
                "x0": round(float(bbox[0]), 2),
                "y0": round(float(bbox[1]), 2),
                "x1": round(float(bbox[2]), 2),
                "y1": round(float(bbox[3]), 2),
                "rows": cleaned_rows,
                "rows_matrix": cleaned_cell_matrix,
                "text": "\n".join(cleaned_rows),
                "html": build_html_table(cleaned_cell_matrix),
            }
        )
    return out


def extract_reading_structured_regions(
    f_page: Any,
    p_page: Any,
    sorted_blocks: List[Dict[str, Any]],
    page_width: float,
    page_height: float,
    is_two_col: bool,
) -> tuple:
    """
    3-layer general-purpose structured region detector for Reading pages (IoU > 0.5 exclusion):
      Layer 1: Full-grid tables (lines + lines)
      Layer 2: Borderless-column tables (text + lines, >= 3 rows & >= 2 cols)
      Layer 3: Boxed passages via PyMuPDF get_drawings() (width >= 180pt, height >= 55pt, area < 85% page)
    Deduplicates inner text_blocks and sorts regions in reading order.
    """
    regions: List[Dict[str, Any]] = []
    region_bboxes: List[tuple] = []

    def _add_if_distinct(reg: Dict[str, Any]) -> None:
        bbox = (float(reg["x0"]), float(reg["y0"]), float(reg["x1"]), float(reg["y1"]))
        if any(_bbox_iou(bbox, kept) > 0.5 for kept in region_bboxes):
            return
        region_bboxes.append(bbox)
        reg["table_index"] = len(regions)
        regions.append(reg)

    # Layer 1: lines + lines (prefer PyMuPDF C++ find_tables, fallback to pdfplumber)
    layer1_tables: List[Dict[str, Any]] = []
    if hasattr(f_page, "find_tables"):
        try:
            tf = f_page.find_tables(strategy="lines", snap_tolerance=4, join_tolerance=4)
            for tbl in (getattr(tf, "tables", []) or []):
                rows = tbl.extract() or []
                cleaned_rows = []
                cleaned_cell_matrix: List[List[str]] = []
                for row in rows:
                    cells = []
                    for cell in row:
                        cell_lines = [
                            clean_watermark_text(" ".join(ln.split()))
                            for ln in str(cell or "").replace("\u200b", "").splitlines()
                        ]
                        cell_lines = [ln for ln in cell_lines if ln]
                        cells.append("\n".join(cell_lines))
                    if any(cells):
                        cleaned_rows.append(" | ".join(cells))
                        cleaned_cell_matrix.append(cells)
                if cleaned_rows:
                    bbox = tbl.bbox or (0, 0, page_width, page_height)
                    layer1_tables.append(
                        {
                            "kind": "table",
                            "x0": round(float(bbox[0]), 2),
                            "y0": round(float(bbox[1]), 2),
                            "x1": round(float(bbox[2]), 2),
                            "y1": round(float(bbox[3]), 2),
                            "rows": cleaned_rows,
                            "rows_matrix": cleaned_cell_matrix,
                            "text": "\n".join(cleaned_rows),
                            "html": build_html_table(cleaned_cell_matrix),
                        }
                    )
        except Exception:
            layer1_tables = []
    else:
        layer1_tables = _extract_plumber_tables_with_settings(
            p_page,
            {"vertical_strategy": "lines", "horizontal_strategy": "lines", "snap_tolerance": 4, "join_tolerance": 4},
            page_width,
            page_height,
        )

    for reg in layer1_tables:
        _add_if_distinct(reg)

    # Layer 2: text + lines (>= 3 rows & >= 2 cols) via pdfplumber outside Layer 1
    layer2_tables = _extract_plumber_tables_with_settings(
        p_page,
        {"vertical_strategy": "text", "horizontal_strategy": "lines", "snap_tolerance": 5, "join_tolerance": 5},
        page_width,
        page_height,
        min_rows=3,
        min_cols=2,
    )
    for reg in layer2_tables:
        _add_if_distinct(reg)

    # Layer 3: Boxed passages via fitz page.get_drawings() (width >= 180pt, height >= 55pt, area < 85% page)
    page_area = max(1.0, page_width * page_height)
    try:
        drawings = f_page.get_drawings()
    except Exception:
        drawings = []

    box_rects: List[tuple] = []
    for d in drawings:
        rect = d.get("rect")
        if rect is not None:
            rw = float(rect.width)
            rh = float(rect.height)
            if rw >= 180.0 and rh >= 55.0 and (rw * rh) < (page_area * 0.85):
                box_rects.append((float(rect.x0), float(rect.y0), float(rect.x1), float(rect.y1)))
            continue
        for item in d.get("items", ()):
            if item[0] == "re":
                r = item[1]
                rw = float(r.width)
                rh = float(r.height)
                if rw >= 180.0 and rh >= 55.0 and (rw * rh) < (page_area * 0.85):
                    box_rects.append((float(r.x0), float(r.y0), float(r.x1), float(r.y1)))

    box_rects.sort(key=lambda r: (r[2] - r[0]) * (r[3] - r[1]), reverse=True)
    for bx0, by0, bx1, by1 in box_rects:
        if any(_bbox_iou((bx0, by0, bx1, by1), kept) > 0.5 for kept in region_bboxes):
            continue
        inner_blocks = [
            b
            for b in sorted_blocks
            if (bx0 - 4.0) <= ((b["x0"] + b["x1"]) / 2.0) <= (bx1 + 4.0)
            and (by0 - 4.0) <= ((b["y0"] + b["y1"]) / 2.0) <= (by1 + 4.0)
        ]
        if not inner_blocks:
            continue
        box_text = "\n".join(b["text"].strip() for b in inner_blocks if b["text"].strip()).strip()
        if not box_text or re.search(r"(?:^|\n)\s*\d{3}\s*[\.\)]\s+.*\(\s*A\s*\)", box_text, re.DOTALL):
            continue
        lines = [ln.strip() for ln in box_text.splitlines() if ln.strip()]
        _add_if_distinct(
            {
                "kind": "box",
                "x0": round(bx0, 2),
                "y0": round(by0, 2),
                "x1": round(bx1, 2),
                "y1": round(by1, 2),
                "rows": lines,
                "rows_matrix": [[box_text]],
                "text": box_text,
                "html": build_html_box(box_text),
            }
        )

    if not regions:
        return [], sorted_blocks

    # Sort regions in reading order (full -> left -> right, then y0)
    split_x = page_width * 0.48

    def _reg_sort_key(reg: Dict[str, Any]) -> tuple:
        rx0, ry0, rx1 = float(reg["x0"]), float(reg["y0"]), float(reg["x1"])
        if not is_two_col:
            return (0, round(ry0, 1), round(rx0, 1))
        if rx0 < page_width * 0.42 and rx1 > page_width * 0.58:
            return (0, round(ry0, 1), round(rx0, 1))
        if rx0 < split_x:
            return (1, round(ry0, 1), round(rx0, 1))
        return (2, round(ry0, 1), round(rx0, 1))

    regions.sort(key=_reg_sort_key)
    for idx, reg in enumerate(regions):
        reg["table_index"] = idx

    # Deduplicate text_blocks whose center falls inside any structured_region
    remaining_blocks = []
    for b in sorted_blocks:
        cx = (b["x0"] + b["x1"]) / 2.0
        cy = (b["y0"] + b["y1"]) / 2.0
        if any((rx0 - 4.0) <= cx <= (rx1 + 4.0) and (ry0 - 4.0) <= cy <= (ry1 + 4.0) for rx0, ry0, rx1, ry1 in region_bboxes):
            continue
        remaining_blocks.append(b)

    return regions, remaining_blocks


def extract_reading_context_images(
    f_page: Any,
    sorted_blocks: List[Dict[str, Any]],
    image_output_dir: str,
    page_no: int,
    page_width: float,
    page_height: float,
    is_two_col: bool,
    xref_page_counts: Dict[int, int],
    total_pages: int,
) -> tuple:
    """
    Detect enclosed vector boxes/table grids & embedded raster figures in Reading Part 6-7,
    crop each to a crisp 180-DPI PNG (`r_p{page}_ctx{idx}.png`), and deduplicate inner text blocks.
    Returns (context_images_out, remaining_blocks).
    """
    raw_bboxes: List[tuple] = []
    page_area = max(1.0, page_width * page_height)

    try:
        drawings = f_page.get_drawings()
    except Exception:
        drawings = []

    h_segs: List[tuple] = []
    v_segs: List[tuple] = []

    for d in drawings:
        rect = d.get("rect")
        if rect is not None:
            rw = float(rect.width)
            rh = float(rect.height)
            if rw >= 150.0 and rh >= 50.0 and (rw * rh) < (page_area * 0.90):
                raw_bboxes.append((float(rect.x0), float(rect.y0), float(rect.x1), float(rect.y1)))
        for item in d.get("items", ()):
            kind = item[0]
            if kind == "re":
                r = item[1]
                rw = float(r.width)
                rh = float(r.height)
                if rw >= 150.0 and rh >= 50.0 and (rw * rh) < (page_area * 0.90):
                    raw_bboxes.append((float(r.x0), float(r.y0), float(r.x1), float(r.y1)))
            elif kind == "l":
                p1, p2 = item[1], item[2]
                dx = abs(p1.x - p2.x)
                dy = abs(p1.y - p2.y)
                if dy <= 1.5 and dx >= 40.0:
                    h_segs.append((min(p1.x, p2.x), min(p1.y, p2.y), max(p1.x, p2.x), max(p1.y, p2.y)))
                elif dx <= 1.5 and dy >= 40.0:
                    v_segs.append((min(p1.x, p2.x), min(p1.y, p2.y), max(p1.x, p2.x), max(p1.y, p2.y)))

    # Group intersecting/nearby horizontal + vertical segments into enclosed grid bboxes
    if len(h_segs) >= 2 and len(v_segs) >= 2:
        grid_candidates = _merge_nearby_bboxes(h_segs + v_segs, gap=6.0)
        for gx0, gy0, gx1, gy1 in grid_candidates:
            gw = gx1 - gx0
            gh = gy1 - gy0
            if gw >= 120.0 and gh >= 80.0 and (gw * gh) < (page_area * 0.90):
                raw_bboxes.append((gx0, gy0, gx1, gy1))

    # Also include non-repeating embedded raster figures in Reading Part 6-7
    try:
        for img_info in f_page.get_images(full=True):
            xref = img_info[0]
            if total_pages >= 3 and xref_page_counts.get(xref, 0) >= 3:
                continue
            for r in f_page.get_image_rects(xref):
                rw = float(r.width)
                rh = float(r.height)
                if rw >= 150.0 and rh >= 50.0 and (rw * rh) < (page_area * 0.90):
                    raw_bboxes.append((float(r.x0), float(r.y0), float(r.x1), float(r.y1)))
    except Exception:
        pass

    if not raw_bboxes:
        return [], sorted_blocks

    merged_bboxes = _merge_nearby_bboxes(raw_bboxes, gap=8.0)
    context_images_out: List[Dict[str, Any]] = []
    accepted_bboxes: List[tuple] = []
    split_x = page_width * 0.48

    # Sort merged boxes in reading order (full -> left -> right, then y0)
    def _box_sort_key(box: tuple) -> tuple:
        bx0, by0, bx1, _by1 = box
        if not is_two_col:
            return (0, round(by0, 1), round(bx0, 1))
        if bx0 < page_width * 0.42 and bx1 > page_width * 0.58:
            return (0, round(by0, 1), round(bx0, 1))
        if bx0 < split_x:
            return (1, round(by0, 1), round(bx0, 1))
        return (2, round(by0, 1), round(bx0, 1))

    merged_bboxes.sort(key=_box_sort_key)

    ctx_idx = 0
    for bx0, by0, bx1, by1 in merged_bboxes:
        pad_x0 = max(0.0, bx0 - 4.0)
        pad_y0 = max(0.0, by0 - 4.0)
        pad_x1 = min(page_width, bx1 + 4.0)
        pad_y1 = min(page_height, by1 + 4.0)

        inner_texts = []
        for b in sorted_blocks:
            cx = (b["x0"] + b["x1"]) / 2.0
            cy = (b["y0"] + b["y1"]) / 2.0
            if pad_x0 <= cx <= pad_x1 and pad_y0 <= cy <= pad_y1:
                inner_texts.append(b["text"])
        combined_inner = "\n".join(inner_texts).strip()
        if combined_inner and re.search(r"(?:^|\n)\s*\d{3}\s*[\.\)]\s+.*\(\s*A\s*\)", combined_inner, re.DOTALL):
            continue

        try:
            clip_rect = fitz.Rect(pad_x0, pad_y0, pad_x1, pad_y1)
            pix = f_page.get_pixmap(clip=clip_rect, dpi=130)
            if pix.width < 100 or pix.height < 40:
                continue
            ctx_idx += 1
            file_name = f"r_p{page_no}_ctx{ctx_idx}.png"
            out_path = os.path.join(image_output_dir, file_name)
            pix.save(out_path)
        except Exception:
            continue

        col = "single"
        if is_two_col:
            if pad_x0 < page_width * 0.42 and pad_x1 > page_width * 0.58:
                col = "full"
            elif pad_x0 < split_x:
                col = "left"
            else:
                col = "right"

        bbox_arr = [round(pad_x0, 2), round(pad_y0, 2), round(pad_x1, 2), round(pad_y1, 2)]
        accepted_bboxes.append((pad_x0, pad_y0, pad_x1, pad_y1))
        context_images_out.append(
            {
                "type": "context_image",
                "file_name": file_name,
                "path": out_path,
                "page": page_no,
                "col": col,
                "x0": bbox_arr[0],
                "y0": bbox_arr[1],
                "x1": bbox_arr[2],
                "y1": bbox_arr[3],
                "bbox": bbox_arr,
            }
        )

    if not accepted_bboxes:
        return [], sorted_blocks

    remaining_blocks = []
    for b in sorted_blocks:
        cx = (b["x0"] + b["x1"]) / 2.0
        cy = (b["y0"] + b["y1"]) / 2.0
        if any(ax0 <= cx <= ax1 and ay0 <= cy <= ay1 for ax0, ay0, ax1, ay1 in accepted_bboxes):
            continue
        remaining_blocks.append(b)

    return context_images_out, remaining_blocks


def extract_pdf(pdf_path: str, image_output_dir: str, scope: str = "AUTO") -> Dict[str, Any]:
    os.makedirs(image_output_dir, exist_ok=True)
    scope_upper = scope.strip().upper()
    skip_all_images = scope_upper in ("READING", "ANSWER")

    try:
        fitz_doc = fitz.open(pdf_path)
    except Exception as exc:
        print(
            json.dumps(
                {
                    "error_code": "PDF_OPEN_FAILED",
                    "error": f"Không thể mở file PDF: {exc}",
                },
                ensure_ascii=False,
            ),
            file=sys.stderr,
        )
        sys.exit(1)

    if getattr(fitz_doc, "needs_pass", False):
        fitz_doc.close()
        print(
            json.dumps(
                {
                    "error_code": "PDF_PASSWORD_PROTECTED",
                    "error": "File PDF đang được bảo vệ bằng mật khẩu hoặc mã hóa, vui lòng mở khóa PDF hoặc chuyển sang file .docx.",
                },
                ensure_ascii=False,
            ),
            file=sys.stderr,
        )
        sys.exit(2)

    plumber_doc = None
    pages_out: List[Dict[str, Any]] = []
    xref_page_counts: Dict[int, int] = {}
    reached_part6_or_7 = False
    reached_part7 = False
    part1_photo_count = 0

    # Pre-scan image xref frequency only when image extraction is enabled (skip ANSWER)
    if scope_upper != "ANSWER":
        for page_index in range(len(fitz_doc)):
            page_xrefs = {info[0] for info in fitz_doc[page_index].get_images(full=True)}
            for xr in page_xrefs:
                xref_page_counts[xr] = xref_page_counts.get(xr, 0) + 1

    try:
        for page_index in range(len(fitz_doc)):
            page_no = page_index + 1
            f_page = fitz_doc[page_index]

            page_width = float(f_page.rect.width)
            page_height = float(f_page.rect.height)

            # 1. Extract text blocks via PyMuPDF
            raw_blocks = f_page.get_text("blocks")
            text_blocks: List[Dict[str, Any]] = []
            for b in raw_blocks:
                # block tuple: (x0, y0, x1, y1, text, block_no, block_type)
                if len(b) < 7 or b[6] != 0:
                    continue
                bx0, by0, bx1, by1 = float(b[0]), float(b[1]), float(b[2]), float(b[3])
                text = clean_watermark_text(b[4] or "")
                if not text:
                    continue
                # Filter top/bottom 7% page margin headers/footers
                in_margin_band = page_height > 0 and (by1 <= page_height * 0.07 or by0 >= page_height * 0.93)
                if in_margin_band and (
                    len(text) <= 80
                    or re.search(r"(?:GO\s+ON\s+TO\s+THE\s+NEXT\s+PAGE|ETS\s+\d{4}|ACTUAL\s+TEST|\bPage\s*\d+|\b\d{1,3}\s*$)", text, re.IGNORECASE)
                ):
                    continue
                text_blocks.append(
                    {
                        "x0": round(bx0, 2),
                        "y0": round(by0, 2),
                        "x1": round(bx1, 2),
                        "y1": round(by1, 2),
                        "text": text,
                        "column": "single",
                    }
                )

            is_two_col = detect_two_column(text_blocks, page_width)
            sorted_blocks = sort_blocks_reading_order(text_blocks, page_width, is_two_col)
            sorted_blocks = join_wrapped_reading_group_headers(sorted_blocks)

            # Check whether this page is a Part 1 Directions / Example page (skip all images on it)
            page_text = " ".join(b["text"] for b in sorted_blocks)
            page_text_lower = page_text.lower()
            is_directions_or_example = (
                "directions" in page_text_lower
                or "example" in page_text_lower
                or "statement (c)" in page_text_lower
            )
            if not is_directions_or_example and "part 1" in page_text_lower:
                has_real_p1_q = bool(re.search(r"(?:question\s+[1-6]\b|\b[1-6]\s*[\.\)])", page_text_lower))
                if not has_real_p1_q:
                    is_directions_or_example = True

            if not reached_part6_or_7 and PART6_7_START_RE.search(page_text):
                reached_part6_or_7 = True
            if not reached_part7 and PART7_START_RE.search(page_text):
                reached_part7 = True

            # Reading structured_regions (3-layer: lines+lines, text+lines, fitz boxed passages)
            context_images_out: List[Dict[str, Any]] = []
            scan_table_regions_out: List[Dict[str, Any]] = []
            scan_page_image_out: Optional[Dict[str, Any]] = None
            tables_out: List[Dict[str, Any]] = []
            # AI Vision / 250 DPI full-page rendering and vector-border auto-cropping disabled
            # for sub-3s parsing speed; keep only fast 2-column text, bitmap images, and answer tables.
            is_reading_region_page = False

            page_area = max(1.0, float(page_width) * float(page_height))
            is_answer_script_page = bool(ANSWER_SCRIPT_TABLE_RE.search(page_text))
            is_listening_graphic_page = (
                scope_upper in ("LISTENING", "FULL_LR", "AUTO")
                and len(sorted_blocks) > 0
                and not is_directions_or_example
                and not is_answer_script_page
                and "look at the graphic" in page_text.lower()
            )
            is_part7_page = (
                scope_upper in ("READING", "FULL_LR", "AUTO")
                and reached_part7
                and not is_directions_or_example
                and not is_answer_script_page
            )

            # Skip pdfplumber on Part 1-6 question booklet pages unless it has "Look at the graphic" or scope is ANSWER
            is_pre_part7_question_page = (
                scope_upper != "ANSWER"
                and not reached_part7
                and not is_listening_graphic_page
                and bool(PRE_PART7_BOOKLET_RE.search(page_text))
                and not is_answer_script_page
            )

            # 2. Extract tables (Answer/Script tables, Part 3-4 "Look at the graphic", or Part 7 real tables >=2x2 & <75% page)
            if (is_listening_graphic_page or is_part7_page or is_answer_script_page or not is_pre_part7_question_page) and has_table_grid_lines(f_page, min_lines=4):
                try:
                    raw_tables = []
                    if hasattr(f_page, "find_tables"):
                        tf = f_page.find_tables(strategy="lines", snap_tolerance=4, join_tolerance=4)
                        raw_tables = list(getattr(tf, "tables", []) or [])

                    for t_idx, tbl in enumerate(raw_tables):
                        bbox = tbl.bbox or (0, 0, page_width, page_height)
                        bx0, by0, bx1, by1 = float(bbox[0]), float(bbox[1]), float(bbox[2]), float(bbox[3])
                        bw, bh = max(0.0, bx1 - bx0), max(0.0, by1 - by0)
                        b_area_ratio = (bw * bh) / page_area

                        rows = tbl.extract() or []
                        cleaned_rows = []
                        cleaned_cell_matrix: List[List[str]] = []
                        for row in rows:
                            cells = []
                            for cell in row:
                                cell_lines = [
                                    clean_watermark_text(" ".join(ln.split()))
                                    for ln in str(cell or "").replace("\u200b", "").splitlines()
                                ]
                                cell_lines = [ln for ln in cell_lines if ln]
                                cells.append("\n".join(cell_lines))
                            if any(cells):
                                cleaned_rows.append(" | ".join(cells))
                                cleaned_cell_matrix.append(cells)

                        if not cleaned_rows:
                            continue

                        max_cols = max((len(r) for r in cleaned_cell_matrix), default=0)
                        if is_part7_page:
                            # Part 7: strictly require real table (>=2 cols, >=2 rows, <75% page area)
                            if len(cleaned_cell_matrix) < 2 or max_cols < 2 or b_area_ratio >= 0.75:
                                continue

                        if is_listening_graphic_page and (bw < 120 or bh < 80 or b_area_ratio >= 0.75):
                            continue

                        tables_out.append(
                            {
                                "table_index": t_idx,
                                "kind": "table",
                                "x0": round(bx0, 2),
                                "y0": round(by0, 2),
                                "x1": round(bx1, 2),
                                "y1": round(by1, 2),
                                "rows": cleaned_rows,
                                "rows_matrix": cleaned_cell_matrix,
                                "text": "\n".join(cleaned_rows),
                                "html": build_html_table(cleaned_cell_matrix),
                            }
                        )

                        if (is_listening_graphic_page or is_part7_page) and bw >= 120 and bh >= 80 and b_area_ratio < 0.75:
                            try:
                                rx0 = max(0.0, bx0 - 6.0)
                                ry0 = max(0.0, by0 - 6.0)
                                rx1 = min(page_width, bx1 + 6.0)
                                ry1 = min(page_height, by1 + 6.0)
                                clip_rect = fitz.Rect(rx0, ry0, rx1, ry1)
                                pix = f_page.get_pixmap(clip=clip_rect, dpi=130)
                                if pix.width >= 100 and pix.height >= 40:
                                    prefix = "graphic" if is_listening_graphic_page else "table"
                                    file_name = f"page_{page_no}_{prefix}_{t_idx + 1}.png"
                                    out_path = os.path.join(image_output_dir, file_name)
                                    pix.save(out_path)
                                    col = "single"
                                    if is_two_col:
                                        if rx0 < page_width * 0.42 and rx1 > page_width * 0.58:
                                            col = "full"
                                        elif rx0 < page_width * 0.48:
                                            col = "left"
                                        else:
                                            col = "right"
                                    bbox_arr = [round(rx0, 2), round(ry0, 2), round(rx1, 2), round(ry1, 2)]
                                    context_images_out.append(
                                        {
                                            "type": "listening_graphic" if is_listening_graphic_page else "context_image",
                                            "file_name": file_name,
                                            "path": out_path,
                                            "page": page_no,
                                            "col": col,
                                            "x0": bbox_arr[0],
                                            "y0": bbox_arr[1],
                                            "x1": bbox_arr[2],
                                            "y1": bbox_arr[3],
                                            "bbox": bbox_arr,
                                        }
                                    )
                            except Exception:
                                pass
                except Exception:
                    # Keep text extraction resilient even if table detection fails on a page
                    pass

            # Vector boxes ONLY for Part 3-4 "Look at the graphic" pages (120x80 pt to <75% page),
            # NEVER for Part 7 text-frame borders.
            # Unified scan table/graphic detector for scan PDFs (0 text layer, page >= 6: Part 3-4 graphics & Part 6-7 forms/tables)
            if scope_upper != "ANSWER" and len(sorted_blocks) == 0 and page_no >= 6:
                scan_boxes = detect_scan_table_boxes(f_page, dpi=100)
                scan_crop_dpi = 180 if page_no >= max(6, int(len(fitz_doc) * 0.42)) else 150
                for s_idx, (bx0, by0, bx1, by1) in enumerate(scan_boxes):
                    rx0 = max(0.0, float(bx0) - 6.0)
                    ry0 = max(0.0, float(by0) - 6.0)
                    rx1 = min(page_width, float(bx1) + 6.0)
                    ry1 = min(page_height, float(by1) + 6.0)
                    bw, bh = rx1 - rx0, ry1 - ry0
                    if bw < 80 or bh < 80 or ((bw * bh) / page_area) > 0.90:
                        continue
                    try:
                        clip_rect = fitz.Rect(rx0, ry0, rx1, ry1)
                        pix = f_page.get_pixmap(clip=clip_rect, dpi=scan_crop_dpi)
                        if pix.width >= 100 and pix.height >= 40:
                            file_name = f"scan_page_{page_no}_table_{s_idx + 1}.png"
                            out_path = os.path.join(image_output_dir, file_name)
                            pix.save(out_path)
                            scan_table_regions_out.append(
                                {
                                    "type": "scan_table_region",
                                    "file_name": file_name,
                                    "path": out_path,
                                    "page": page_no,
                                    "x0": round(rx0, 2),
                                    "y0": round(ry0, 2),
                                    "x1": round(rx1, 2),
                                    "y1": round(ry1, 2),
                                }
                            )
                    except Exception:
                        continue

            if is_listening_graphic_page:
                vector_boxes = detect_vector_boxes(f_page, sorted_blocks, tables_out, page_width, page_height)
                for v_idx, vbox in enumerate(vector_boxes):
                    vx0, vy0, vx1, vy1 = float(vbox["x0"]), float(vbox["y0"]), float(vbox["x1"]), float(vbox["y1"])
                    vw, vh = max(0.0, vx1 - vx0), max(0.0, vy1 - vy0)
                    if vw < 120 or vh < 80 or ((vw * vh) / page_area) >= 0.75:
                        continue
                    tables_out.append(vbox)
                    try:
                        rx0 = max(0.0, vx0 - 6.0)
                        ry0 = max(0.0, vy0 - 6.0)
                        rx1 = min(page_width, vx1 + 6.0)
                        ry1 = min(page_height, vy1 + 6.0)
                        clip_rect = fitz.Rect(rx0, ry0, rx1, ry1)
                        pix = f_page.get_pixmap(clip=clip_rect, dpi=130)
                        if pix.width >= 100 and pix.height >= 40:
                            file_name = f"page_{page_no}_graphic_v{v_idx + 1}.png"
                            out_path = os.path.join(image_output_dir, file_name)
                            pix.save(out_path)
                            col = "left" if (is_two_col and rx0 < page_width * 0.48) else ("right" if is_two_col else "single")
                            bbox_arr = [round(rx0, 2), round(ry0, 2), round(rx1, 2), round(ry1, 2)]
                            context_images_out.append(
                                {
                                    "type": "listening_graphic",
                                    "file_name": file_name,
                                    "path": out_path,
                                    "page": page_no,
                                    "col": col,
                                    "x0": bbox_arr[0],
                                    "y0": bbox_arr[1],
                                    "x1": bbox_arr[2],
                                    "y1": bbox_arr[3],
                                    "bbox": bbox_arr,
                                }
                            )
                    except Exception:
                        continue

            # 3. Extract embedded images + bounding boxes via PyMuPDF (skip completely for READING/ANSWER; cap scan-strips to first 8 pages & 6 Part 1 photos)
            images_out: List[Dict[str, Any]] = []
            allow_scan_crops = (not skip_all_images) and page_index < 8 and part1_photo_count < 6
            should_extract_images = (not skip_all_images) and (not is_directions_or_example) and (
                is_listening_graphic_page
                or not (scope_upper == "LISTENING" and page_index >= 8 and part1_photo_count >= 6)
            )
            if should_extract_images:
                img_list = f_page.get_images(full=True)
                for img_idx, img_info in enumerate(img_list):
                    xref = img_info[0]
                    if len(fitz_doc) >= 3 and xref_page_counts.get(xref, 0) >= 3:
                        # Skip repeating header/footer logos across pages
                        continue
                    try:
                        base_img = fitz_doc.extract_image(xref)
                        img_bytes = base_img.get("image")
                        img_ext = base_img.get("ext", "png")
                        img_w = int(base_img.get("width", 0))
                        img_h = int(base_img.get("height", 0))
                        if not img_bytes or img_w < 80 or img_h < 80:
                            continue

                        rects = f_page.get_image_rects(xref)
                        rect = rects[0] if rects else fitz.Rect(0, 0, img_w, img_h)
                        rect_w = float(rect.width)
                        rect_h = float(rect.height)
                        if rect_w < 80 or rect_h < 80 or ((rect_w * rect_h) / page_area) > 0.90:
                            continue

                        file_name = f"p{page_no}_img{img_idx + 1}.{img_ext}"
                        out_path = os.path.join(image_output_dir, file_name)
                        with open(out_path, "wb") as f_out:
                            f_out.write(img_bytes)

                        images_out.append(
                            {
                                "file_name": file_name,
                                "path": out_path,
                                "page_no": page_no,
                                "width": img_w,
                                "height": img_h,
                                "x0": round(float(rect.x0), 2),
                                "y0": round(float(rect.y0), 2),
                                "x1": round(float(rect.x1), 2),
                                "y1": round(float(rect.y1), 2),
                            }
                        )
                    except Exception:
                        continue

                images_out.sort(key=lambda im: (round(im["y0"], 1), round(im["x0"], 1)))

                # Detect full-width horizontal scan strips (e.g. scanner splits 1 page into 3-6 strips)
                is_scan_strips = (
                    len(text_blocks) == 0
                    and len(images_out) >= 2
                    and sum(1 for im in images_out if (im["x1"] - im["x0"]) >= page_width * 0.80) >= 2
                )
                if is_scan_strips:
                    images_out = []
                    if allow_scan_crops and page_no >= 2:
                        crop_boxes = [
                            fitz.Rect(page_width * 0.05, page_height * 0.04, page_width * 0.95, page_height * 0.48),
                            fitz.Rect(page_width * 0.05, page_height * 0.49, page_width * 0.95, page_height * 0.91),
                        ]
                        cropped_pairs = []
                        for c_idx, clip_rect in enumerate(crop_boxes):
                            try:
                                pix = f_page.get_pixmap(clip=clip_rect, dpi=150)
                                pil_raw = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
                                is_photo = has_photograph_region(pil_raw)
                                cropped_pairs.append((c_idx, pil_raw, is_photo))
                            except Exception:
                                continue

                        # Skip cover pages (0 photos) and Part 1 Directions/Example pages (1 Example photo, even if it spans the 0.48/0.49 midline)
                        photo_count_on_page = sum(1 for _, _, isp in cropped_pairs if isp)
                        if photo_count_on_page == 2:
                            try:
                                mid_clip = fitz.Rect(page_width * 0.15, page_height * 0.40, page_width * 0.85, page_height * 0.52)
                                mid_pix = f_page.get_pixmap(clip=mid_clip, dpi=72)
                                mid_gray = Image.frombytes("RGB", [mid_pix.width, mid_pix.height], mid_pix.samples).convert("L")
                                mw, mh = mid_gray.size
                                m_px = mid_gray.load()
                                white_run = 0
                                has_white_gap = False
                                for yy in range(mh):
                                    if sum(1 for xx in range(mw) if m_px[xx, yy] < 215) < int(mw * 0.12):
                                        white_run += 1
                                        if white_run >= 3:
                                            has_white_gap = True
                                            break
                                    else:
                                        white_run = 0
                                if not has_white_gap:
                                    photo_count_on_page = 1
                            except Exception:
                                pass
                        if photo_count_on_page < 2:
                            is_directions_or_example = True
                            cropped_pairs = []

                        for c_idx, pil_raw, _is_photo in cropped_pairs:
                            try:
                                tight_img = auto_crop_photo_box(pil_raw)
                                crop_name = f"p{page_no}_crop{c_idx + 1}.png"
                                crop_path = os.path.join(image_output_dir, crop_name)
                                tight_img.save(crop_path, format="PNG")
                                tw, th = tight_img.size
                                part1_photo_count += 1
                                images_out.append(
                                    {
                                        "file_name": crop_name,
                                        "path": crop_path,
                                        "page_no": page_no,
                                        "width": int(tw),
                                        "height": int(th),
                                        "x0": round(float(crop_boxes[c_idx].x0), 2),
                                        "y0": round(float(crop_boxes[c_idx].y0), 2),
                                        "x1": round(float(crop_boxes[c_idx].x1), 2),
                                        "y1": round(float(crop_boxes[c_idx].y1), 2),
                                    }
                                )
                            except Exception:
                                continue

            pages_out.append(
                {
                    "page_no": page_no,
                    "width": round(page_width, 2),
                    "height": round(page_height, 2),
                    "is_two_column": is_two_col,
                    "is_directions_or_example": is_directions_or_example,
                    "blocks": sorted_blocks,
                    "tables": tables_out,
                    "images": images_out,
                    "context_images": context_images_out,
                    "scan_table_regions": scan_table_regions_out,
                    "scan_page_image": scan_page_image_out,
                }
            )
    finally:
        fitz_doc.close()
        if plumber_doc is not None:
            plumber_doc.close()

    return {
        "page_count": len(pages_out),
        "pages": pages_out,
    }


def crop_normalized_regions(config_json_path: str) -> Dict[str, Any]:
    """Crop normalized box_2d=[ymin, xmin, ymax, xmax] (0..1000) from 250 DPI scan_page_{p}_full.jpg with 8px padding."""
    with open(config_json_path, "r", encoding="utf-8") as fh:
        payload = json.load(fh)

    cropped_out: List[Dict[str, Any]] = []
    for page_entry in payload.get("pages", []):
        page_no = int(page_entry.get("page", 0))
        full_path = str(page_entry.get("full_image_path", ""))
        out_dir = str(page_entry.get("output_dir", ""))
        regions = page_entry.get("regions", [])
        if page_no <= 0 or not os.path.isfile(full_path) or not regions:
            continue

        os.makedirs(out_dir, exist_ok=True)
        with Image.open(full_path) as pil_img:
            img_w, img_h = pil_img.size
            for r_idx, reg in enumerate(regions):
                box = reg.get("box_2d")
                if not isinstance(box, list) or len(box) != 4:
                    continue
                ymin, xmin, ymax, xmax = [float(v) for v in box]
                if xmax <= xmin or ymax <= ymin:
                    continue
                area_ratio = ((ymax - ymin) / 1000.0) * ((xmax - xmin) / 1000.0)
                if area_ratio > 0.85:
                    continue

                pad = 8
                px0 = max(0, int((xmin / 1000.0) * img_w) - pad)
                py0 = max(0, int((ymin / 1000.0) * img_h) - pad)
                px1 = min(img_w, int((xmax / 1000.0) * img_w) + pad)
                py1 = min(img_h, int((ymax / 1000.0) * img_h) + pad)

                if (px1 - px0) < 40 or (py1 - py0) < 30:
                    continue

                file_name = f"scan_page_{page_no}_crop_{r_idx + 1}.png"
                out_path = os.path.join(out_dir, file_name)
                pil_img.crop((px0, py0, px1, py1)).save(out_path, format="PNG")

                cropped_out.append(
                    {
                        "page": page_no,
                        "file_name": file_name,
                        "path": out_path,
                        "type": str(reg.get("type", "table")),
                        "question_seqs": [int(s) for s in reg.get("question_seqs", []) if str(s).isdigit()],
                    }
                )

    return {"cropped": cropped_out}


def main() -> None:
    if len(sys.argv) >= 2 and sys.argv[1].startswith("--crop-regions="):
        cfg_path = sys.argv[1].split("=", 1)[1].strip()
        if not os.path.isfile(cfg_path):
            print(json.dumps({"error": f"Crop config not found: {cfg_path}"}), file=sys.stderr)
            sys.exit(1)
        result = crop_normalized_regions(cfg_path)
        sys.stdout.reconfigure(encoding="utf-8")
        print(json.dumps(result, ensure_ascii=False))
        return

    if len(sys.argv) < 3:
        print(
            json.dumps(
                {"error": "Usage: pdf_toeic_extract.py <pdf_path> <image_output_dir>"}
            ),
            file=sys.stderr,
        )
        sys.exit(1)

    pdf_path = sys.argv[1]
    image_output_dir = sys.argv[2]
    scope = "AUTO"
    for arg in sys.argv[3:]:
        if arg.startswith("--scope="):
            scope = arg.split("=", 1)[1].strip() or "AUTO"

    if not os.path.isfile(pdf_path):
        print(
            json.dumps({"error": f"PDF file not found: {pdf_path}"}),
            file=sys.stderr,
        )
        sys.exit(1)

    result = extract_pdf(pdf_path, image_output_dir, scope)
    sys.stdout.reconfigure(encoding="utf-8")
    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    main()
