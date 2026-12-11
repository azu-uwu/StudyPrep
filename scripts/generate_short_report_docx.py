# -*- coding: utf-8 -*-
"""
Script sinh Báo cáo Chuyên đề tốt nghiệp rút gọn (55-60 trang A4) cho hệ thống StudyPrep.
Đầu ra: docs/Bao_Cao_Chuyen_De_StudyPrep_RutGon_60Trang.docx
"""

import os
from PIL import Image, ImageDraw, ImageFont
import docx
from docx import Document
from docx.shared import Cm, Pt, Inches, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_ALIGN_VERTICAL
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import qn, nsdecls

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_DOCX = os.path.join(BASE_DIR, "docs", "Bao_Cao_Chuyen_De_StudyPrep_RutGon_60Trang.docx")
DIAG_DIR = os.path.join(BASE_DIR, "docs", "_tmp_diagrams")
os.makedirs(DIAG_DIR, exist_ok=True)


def get_font(size=18, bold=False):
    candidates = [
        r"C:\Windows\Fonts\timesbd.ttf" if bold else r"C:\Windows\Fonts\times.ttf",
        r"C:\Windows\Fonts\arialbd.ttf" if bold else r"C:\Windows\Fonts\arial.ttf",
    ]
    for p in candidates:
        if os.path.exists(p):
            return ImageFont.truetype(p, size)
    return ImageFont.load_default()


def draw_box(draw, xy, text, fill="#EFF6FF", outline="#2563EB", text_color="#0F172A", font=None):
    x1, y1, x2, y2 = xy
    draw.rounded_rectangle([x1, y1, x2, y2], radius=10, fill=fill, outline=outline, width=2)
    lines = text.split("\n")
    total_h = len(lines) * 20
    cy = y1 + (y2 - y1 - total_h) // 2
    for line in lines:
        bbox = draw.textbbox((0, 0), line, font=font)
        tw = bbox[2] - bbox[0]
        cx = x1 + (x2 - x1 - tw) // 2
        draw.text((cx, cy), line, fill=text_color, font=font)
        cy += 20


def draw_arrow(draw, p1, p2, color="#475569"):
    draw.line([p1, p2], fill=color, width=2)
    x1, y1 = p1
    x2, y2 = p2
    if abs(x2 - x1) >= abs(y2 - y1):
        s = 7 if x2 > x1 else -7
        draw.polygon([(x2, y2), (x2 - s, y2 - 5), (x2 - s, y2 + 5)], fill=color)
    else:
        s = 7 if y2 > y1 else -7
        draw.polygon([(x2, y2), (x2 - 5, y2 - s), (x2 + 5, y2 - s)], fill=color)


def generate_diagrams():
    f_title = get_font(20, bold=True)
    f_box = get_font(15, bold=False)
    f_bold = get_font(15, bold=True)

    # 1. User Flow (Student + Admin)
    img1 = Image.new("RGB", (1100, 420), "white")
    d = ImageDraw.Draw(img1)
    d.text((24, 14), "SƠ ĐỒ LUỒNG NGƯỜI DÙNG (USER FLOW) - HỌC VIÊN & QUẢN TRỊ VIÊN", fill="#1E3A8A", font=f_title)

    # Student flow
    d.text((24, 56), "1. Luồng Học viên (Student Flow):", fill="#0F766E", font=f_bold)
    s_steps = [
        "Đăng nhập /\nGoogle OAuth",
        "Chọn Kỹ năng\n(L/R/S/W) / Đề thi",
        "Làm bài\n(Timer / Audio)",
        "Nộp bài &\nChấm điểm Server",
        "Xem Giải thích &\nPhân tích AI",
    ]
    for i, st in enumerate(s_steps):
        x = 24 + i * 215
        draw_box(d, (x, 90, x + 180, 170), st, fill="#F0FDF4", outline="#0D9488", font=f_box)
        if i < len(s_steps) - 1:
            draw_arrow(d, (x + 180, 130), (x + 215, 130), "#0D9488")

    # Admin flow
    d.text((24, 215), "2. Luồng Quản trị viên (Admin Content & Import Flow):", fill="#4338CA", font=f_bold)
    a_steps = [
        "Đăng nhập Admin\n(Middleware 403)",
        "Upload PDF/Word\n(Bulk Import)",
        "Đối chiếu Staging\n& Cắt ảnh/TTS",
        "Duyệt lưu vào\nNgân hàng câu hỏi",
        "Gắn đề & Duyệt\nXuất bản (100%)",
    ]
    for i, st in enumerate(a_steps):
        x = 24 + i * 215
        draw_box(d, (x, 250, x + 180, 330), st, fill="#EEF2FF", outline="#4F46E5", font=f_box)
        if i < len(a_steps) - 1:
            draw_arrow(d, (x + 180, 290), (x + 215, 290), "#4F46E5")

    p1 = os.path.join(DIAG_DIR, "user_flow.png")
    img1.save(p1)

    # 2. Use Case Overview System
    img2 = Image.new("RGB", (1000, 440), "white")
    d = ImageDraw.Draw(img2)
    d.text((24, 14), "BIỂU ĐỒ CA SỬ DỤNG TỔNG QUÁT HỆ THỐNG STUDYPREP", fill="#1E3A8A", font=f_title)
    d.rectangle([200, 55, 800, 415], outline="#334155", width=2)
    d.text((415, 62), "Hệ thống StudyPrep TOEIC", fill="#0F172A", font=f_bold)

    # Actors
    draw_box(d, (20, 150, 155, 225), "Học viên\n(Student)", fill="#FEF3C7", outline="#D97706", font=f_bold)
    draw_box(d, (845, 150, 980, 225), "Quản trị viên\n(Admin)", fill="#FCE7F3", outline="#DB2777", font=f_bold)
    draw_box(d, (845, 295, 980, 370), "Hệ thống AI\n(Gemini/TTS)", fill="#E0E7FF", outline="#4F46E5", font=f_bold)

    ucs = [
        (240, 100, "UC01: Xác thực & Hồ sơ cá nhân"),
        (240, 160, "UC02: Luyện tập 4 kỹ năng (L/R/S/W)"),
        (240, 220, "UC03: Thi thử Full Test & Chọn Part"),
        (240, 280, "UC04: Học Từ vựng, Flashcards & Energy"),
        (240, 340, "UC05: Lịch sử, Thống kê & Phân tích AI"),
        (520, 115, "UC06: Quản trị Dashboard & Người dùng"),
        (520, 185, "UC07: Quản lý Từ vựng & Bộ thẻ"),
        (520, 255, "UC08: Ngân hàng câu hỏi & Bulk Import"),
        (520, 325, "UC09: Quản lý & Kiểm định Đề thi"),
    ]
    for ux, uy, utxt in ucs:
        draw_box(d, (ux, uy, ux + 255, uy + 46), utxt, fill="#F8FAFC", outline="#2563EB", font=f_box)
        if ux < 400:
            draw_arrow(d, (155, 187), (ux, uy + 23), "#64748B")
        else:
            draw_arrow(d, (845, 187), (ux + 255, uy + 23), "#64748B")
    draw_arrow(d, (845, 332), (495, 363), "#4F46E5")

    p2 = os.path.join(DIAG_DIR, "usecase_system.png")
    img2.save(p2)

    # 3. Use Case Student & Admin Subsystems
    img3 = Image.new("RGB", (1040, 360), "white")
    d = ImageDraw.Draw(img3)
    d.text((24, 12), "BIỂU ĐỒ CA SỬ DỤNG PHÂN HỆ HỌC VIÊN & PHÂN HỆ QUẢN TRỊ", fill="#1E3A8A", font=f_title)
    d.rectangle([20, 50, 505, 340], outline="#0D9488", width=2)
    d.text((140, 58), "Phân hệ Học viên (US-01 → US-11)", fill="#0F766E", font=f_bold)
    s_ucs = [
        "US-01, 02: Đăng ký/Đăng nhập, OAuth, Hồ sơ & Mục tiêu",
        "US-03, 04: Luyện tập Listening (P1–4) & Reading (P5–7)",
        "US-05, 06: Luyện Speaking & Writing chấm điểm AI",
        "US-07, 08: Thi thử TOEIC & Tích lũy Energy qua Flashcard",
        "US-09..11: Từ vựng, Lịch sử, Thống kê & Cải thiện AI",
    ]
    for i, t in enumerate(s_ucs):
        draw_box(d, (40, 90 + i * 48, 485, 128 + i * 48), t, fill="#F0FDF4", outline="#0D9488", font=f_box)

    d.rectangle([535, 50, 1020, 340], outline="#4F46E5", width=2)
    d.text((665, 58), "Phân hệ Quản trị (US-12 & US-13)", fill="#4338CA", font=f_bold)
    a_ucs = [
        "US-12.1: Dashboard KPI, Biểu đồ & Duyệt phản ánh",
        "US-12.2: Quản lý Người dùng (Khóa, Bulk, CSV, Xem chi tiết)",
        "US-12.3: Quản lý Từ vựng, Chủ đề & Import Excel/CSV",
        "US-13.1: Ngân hàng câu hỏi & Sinh Audio TTS tự động",
        "US-13.2: Bulk Import PDF/Word, Staging Review & Đề thi ETS",
    ]
    for i, t in enumerate(a_ucs):
        draw_box(d, (555, 90 + i * 48, 1000, 128 + i * 48), t, fill="#EEF2FF", outline="#4F46E5", font=f_box)

    p3 = os.path.join(DIAG_DIR, "usecase_subsystems.png")
    img3.save(p3)
    return p1, p2, p3


# Helper styling functions for python-docx
def set_cell_shading(cell, fill_hex):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="{fill_hex}"/>')
    tcPr.append(shd)


def set_cell_margins(cell, top=45, bottom=45, left=80, right=80):
    tcPr = cell._tc.get_or_add_tcPr()
    tcMar = OxmlElement("w:tcMar")
    for m, val in [("top", top), ("bottom", bottom), ("left", left), ("right", right)]:
        node = OxmlElement(f"w:{m}")
        node.set(qn("w:w"), str(val))
        node.set(qn("w:type"), "dxa")
        tcMar.append(node)
    tcPr.append(tcMar)


def set_table_borders(table, color="94A3B8"):
    tblPr = table._tbl.tblPr
    borders = parse_xml(
        f'<w:tblBorders {nsdecls("w")}>'
        f'<w:top w:val="single" w:sz="6" w:space="0" w:color="{color}"/>'
        f'<w:bottom w:val="single" w:sz="6" w:space="0" w:color="{color}"/>'
        f'<w:left w:val="single" w:sz="6" w:space="0" w:color="{color}"/>'
        f'<w:right w:val="single" w:sz="6" w:space="0" w:color="{color}"/>'
        f'<w:insideH w:val="single" w:sz="4" w:space="0" w:color="{color}"/>'
        f'<w:insideV w:val="single" w:sz="4" w:space="0" w:color="{color}"/>'
        f"</w:tblBorders>"
    )
    tblPr.append(borders)


def format_run(run, size=12, bold=False, italic=False, color=None):
    run.font.name = "Times New Roman"
    run._element.rPr.rFonts.set(qn("w:eastAsia"), "Times New Roman")
    run.font.size = Pt(size)
    run.bold = bold
    run.italic = italic
    if color:
        run.font.color.rgb = RGBColor(*color)


def add_p(doc, text="", size=12, bold=False, italic=False, align=WD_ALIGN_PARAGRAPH.JUSTIFY, before=3, after=3, line_spacing=1.15, color=None):
    p = doc.add_paragraph()
    p.alignment = align
    pf = p.paragraph_format
    pf.space_before = Pt(before)
    pf.space_after = Pt(after)
    pf.line_spacing = line_spacing
    if text:
        r = p.add_run(text)
        format_run(r, size=size, bold=bold, italic=italic, color=color)
    return p


def add_bullet(doc, lead, body, size=12):
    p = doc.add_paragraph(style="List Bullet")
    p.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    pf = p.paragraph_format
    pf.space_before = Pt(2)
    pf.space_after = Pt(2)
    pf.line_spacing = 1.15
    if lead:
        r1 = p.add_run(lead)
        format_run(r1, size=size, bold=True)
    r2 = p.add_run(body)
    format_run(r2, size=size, bold=False)
    return p


def add_h1(doc, text):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    pf = p.paragraph_format
    pf.space_before = Pt(8)
    pf.space_after = Pt(6)
    pf.keep_with_next = True
    r = p.add_run(text)
    format_run(r, size=15, bold=True, color=(30, 58, 138))
    return p


def add_h2(doc, text):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    pf = p.paragraph_format
    pf.space_before = Pt(6)
    pf.space_after = Pt(3)
    pf.keep_with_next = True
    r = p.add_run(text)
    format_run(r, size=13, bold=True, color=(15, 23, 42))
    return p


def add_h3(doc, text):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    pf = p.paragraph_format
    pf.space_before = Pt(4)
    pf.space_after = Pt(2)
    pf.keep_with_next = True
    r = p.add_run(text)
    format_run(r, size=12, bold=True, italic=False, color=(30, 64, 175))
    return p


def add_styled_table(doc, headers, rows, col_widths_cm=None, font_size=10.5):
    table = doc.add_table(rows=1 + len(rows), cols=len(headers))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    set_table_borders(table)

    # Header row
    hdr_row = table.rows[0]
    trPr = hdr_row._tr.get_or_add_trPr()
    trPr.append(OxmlElement("w:tblHeader"))
    for j, h in enumerate(headers):
        cell = hdr_row.cells[j]
        if col_widths_cm:
            cell.width = Cm(col_widths_cm[j])
        set_cell_shading(cell, "1E3A8A")
        set_cell_margins(cell, top=55, bottom=55, left=75, right=75)
        cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
        p = cell.paragraphs[0]
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        p.paragraph_format.space_before = Pt(1)
        p.paragraph_format.space_after = Pt(1)
        p.paragraph_format.line_spacing = 1.0
        r = p.add_run(h)
        format_run(r, size=font_size, bold=True, color=(255, 255, 255))

    # Data rows
    for i, row_data in enumerate(rows):
        row = table.rows[i + 1]
        bg = "F8FAFC" if i % 2 == 1 else "FFFFFF"
        for j, val in enumerate(row_data):
            cell = row.cells[j]
            if col_widths_cm:
                cell.width = Cm(col_widths_cm[j])
            set_cell_shading(cell, bg)
            set_cell_margins(cell, top=40, bottom=40, left=75, right=75)
            cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
            p = cell.paragraphs[0]
            p.alignment = WD_ALIGN_PARAGRAPH.LEFT
            p.paragraph_format.space_before = Pt(1)
            p.paragraph_format.space_after = Pt(1)
            p.paragraph_format.line_spacing = 1.0
            r = p.add_run(str(val))
            format_run(r, size=font_size, bold=(j == 0))
    return table


def add_diagram(doc, img_path, caption, width_cm=15.2):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(4)
    p.paragraph_format.space_after = Pt(2)
    run = p.add_run()
    run.add_picture(img_path, width=Cm(width_cm))
    add_p(doc, caption, size=11, italic=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=1, after=4)


def add_screenshot_placeholder(doc, label):
    tbl = doc.add_table(rows=1, cols=1)
    tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    set_table_borders(tbl, color="CBD5E1")
    cell = tbl.rows[0].cells[0]
    cell.width = Cm(14.5)
    set_cell_shading(cell, "F8FAFC")
    set_cell_margins(cell, top=220, bottom=220, left=140, right=140)
    p = cell.paragraphs[0]
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(2)
    p.paragraph_format.space_after = Pt(2)
    r = p.add_run(f"[Khung chèn ảnh màn hình: {label}]")
    format_run(r, size=10.5, italic=True, color=(100, 116, 139))


def add_page_number_footer(section):
    footer = section.footer
    p = footer.paragraphs[0]
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run("Trang ")
    format_run(r, size=10.5)
    fldChar1 = OxmlElement("w:fldChar")
    fldChar1.set(qn("w:fldCharType"), "begin")
    instrText = OxmlElement("w:instrText")
    instrText.set(qn("xml:space"), "preserve")
    instrText.text = "PAGE"
    fldChar2 = OxmlElement("w:fldChar")
    fldChar2.set(qn("w:fldCharType"), "end")
    r_pg = p.add_run()
    format_run(r_pg, size=10.5)
    r_pg._r.append(fldChar1)
    r_pg._r.append(instrText)
    r_pg._r.append(fldChar2)


def build_document():
    p_flow, p_uc_sys, p_uc_sub = generate_diagrams()

    doc = Document()
    sec = doc.sections[0]
    sec.page_width = Cm(21.0)
    sec.page_height = Cm(29.7)
    sec.top_margin = Cm(2.0)
    sec.bottom_margin = Cm(2.0)
    sec.left_margin = Cm(3.0)
    sec.right_margin = Cm(2.0)
    add_page_number_footer(sec)

    # Set default Normal style
    normal = doc.styles["Normal"]
    normal.font.name = "Times New Roman"
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), "Times New Roman")
    normal.font.size = Pt(12)

    # ================= TRANG BÌA =================
    add_p(doc, "BỘ GIÁO DỤC VÀ ĐÀO TẠO", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=6, after=2)
    add_p(doc, "TRƯỜNG ĐẠI HỌC ĐẠI NAM", size=14, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=2, after=24)
    add_p(doc, "BÁO CÁO CHUYÊN ĐỀ TỐT NGHIỆP", size=18, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=30, after=10, color=(30, 58, 138))
    add_p(doc, "ĐỀ TÀI: XÂY DỰNG HỆ THỐNG HỌC VÀ LUYỆN THI TOEIC TRỰC TUYẾN STUDYPREP TÍCH HỢP TRÍ TUỆ NHÂN TẠO", size=14, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=6, after=30)

    add_p(doc, "Giảng viên hướng dẫn: ThS. Trần Hải Long", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.LEFT, before=24, after=6)
    add_p(doc, "Nhóm sinh viên thực hiện (Nhóm 3):", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.LEFT, before=6, after=4)
    for m in [
        "1. Nguyễn Phương Anh (Trưởng nhóm)",
        "2. Trần Thị Thu Thảo",
        "3. Vì Thị Phương",
        "4. Hoàng Mỹ Linh",
    ]:
        add_p(doc, m, size=12.5, align=WD_ALIGN_PARAGRAPH.LEFT, before=2, after=2)

    add_p(doc, "Hà Nội - Năm 2026", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, before=48, after=6)
    doc.add_page_break()

    # ================= MỤC LỤC & DANH MỤC =================
    add_h1(doc, "MỤC LỤC")
    toc_items = [
        ("LỜI CẢM ƠN VÀ MỞ ĐẦU", "3"),
        ("CHƯƠNG I: TỔNG QUAN ĐỀ TÀI VÀ KHẢO SÁT HỆ THỐNG", "4"),
        ("    1.1. Đặt vấn đề và Mục tiêu đề tài", "4"),
        ("    1.2. Bảng phân công công việc nhóm (Nhóm 3)", "5"),
        ("    1.3. Khảo sát các hệ thống tương tự", "6"),
        ("    1.4. Công nghệ sử dụng trong hệ thống", "8"),
        ("    1.5. Cấu trúc đề thi và 15 phần thi TOEIC đã số hóa", "9"),
        ("    1.6. Sơ đồ luồng người dùng (User Flow)", "11"),
        ("CHƯƠNG II: PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG", "13"),
        ("    2.1. Bảng tổng hợp Yêu cầu chức năng (US-01 → US-13)", "13"),
        ("    2.2. Bảng tổng hợp Yêu cầu phi chức năng (Hoàng Mỹ Linh)", "15"),
        ("    2.3. Danh sách Ca sử dụng tổng hợp và Biểu đồ Use Case tổng quát", "17"),
        ("    2.4. Thiết kế Cơ sở dữ liệu (CSDL) tinh gọn theo nhóm PK/FK", "21"),
        ("    2.5. Kiến trúc hệ thống và Giao diện theo luồng nghiệp vụ", "25"),
        ("CHƯƠNG III: KIỂM THỬ THỦ CÔNG VÀ KIỂM THỬ TỰ ĐỘNG (HOÀNG MỸ LINH)", "36"),
        ("    3.1. Cơ sở lý thuyết và Ma trận kết hợp Kiểm thử Thủ công – Tự động", "36"),
        ("    3.2. Thực nghiệm Kiểm thử Thủ công (6 nhóm kỹ thuật & Defect Log)", "38"),
        ("    3.3. Thực nghiệm Kiểm thử Tự động (PHPUnit 46 files / 517 tests & Playwright E2E)", "41"),
        ("CHƯƠNG IV: TRIỂN KHAI, ĐÁNH GIÁ VÀ HƯỚNG PHÁT TRIỂN", "45"),
        ("    4.1. Môi trường triển khai và Đóng gói vận hành", "45"),
        ("    4.2. Đánh giá kết quả đạt được", "46"),
        ("    4.3. Hạn chế và Hướng phát triển", "47"),
        ("KẾT LUẬN VÀ TÀI LIỆU THAM KHẢO", "48"),
    ]
    add_styled_table(doc, ["Nội dung", "Trang"], toc_items, col_widths_cm=[14.0, 2.0], font_size=10.5)
    add_h2(doc, "DANH MỤC BẢNG BIỂU VÀ HÌNH VẼ")
    add_styled_table(
        doc,
        ["Ký hiệu", "Tên bảng / hình vẽ"],
        [
            ["Bảng 1.1", "Phân công công việc các thành viên Nhóm 3"],
            ["Bảng 1.2", "So sánh các hệ thống luyện thi tương tự và giải pháp StudyPrep"],
            ["Bảng 1.3", "Tổng hợp công nghệ sử dụng trong hệ thống StudyPrep"],
            ["Bảng 1.4", "Cấu trúc 15 phần thi TOEIC 4 kỹ năng đã số hóa"],
            ["Hình 1.1", "Sơ đồ luồng người dùng (User Flow) – Học viên & Quản trị viên"],
            ["Bảng 2.1", "Tổng hợp Yêu cầu chức năng (US-01 → US-13)"],
            ["Bảng 2.2", "Tổng hợp Yêu cầu phi chức năng (Phần Hoàng Mỹ Linh)"],
            ["Bảng 2.3", "Danh sách Ca sử dụng tổng hợp toàn hệ thống (UC01 → UC11)"],
            ["Hình 2.1", "Biểu đồ Ca sử dụng tổng quát toàn hệ thống StudyPrep"],
            ["Hình 2.2", "Biểu đồ Ca sử dụng tổng quát Phân hệ Học viên và Quản trị"],
            ["Bảng 2.4", "Thiết kế Cơ sở dữ liệu tinh gọn (PK, FK và Quan hệ)"],
            ["Bảng 3.1", "Ma trận kết hợp Kiểm thử Thủ công và Kiểm thử Tự động"],
            ["Bảng 3.2", "Tổng hợp kết quả Kiểm thử Thủ công theo phân hệ"],
            ["Bảng 3.3", "Tổng hợp kết quả Kiểm thử Tự động PHPUnit & Playwright E2E"],
        ],
        col_widths_cm=[2.6, 13.4],
        font_size=10.5,
    )
    doc.add_page_break()

    # ================= LỜI CẢM ƠN & MỞ ĐẦU =================
    add_h1(doc, "LỜI CẢM ƠN VÀ MỞ ĐẦU")
    add_p(doc, "Trong bối cảnh hội nhập kinh tế quốc tế, chứng chỉ TOEIC (Test of English for International Communication) đã trở thành thước đo năng lực tiếng Anh phổ biến tại các trường đại học và doanh nghiệp. Tuy nhiên, phần lớn các nền tảng luyện thi hiện nay mới dừng lại ở hai kỹ năng Nghe – Đọc (Listening & Reading), thiếu môi trường thực hành phản xạ Nói – Viết (Speaking & Writing) kèm phản hồi chấm chữa tức thì, đồng thời khâu nhập liệu đề thi của giảng viên vẫn tốn nhiều công sức thủ công.")
    add_p(doc, "Xuất phát từ nhu cầu thực tiễn đó, dưới sự hướng dẫn tận tình của ThS. Trần Hải Long, Nhóm 3 đã nghiên cứu và xây dựng hệ thống StudyPrep – nền tảng luyện thi TOEIC 4 kỹ năng ứng dụng trí tuệ nhân tạo (Google Gemini AI), hỗ trợ chuẩn hóa và số hóa bộ đề thi từ tài liệu Word/PDF thực tế.")
    add_p(doc, "Báo cáo này được biên soạn theo cấu trúc tinh gọn (4 chương), tập trung vào các quyết định kiến trúc cốt lõi, đặc tả nghiệp vụ tổng quát, thiết kế cơ sở dữ liệu quan hệ, luồng giao diện chính và quy trình kiểm thử kết hợp Thủ công – Tự động nhằm đảm bảo chất lượng phần mềm ở mức cao nhất.")

    add_h2(doc, "Cấu trúc báo cáo")
    add_bullet(doc, "Chương I – Tổng quan đề tài & Khảo sát hệ thống: ", "Trình bày lý do chọn đề tài, bảng phân công 4 thành viên, khảo sát các hệ thống tương tự (Study4, ETS Online, Quizlet/Anki), bảng tổng hợp công nghệ, cấu trúc 15 phần thi TOEIC đã số hóa và sơ đồ luồng người dùng.")
    add_bullet(doc, "Chương II – Phân tích & Thiết kế hệ thống: ", "Tổng hợp yêu cầu chức năng (1 bảng), yêu cầu phi chức năng (1 bảng), bảng liệt kê ca sử dụng và biểu đồ Use Case tổng quát, thiết kế CSDL dạng PK/FK tinh gọn và giao diện theo các luồng nghiệp vụ.")
    add_bullet(doc, "Chương III – Kiểm thử Thủ công và Kiểm thử Tự động (Hoàng Mỹ Linh): ", "Trình bày cơ sở lý thuyết, ma trận kết hợp kiểm thử, thực nghiệm kiểm thử thủ công trên 6 nhóm kỹ thuật và thực nghiệm kiểm thử tự động PHPUnit (46 files / 517 tests / 3.141 assertions Pass 100%) cùng định hướng Playwright E2E.")
    add_bullet(doc, "Chương IV – Triển khai, Đánh giá & Hướng phát triển: ", "Tổng kết kết quả đạt được, các hạn chế còn tồn tại và kế hoạch mở rộng hệ thống.")
    doc.add_page_break()

    # ================= CHƯƠNG I =================
    add_h1(doc, "CHƯƠNG I: TỔNG QUAN ĐỀ TÀI VÀ KHẢO SÁT HỆ THỐNG")

    add_h2(doc, "1.1. Đặt vấn đề và Mục tiêu đề tài")
    add_p(doc, "Quá trình ôn luyện TOEIC truyền thống thường gặp ba rào cản lớn: (1) thiếu lộ trình luyện tập linh hoạt theo từng Part yếu; (2) người học không có công cụ chấm chữa chi tiết cho kỹ năng Speaking và Writing theo thang điểm chuẩn ETS; (3) quản trị viên mất hàng giờ nhập tay từng câu hỏi, cắt ảnh và đồng bộ đáp án từ file PDF/Word sang hệ thống thi trực tuyến.")
    add_p(doc, "Mục tiêu của hệ thống StudyPrep là giải quyết đồng thời cả hai phía Học viên và Quản trị viên:")
    add_bullet(doc, "Phía Học viên: ", "Cung cấp kho luyện tập 4 kỹ năng bám sát 15 phần thi ETS, phòng thi thử chống gian lận với đồng hồ đồng bộ máy chủ, hệ thống Flashcards tích hợp cơ chế Năng lượng (Energy) tạo động lực học mỗi ngày, và bộ phân tích năng lực cá nhân hóa bằng Google Gemini AI.")
    add_bullet(doc, "Phía Quản trị viên: ", "Tự động hóa bóc tách đề thi từ file Word (.docx) và PDF scan/text (.pdf) thông qua PyMuPDF + vùng duyệt Staging Review (kéo-thả/dán ảnh Ctrl+V, sinh Audio TTS hàng loạt), kết hợp cơ chế kiểm định đề đạt chuẩn 100% trước khi xuất bản.")

    add_h2(doc, "1.2. Bảng phân công công việc nhóm")
    add_p(doc, "Dự án được thực hiện bởi 4 thành viên theo mô hình phát triển lặp (Iterative Agile), phân chia rõ trách nhiệm từ khâu phân tích nghiệp vụ, phát triển Backend/Frontend đến kiểm thử chất lượng:")
    add_styled_table(
        doc,
        ["STT", "Họ và tên", "Vai trò", "Phạm vi phụ trách chính", "Mức độ hoàn thành"],
        [
            ["1", "Nguyễn Phương Anh", "Trưởng nhóm / Full-stack", "Điều phối tiến độ, Thiết kế CSDL gốc, Phân hệ Xác thực (US-01), Hồ sơ & Mục tiêu (US-02), Quản lý Năng lượng (US-08).", "100%"],
            ["2", "Trần Thị Thu Thảo", "Backend & AI Developer", "Phân hệ Luyện tập Reading/Speaking/Writing (US-04, US-05, US-06), Tích hợp Google Gemini AI & Phân tích năng lực (US-11).", "100%"],
            ["3", "Vì Thị Phương", "Full-stack Developer", "Phân hệ Luyện tập Listening (US-03), Thi thử TOEIC chuẩn ETS (US-07), Từ vựng & Flashcards (US-09), Lịch sử & Thống kê (US-10).", "100%"],
            ["4", "Hoàng Mỹ Linh", "Admin Dev & QA Lead", "Phân hệ Quản trị (US-12, US-13), Luồng Bulk Import PDF/Word & Staging Review, Yêu cầu phi chức năng, Kiểm thử Thủ công & Tự động PHPUnit/Playwright.", "100%"],
        ],
        col_widths_cm=[1.2, 3.6, 3.0, 6.4, 1.8],
        font_size=10.5,
    )

    add_h2(doc, "1.3. Khảo sát các hệ thống tương tự")
    add_p(doc, "Trước khi thiết kế kiến trúc cho StudyPrep, nhóm đã tiến hành khảo sát ba nền tảng phổ biến đang phục vụ người học tiếng Anh và luyện thi TOEIC để rút ra ưu điểm cần kế thừa và những khoảng trống cần khắc phục:")
    add_styled_table(
        doc,
        ["Tiêu chí", "Study4", "ETS Online / TestDEN", "Quizlet / Anki", "StudyPrep (Giải pháp đề xuất)"],
        [
            ["Luyện Listening & Reading", "Đầy đủ Part 1–7, có giải thích đáp án.", "Đề chuẩn ETS, giao diện mô phỏng sát.", "Không hỗ trợ làm đề TOEIC.", "Đủ Part 1–7, giữ nguyên cụm đoạn văn (question_set), không lộ đáp án khi đang thi."],
            ["Chấm Speaking & Writing AI", "Hạn chế hoặc trả phí cao theo lượt.", "Chấm mẫu cố định hoặc thu phí gói.", "Không có.", "Tích hợp Gemini AI chấm theo Rubric ETS 0–200, hỗ trợ ghi âm MediaRecorder trực tiếp."],
            ["Từ vựng & Động lực học", "Flashcard cơ bản, tách rời phòng thi.", "Không có module Flashcard riêng.", "Flashcard & Spaced Repetition tốt.", "Gắn kết Flashcard với Energy: hoàn thành từ vựng để nhận thêm lượt thi thử."],
            ["Công cụ nhập đề cho Admin", "Nhập tay hoặc biểu mẫu đơn lẻ.", "Hệ thống đóng, không cho tự nhập.", "Import CSV văn bản đơn giản.", "Pipeline Bulk Import Word/PDF + PyMuPDF cắt ảnh Part 1 & Staging Review trực quan."],
        ],
        col_widths_cm=[2.7, 3.0, 3.0, 2.8, 4.5],
        font_size=10.0,
    )

    add_h2(doc, "1.4. Công nghệ sử dụng trong hệ thống")
    add_p(doc, "Toàn bộ ngăn xếp công nghệ (Technology Stack) được lựa chọn theo tiêu chí ổn định, mã nguồn mở, hiệu năng cao và dễ dàng đóng gói kiểm thử tự động:")
    add_styled_table(
        doc,
        ["Nhóm công nghệ", "Công nghệ / Phiên bản", "Vai trò trong StudyPrep"],
        [
            ["Backend & Framework", "PHP 8.5, Laravel Framework 13.x", "Xử lý định tuyến MVC, Eloquent ORM, Middleware phân quyền, Validation, Session & Queue."],
            ["Cơ sở dữ liệu", "MySQL 8.x (Production), SQLite :memory: (Testing)", "Lưu trữ dữ liệu quan hệ (20+ bảng) và cô lập môi trường chạy test tốc độ cao."],
            ["Frontend & UI", "Laravel Blade, Tailwind CSS v4, Vite, Vanilla JS", "Xây dựng giao diện đáp ứng đa thiết bị, phòng thi tương tác âm thanh/ghi âm, biểu đồ Chart.js."],
            ["Trí tuệ nhân tạo & Audio", "Google Gemini API, Web Speech API / Edge TTS", "Chấm điểm Speaking/Writing chuẩn ETS, phân tích lộ trình cá nhân và sinh file audio MP3."],
            ["Xử lý tài liệu & Lưu trữ", "Python 3.10+, PyMuPDF (fitz), ZipArchive/XML, Google Drive", "Tách đề thi PDF scan/text, đọc cấu trúc DOCX chuẩn XML và lưu trữ media."],
            ["Xác thực & Bảo mật", "Laravel Socialite (Google OAuth 2.0), CSRF, Bcrypt", "Đăng nhập một chạm Google, mã hóa mật khẩu, chống XSS/SQLi/IDOR."],
            ["Kiểm thử chất lượng", "PHPUnit 12.x, Laravel Pint, Playwright", "Kiểm thử tự động Unit/Feature, chuẩn hóa mã nguồn PSR-12 và kiểm thử E2E trình duyệt thật."],
        ],
        col_widths_cm=[3.2, 4.8, 8.0],
        font_size=10.5,
    )

    add_h2(doc, "1.5. Cấu trúc đề thi và 15 phần thi TOEIC đã số hóa")
    add_p(doc, "StudyPrep số hóa trọn vẹn cấu trúc chuẩn quốc tế của cả hai bài thi TOEIC Listening & Reading (200 câu – 120 phút) và TOEIC Speaking & Writing (19 câu – 80 phút), tổng cộng 15 phần thi (Exam Sections):")
    add_styled_table(
        doc,
        ["Kỹ năng", "Mã Part", "Tên phần thi (Section)", "Số câu chuẩn", "Đặc thù hiển thị & chấm điểm"],
        [
            ["Listening (LC)", "PART1", "Photographs (Mô tả tranh)", "6", "1 ảnh + Audio 4 phương án A–D (ẩn chữ khi đang thi)."],
            ["Listening (LC)", "PART2", "Question - Response", "25", "Audio câu hỏi + 3 phương án A, B, C (loại D)."],
            ["Listening (LC)", "PART3", "Conversations (Hội thoại)", "39 (13 cụm)", "Gom cụm 3 câu/đoạn hội thoại, hỗ trợ bảng/ảnh kèm theo."],
            ["Listening (LC)", "PART4", "Short Talks (Bài nói ngắn)", "30 (10 cụm)", "Gom cụm 3 câu/bài nói độc thoại, giữ nguyên thứ tự ETS."],
            ["Reading (RC)", "PART5", "Incomplete Sentences", "30", "Câu đơn điền khuyết, kiểm tra ngữ pháp & từ vựng."],
            ["Reading (RC)", "PART6", "Text Completion", "16 (4 cụm)", "Đoạn văn 4 chỗ trống/cụm, bắt buộc giữ trọn cụm 4 câu."],
            ["Reading (RC)", "PART7", "Reading Comprehension", "54 (15 cụm)", "Đoạn đơn, kép (2 bài) & ba (3 bài), hỗ trợ HTML Table."],
            ["Speaking (SPK)", "SPK_T1", "Read a Text Aloud", "2", "Chuẩn bị 45s – Đọc to 45s, chấm phát âm/trôi chảy AI."],
            ["Speaking (SPK)", "SPK_T2", "Describe a Picture", "2", "Chuẩn bị 45s – Mô tả tranh 30s (hiện 45s cho thí sinh)."],
            ["Speaking (SPK)", "SPK_T3", "Respond to Questions", "3", "3 câu liên tiếp theo chủ đề, ghi âm WebM gửi AI."],
            ["Speaking (SPK)", "SPK_T4", "Respond Using Information", "3", "Trả lời dựa trên bảng/lịch trình cho sẵn."],
            ["Speaking (SPK)", "SPK_T5", "Express an Opinion", "1", "Chuẩn bị 30s – Trình bày quan điểm 60s, AI chấm 0–5."],
            ["Writing (WRT)", "WRITING_T1", "Write Sentence from Picture", "5", "Viết 1 câu dùng 2 từ khóa cho sẵn theo tranh."],
            ["Writing (WRT)", "WRITING_T2", "Respond to Written Request", "2", "Đọc email và viết phản hồi theo yêu cầu đề bài."],
            ["Writing (WRT)", "WRITING_T3", "Write an Opinion Essay", "1", "Viết bài luận tối thiểu 300 từ trong 30 phút."],
        ],
        col_widths_cm=[2.6, 2.2, 4.4, 2.2, 4.6],
        font_size=10.0,
    )

    add_h2(doc, "1.6. Sơ đồ luồng người dùng (User Flow)")
    add_p(doc, "Hệ thống thiết kế hai luồng thao tác khép kín, tách biệt rõ ràng giữa trải nghiệm học/thi của Học viên và quy trình biên tập/xuất bản nội dung của Quản trị viên:")
    add_diagram(doc, p_flow, "Hình 1.1: Sơ đồ luồng người dùng (User Flow) cho Học viên và Quản trị viên", width_cm=15.5)
    add_bullet(doc, "Luồng Học viên: ", "Sau khi đăng nhập (Email/Password hoặc Google OAuth), học viên có thể luyện tập từng Part (không tốn Energy), thi thử Full Test/Chọn Part (trừ 1 Energy khi bắt đầu từ đề cố định), học Flashcards để hồi phục Energy, và theo dõi biểu đồ tiến bộ kèm nhận xét AI.")
    add_bullet(doc, "Luồng Quản trị viên: ", "Sau khi vượt qua lớp bảo vệ Middleware (auth + admin), quản trị viên tải lên bộ đề PDF/Word -> kiểm tra và chỉnh sửa trực quan tại màn hình Staging Review (dán ảnh Ctrl+V, sinh TTS) -> lưu vào Ngân hàng câu hỏi trạng thái ACTIVE/DRAFT -> lắp ghép vào Đề thi và duyệt xuất bản khi đạt chuẩn 100%.")
    doc.add_page_break()

    # ================= CHƯƠNG II =================
    add_h1(doc, "CHƯƠNG II: PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG")

    add_h2(doc, "2.1. Bảng tổng hợp Yêu cầu chức năng (US-01 → US-13)")
    add_p(doc, "Toàn bộ yêu cầu nghiệp vụ của hệ thống StudyPrep được chuẩn hóa thành 13 User Stories xuyên suốt hai phân hệ Học viên và Quản trị viên:")
    add_styled_table(
        doc,
        ["Mã US", "Tên phân hệ / Chức năng", "Tác nhân", "Mô tả nghiệp vụ cốt lõi"],
        [
            ["US-01", "Tài khoản & Xác thực", "Khách, Học viên", "Đăng ký, xác thực OTP, đăng nhập thường/Google OAuth 2.0, quên/đặt lại mật khẩu."],
            ["US-02", "Hồ sơ & Mục tiêu học tập", "Học viên", "Cập nhật họ tên, ảnh đại diện, thiết lập điểm mục tiêu L/R (5–495) và S/W (0–200)."],
            ["US-03", "Luyện tập Listening", "Học viên", "Luyện Part 1–4 theo số câu tùy chọn, phát audio/TTS, xem transcript & giải thích sau khi chọn."],
            ["US-04", "Luyện tập Reading", "Học viên", "Luyện Part 5–7 (giữ nguyên cụm đoạn văn), gắn cờ, Lưu & Thoát, ôn lại câu sai tích lũy."],
            ["US-05", "Luyện tập Speaking", "Học viên", "Đọc/mô tả tranh/trả lời câu hỏi, ghi âm trực tiếp qua MediaRecorder và chấm điểm AI."],
            ["US-06", "Luyện tập Writing", "Học viên", "Làm bài viết Task 1–3 kèm đếm từ tự động, gửi bài cho Gemini AI đánh giá theo tiêu chí ETS."],
            ["US-07", "Thi thử TOEIC", "Học viên", "Thi Full Test, Thi theo kỹ năng, Chọn Part rời rạc, Tạo đề ngẫu nhiên, chống gian lận, chấm thang 990."],
            ["US-08", "Quản lý Năng lượng (Energy)", "Học viên", "Khởi tạo 5 lượt/ngày, trừ 1 lượt khi vào thi thử, cộng thưởng khi hoàn thành Flashcards."],
            ["US-09", "Từ vựng & Flashcards", "Học viên", "Học thẻ 2 mặt, phát âm US/UK, theo dõi tiến độ theo chủ đề hệ thống và tạo bộ từ cá nhân."],
            ["US-10", "Lịch sử & Thống kê", "Học viên", "Xem lại chi tiết từng lượt làm bài/thi thử, biểu đồ độ chính xác theo kỹ năng và từng Part."],
            ["US-11", "Phân tích năng lực AI", "Học viên", "Gemini AI tổng hợp điểm yếu, đề xuất lộ trình cải thiện dựa trên dữ liệu làm bài thực tế."],
            ["US-12", "Quản trị Hệ thống", "Admin", "Dashboard KPI/Biểu đồ, duyệt phản ánh câu hỏi, quản lý Người dùng (CRUD/Khóa/CSV) & Từ vựng/Chủ đề."],
            ["US-13", "Quản trị Nội dung & Đề thi", "Admin", "Ngân hàng câu hỏi, sinh TTS, Bulk Import Word/PDF + Staging Review, quản lý & kiểm định Đề thi 6 dạng ETS."],
        ],
        col_widths_cm=[1.6, 3.8, 2.2, 8.4],
        font_size=10.0,
    )

    add_h2(doc, "2.2. Bảng tổng hợp Yêu cầu phi chức năng (Phần phụ trách: Hoàng Mỹ Linh)")
    add_p(doc, "Các tiêu chuẩn kỹ thuật phi chức năng được thiết kế và kiểm soát chặt chẽ nhằm bảo đảm hệ thống vận hành an toàn, ổn định dưới tải thực tế:")
    add_styled_table(
        doc,
        ["Nhóm yêu cầu", "Chỉ tiêu kỹ thuật chi tiết", "Cơ chế hiện thực trong StudyPrep"],
        [
            ["Bảo mật & Phân quyền", "Ngăn truy cập trái phép (401/403), chống IDOR, XSS, SQLi, CSRF.", "Middleware auth & EnsureUserIsAdmin trên cả web.php và /api/admin/*; Eloquent Parameterized Queries; Blade {{ }} escaping; ẩn is_correct khi đang thi."],
            ["Hiệu năng phản hồi", "Thời gian tải trang danh sách/phòng thi < 1.5s – 3.0s; không lỗi N+1 query.", "Eager loading quan hệ (with, withCount), phân trang chuẩn, gộp truy vấn thống kê Dashboard, bộ đếm SQL trên SQLite/MySQL."],
            ["Toàn vẹn dữ liệu", "Không hỏng dữ liệu khi xóa/cập nhật; chống nộp đúp; tự dọn rác Staging.", "DB::transaction + lockForUpdate (Energy), chặn xóa đề đã có lượt thi/topic còn từ vựng, cleanupExpiredStagingDirectories (>24h)."],
            ["Khả năng chịu lỗi", "Không trả HTTP 500 khi file PDF mã hóa, lỗi AI quota hoặc mất mạng.", "Bắt lỗi PyMuPDF (needs_pass), fallback TTS khi thiếu MP3, escape XML 1.0 khi xuất DOCX, cache lock 90s cho API AI."],
            ["Khả dụng & Responsive", "Hiển thị sạch, 0 tràn ngang trên Desktop (1920), Laptop (1366), Mobile (375).", "CSS Grid/Flexbox linh hoạt trong public/css/admin.css & Blade views, phân tách rõ icon và trạng thái phản hồi tức thì."],
        ],
        col_widths_cm=[3.0, 5.2, 7.8],
        font_size=10.0,
    )

    add_h2(doc, "2.3. Danh sách Ca sử dụng tổng hợp và Biểu đồ Use Case tổng quát")
    add_p(doc, "Theo chuẩn đặc tả tinh gọn, toàn bộ các kịch bản tương tác được tổng hợp thành bảng danh mục Ca sử dụng thống nhất dưới đây, đi kèm các biểu đồ Use Case tổng quát cho toàn hệ thống và hai phân hệ chính:")
    add_styled_table(
        doc,
        ["Mã UC", "Tên Ca sử dụng", "Tác nhân", "Tiền điều kiện", "Kết quả đầu ra chính"],
        [
            ["UC01", "Đăng ký, Đăng nhập & OAuth", "Khách / Học viên", "Chưa đăng nhập", "Tạo/xác thực phiên làm việc hợp lệ, điều hướng đúng vai trò."],
            ["UC02", "Quản lý Hồ sơ & Mục tiêu", "Học viên", "Đã đăng nhập", "Lưu thông tin cá nhân, avatar và mục tiêu điểm TOEIC."],
            ["UC03", "Luyện tập theo kỹ năng (L/R/S/W)", "Học viên", "Truy cập /luyen-tap", "Hoàn thành phiên luyện, chấm điểm và lưu đáp án/giải thích."],
            ["UC04", "Thi thử TOEIC (Full / Part)", "Học viên", "Energy > 0 (đề cố định)", "Chấm điểm quy đổi thang ETS 990, lưu ScoreResult & trừ 1 Energy."],
            ["UC05", "Học Từ vựng & Flashcards", "Học viên", "Đã đăng nhập", "Cập nhật tiến độ học từ (user_vocabulary) và cộng thưởng Energy."],
            ["UC06", "Xem Lịch sử, Thống kê & AI", "Học viên", "Có dữ liệu làm bài", "Hiển thị biểu đồ tiến độ và nhận báo cáo phân tích từ Gemini AI."],
            ["UC07", "Giám sát Dashboard & Phản ánh", "Admin", "Quyền ADMIN", "Xem KPI/biểu đồ tuần, xử lý câu hỏi báo lỗi (PENDING -> RESOLVED)."],
            ["UC08", "Quản lý Người dùng & CSV", "Admin", "Quyền ADMIN", "CRUD, xem chi tiết, khóa/mở khóa (bảo vệ admin cuối), nhập/xuất CSV."],
            ["UC09", "Quản lý Từ vựng & Bộ thẻ", "Admin", "Quyền ADMIN", "CRUD từ vựng, chuẩn hóa ảnh/IPA, chặn xóa Topic còn từ vựng, Import Excel."],
            ["UC10", "Ngân hàng câu hỏi & Bulk Import", "Admin", "Quyền ADMIN", "Tạo câu đơn/nhóm, sinh TTS, Import PDF/Word qua Staging Review."],
            ["UC11", "Quản lý & Xuất bản Đề thi", "Admin", "Quyền ADMIN", "Lắp ghép câu hỏi, kiểm định đủ cấu trúc ETS 100% mới cho xuất bản."],
        ],
        col_widths_cm=[1.4, 4.0, 2.2, 3.0, 5.4],
        font_size=10.0,
    )
    add_diagram(doc, p_uc_sys, "Hình 2.1: Biểu đồ Ca sử dụng tổng quát toàn hệ thống StudyPrep", width_cm=15.0)
    add_diagram(doc, p_uc_sub, "Hình 2.2: Biểu đồ Ca sử dụng tổng quát Phân hệ Học viên và Phân hệ Quản trị", width_cm=15.2)

    add_h2(doc, "2.4. Thiết kế Cơ sở dữ liệu (CSDL) tinh gọn")
    add_p(doc, "Cơ sở dữ liệu StudyPrep sử dụng MySQL theo mô hình quan hệ chuẩn hóa (3NF), gồm 5 nhóm bảng cốt lõi. Bảng dưới đây mô tả tên bảng, khóa chính (PK), khóa ngoại (FK) và quan hệ liên kết giữa các thực thể:")
    add_styled_table(
        doc,
        ["Nhóm dữ liệu", "Tên bảng", "Khóa chính (PK)", "Khóa ngoại (FK) & Mối quan hệ chính"],
        [
            ["1. Tài khoản & Mục tiêu", "users", "user_id", "1-N với attempts, user_vocabulary, goals, ai_analysis, feedback."],
            ["1. Tài khoản & Mục tiêu", "goals", "goal_id", "FK: user_id → users.user_id (lưu mục tiêu điểm L/R/S/W)."],
            ["2. Ngân hàng câu hỏi", "skills", "skill_id", "1-N với exam_section (LC, RC, SPK, WRT)."],
            ["2. Ngân hàng câu hỏi", "exam_section", "section_id", "FK: skill_id → skills.skill_id (15 Part thi chuẩn ETS)."],
            ["2. Ngân hàng câu hỏi", "question_type", "question_type_id", "1-N với questions (SINGLE_CHOICE, SPEAKING, WRITING)."],
            ["2. Ngân hàng câu hỏi", "question_set", "question_set_id", "1-N với questions (lưu đoạn văn, ảnh, audio, transcript dùng chung)."],
            ["2. Ngân hàng câu hỏi", "questions", "question_id", "FK: section_id, question_type_id, question_set_id (1-N với answer_option)."],
            ["2. Ngân hàng câu hỏi", "answer_option", "option_id", "FK: question_id → questions.question_id (A/B/C/D & is_correct)."],
            ["3. Đề thi chuẩn ETS", "test_blueprint", "blueprint_id", "1-N với test_form (cấu hình 6 dạng đề ETS)."],
            ["3. Đề thi chuẩn ETS", "test_form", "test_form_id", "FK: blueprint_id → test_blueprint.blueprint_id; N-M với questions."],
            ["3. Đề thi chuẩn ETS", "test_form_question", "id", "FK: test_form_id, question_id (thứ tự sequence_no trong đề)."],
            ["4. Làm bài & AI", "attempts", "attempt_id", "FK: user_id, test_form_id (nullable cho Luyện tập / Đề ngẫu nhiên)."],
            ["4. Làm bài & AI", "attempt_response", "response_id", "FK: attempt_id, question_id (lưu đáp án, media_url, feedback AI)."],
            ["4. Làm bài & AI", "score_result", "result_id", "FK: attempt_id → attempts.attempt_id (1-1 lưu điểm L/R/S/W & tổng)."],
            ["4. Làm bài & AI", "ai_analysis", "analysis_id", "FK: user_id → users.user_id (cache kết quả phân tích năng lực AI)."],
            ["4. Làm bài & AI", "feedback", "feedback_id", "FK: user_id, question_id (báo lỗi câu hỏi từ học viên → Admin)."],
            ["5. Từ vựng & Flashcards", "topics", "topic_id", "FK: user_id (NULL = bộ thẻ hệ thống, NOT NULL = bộ cá nhân)."],
            ["5. Từ vựng & Flashcards", "vocabularies", "vocabulary_id", "FK: topic_id → topics.topic_id (lưu word, IPA, nghĩa, ảnh, audio)."],
            ["5. Từ vựng & Flashcards", "user_vocabulary", "user_voca_id", "FK: user_id, vocabulary_id (theo dõi trạng thái thuộc từ & SM-2)."],
        ],
        col_widths_cm=[3.2, 3.2, 2.6, 7.0],
        font_size=10.0,
    )

    add_h2(doc, "2.5. Kiến trúc hệ thống và Giao diện theo luồng nghiệp vụ")
    add_p(doc, "Hệ thống áp dụng kiến trúc MVC phân lớp của Laravel kết hợp Service Layer (PracticeAttemptService, TestFormService, PdfExamImportService, DocxToStandardXmlService, GeminiAiService) giúp tách biệt hoàn toàn logic điều phối HTTP và nghiệp vụ xử lý dữ liệu.")
    add_p(doc, "Giao diện người dùng được thiết kế đồng nhất theo 4 luồng nghiệp vụ trọng tâm:")

    add_h3(doc, "Luồng 1: Xác thực, Trang chủ Học viên & Luyện tập 4 kỹ năng")
    add_p(doc, "Giao diện học viên sử dụng bố cục thanh điều hướng trái cố định, vùng làm bài tập trung hai cột (đoạn văn/ảnh/audio bên trái – danh sách câu hỏi bên phải) cho Reading Part 6–7 và Listening Part 3–4, đi kèm thanh tiến độ và hộp thoại xác nhận nộp bài/lưu dở an toàn.")
    add_screenshot_placeholder(doc, "Màn hình Đăng nhập / Đăng ký & Trang chủ Luyện tập Học viên")
    add_screenshot_placeholder(doc, "Màn hình Luyện tập Reading Part 7 & Trình phát Listening")

    add_h3(doc, "Luồng 2: Phòng thi thử TOEIC chuẩn ETS & Kết quả phân tích AI")
    add_p(doc, "Phòng thi thử chạy toàn màn hình (Fullscreen Gate), tích hợp đồng hồ đếm ngược đồng bộ từ started_at trên máy chủ, bảng điều hướng nhanh (Palette Popover), đánh dấu cờ, chặn chuột phải và tự động nộp khi hết giờ. Trang kết quả tổng hợp điểm quy đổi 990, biểu đồ từng Part và khung nhận xét từ Gemini AI.")
    add_screenshot_placeholder(doc, "Màn hình Giới thiệu đề & Chọn chế độ Thi thử (Full Test / Kỹ năng / Part)")
    add_screenshot_placeholder(doc, "Màn hình Phòng thi thử TOEIC & Trang Kết quả chi tiết")

    add_h3(doc, "Luồng 3: Quản trị Hệ thống (Dashboard, Người dùng & Từ vựng)")
    add_p(doc, "Cổng Quản trị (Admin Portal) cung cấp Dashboard theo dõi chỉ số KPI, biểu đồ lượt nộp bài 7 ngày và hàng đợi phản ánh câu hỏi; màn hình Quản lý người dùng tích hợp xem chi tiết tài khoản (#STP-ID), khóa/mở khóa bảo vệ admin cuối và nhập/xuất CSV; màn hình Từ vựng tích hợp xem trước thẻ Flashcard 3D trực tiếp.")
    add_screenshot_placeholder(doc, "Màn hình Admin Dashboard & Hàng đợi kiểm duyệt phản ánh")
    add_screenshot_placeholder(doc, "Màn hình Quản lý Người dùng & Quản lý Từ vựng Flashcard")

    add_h3(doc, "Luồng 4: Ngân hàng câu hỏi, Bulk Import PDF/Word & Staging Review")
    add_p(doc, "Quản trị viên có thể tải lên đồng thời file đề thi và file lời giải (PDF hoặc DOCX). Hệ thống bóc tách tự động thành phiên Staging Review cho phép đối chiếu song song, dán ảnh trực tiếp bằng Ctrl+V, sinh Audio TTS cho Listening và xuất XML chuẩn 1.0 trước khi lưu chính thức vào Ngân hàng câu hỏi.")
    add_screenshot_placeholder(doc, "Màn hình Bulk Import PDF/Word & Staging Review đối chiếu đáp án")
    add_screenshot_placeholder(doc, "Màn hình Quản lý Đề thi chuẩn ETS & Kiểm định xuất bản 100%")
    doc.add_page_break()

    # ================= CHƯƠNG III =================
    add_h1(doc, "CHƯƠNG III: KIỂM THỬ THỦ CÔNG VÀ KIỂM THỬ TỰ ĐỘNG (HOÀNG MỸ LINH)")

    add_h2(doc, "3.1. Cơ sở lý thuyết và Ma trận kết hợp Kiểm thử Thủ công – Tự động")
    add_p(doc, "Theo chuẩn quốc tế ISTQB, kiểm thử phần mềm bao gồm hai hoạt động cốt lõi là Xác minh (Verification – xây dựng đúng đặc tả) và Thẩm định (Validation – đáp ứng đúng nhu cầu người dùng). Trong dự án StudyPrep, việc chỉ áp dụng đơn lẻ kiểm thử thủ công sẽ tốn nhiều thời gian khi hồi quy, ngược lại chỉ dùng kiểm thử tự động sẽ khó phát hiện các lỗi trải nghiệm UI/UX hoặc tràn bố cục trên thiết bị thật.")
    add_p(doc, "Vì vậy, nhóm áp dụng chiến lược kết hợp hai tầng kiểm thử bổ trợ lẫn nhau:")
    add_styled_table(
        doc,
        ["Tiêu chí", "Kiểm thử Thủ công (Manual Testing)", "Kiểm thử Tự động (PHPUnit + Playwright)"],
        [
            ["Mục tiêu trọng tâm", "Đánh giá cảm quan UI/UX, độ mượt luồng thao tác, tính đúng đắn nội dung tiếng Việt và các ca biên nghiệp vụ.", "Kiểm chứng hồi quy logic tính điểm, phân quyền (401/403), toàn vẹn CSDL, parser PDF/DOCX và độ ổn định trình duyệt."],
            ["Kỹ thuật thiết kế", "Phân vùng tương đương, phân tích giá trị biên, bảng quyết định, đoán lỗi (Error Guessing).", "Arrange-Act-Assert (AAA), SQLite in-memory cô lập dữ liệu, Mock/Fake dịch vụ AI, Playwright Auto-Wait."],
            ["Phạm vi áp dụng", "6 nhóm: Function, Validation, GUI, Security, Performance, Data trên US-04, US-07, US-12, US-13.", "46 file test PHPUnit (Feature & Unit) + bộ kịch bản Playwright E2E kiểm tra đa độ phân giải & console error."],
        ],
        col_widths_cm=[3.0, 6.5, 6.5],
        font_size=10.5,
    )

    add_h2(doc, "3.2. Thực nghiệm Kiểm thử Thủ công")
    add_p(doc, "Bộ Test Case kiểm thử thủ công được xây dựng chi tiết theo chuẩn biểu mẫu nhóm (chia 6 nhóm kỹ thuật: Function, Validation, GUI, Security, Performance, Data), thực thi trực tiếp trên trình duyệt Google Chrome/Edge ở 4 kích thước màn hình (1920x1080, 1366x768, 768x1024, 375x812) kèm đối chiếu trực tiếp MySQL.")
    add_styled_table(
        doc,
        ["Phân hệ kiểm thử", "Tổng Test Case", "Pass", "Fail (đã ghi nhận/sửa)", "Các lỗi điển hình phát hiện được"],
        [
            ["US-04: Luyện tập Reading", "90", "78", "12", "Chỉ số 'Trước: 40%' bị gán cứng; khóa chọn lại đáp án Part 5; thanh tiến độ giữ 0%; thoát không lưu chưa xóa DB."],
            ["US-07: Thi thử TOEIC", "60", "46", "14", "Lỗ hổng IDOR/Guest ở MockTestController; tạo đề động chưa trừ Energy; tràn ngang 734px trên Mobile 375px."],
            ["US-12: Quản trị Hệ thống", "50", "40 → 50", "10 (Đã fix 100%)", "Thiếu nút Xem chi tiết User; cho xóa Topic còn từ vựng; ảnh storage không resolve; thiếu middleware auth/admin trên /api/admin/*."],
            ["US-13: Quản trị Nội dung", "55", "55", "0", "Đã kiểm định 100% luồng Import PDF/Word, cắt ảnh Part 1 bỏ qua trang Directions, escape XML 1.0."],
        ],
        col_widths_cm=[3.8, 2.2, 1.8, 2.6, 5.6],
        font_size=10.0,
    )

    add_h3(doc, "Các lỗi nghiêm trọng phát hiện và khắc phục triệt để trong US-12 & Admin UI:")
    add_bullet(doc, "Bảo mật API quản trị (US12_44, US12_45): ", "Bổ sung nhóm middleware ['web', 'auth', 'admin'] cho /api/admin/questions/generate-tts và batch-generate-tts, trả về JSON 401 cho khách và 403 cho học viên/giảng viên.")
    add_bullet(doc, "Toàn vẹn Chủ đề & Từ vựng (US12_37, US12_25, US12_30): ", "Chặn xóa Topic khi còn từ vựng liên kết; chuẩn hóa hàm resolved_image_url kèm onerror fallback; đồng bộ maxlength (150/100/1000) và bỏ giá trị mẫu '13 ký tự' gây hiểu nhầm.")
    add_bullet(doc, "Dashboard & Xem chi tiết User (US12_08, US12_16, US12_17): ", "Bổ sung Modal chỉ đọc #modal-view-user; tự động chuyển Feedback PENDING sang RESOLVED khi Admin duyệt/cập nhật câu hỏi; tinh gọn icon/text trùng lặp trên 11 màn Admin.")

    add_h2(doc, "3.3. Thực nghiệm Kiểm thử Tự động (PHPUnit & Playwright E2E)")
    add_p(doc, "Hệ thống kiểm thử tự động chính của StudyPrep được xây dựng trên nền tảng PHPUnit 12.x kết hợp Laravel Test Runner. Toàn bộ bài test chạy trên cơ sở dữ liệu SQLite trong bộ nhớ (SQLite :memory:) với trait RefreshDatabase nhằm đảm bảo tốc độ thực thi nhanh, độc lập hoàn toàn với dữ liệu thật và dễ dàng tích hợp CI/CD.")

    add_h3(doc, "Kiến trúc tổ chức bộ Test tự động:")
    add_bullet(doc, "Nhóm Feature Tests – Học viên: ", "Bao phủ xác thực, hồ sơ, luyện tập 4 kỹ năng, luồng thi thử MockTestFlowTest, tích lũy Energy, Flashcard, Lịch sử và Thống kê.")
    add_bullet(doc, "Nhóm Feature Tests – Quản trị (tests/Feature/Admin/): ", "DashboardControllerTest, UserControllerTest, VocabularyControllerTest, VocabularyComprehensiveTest, QuestionControllerTest, TestControllerTest, DocxAndStagingImportTest, PdfExamImportTest và AdminSecurityAndEndToEndAuditTest.")
    add_bullet(doc, "Nhóm Unit Tests: ", "Kiểm thử độc lập các Service tính điểm, chuẩn hóa XML 1.0, tách câu hỏi PDF/Word và thuật toán SM-2.")

    add_h3(doc, "Kết quả thực thi và Định hướng Playwright E2E:")
    add_styled_table(
        doc,
        ["Bộ kiểm thử", "Số file / Kịch bản", "Số lượng Tests", "Số lượng Assertions", "Kết quả đạt được"],
        [
            ["Toàn bộ bộ PHPUnit (Feature + Unit)", "46 files", "517 tests", "3.141 assertions", "Pass 100% (trên môi trường chuẩn hóa SQLite :memory:)"],
            ["Bộ test US-12 sau khi fix 10 bug", "5 files Admin trọng tâm", "393 tests", "1.784 assertions", "Pass 100% (0 fail, 0 skipped, Pint PSR-12 passed)"],
            ["Playwright E2E Audit (11 màn Admin)", "11 màn hình × 3 viewport", "33 lượt quét DOM", "Kiểm tra overflow, console, icon/text", "Pass 100% (0 pageerror, 0 brokenImg, 0 tràn ngang)"],
        ],
        col_widths_cm=[4.2, 2.8, 2.4, 2.8, 3.8],
        font_size=10.0,
    )
    add_p(doc, "Định hướng sử dụng Playwright: Dự án chốt PHPUnit làm công cụ kiểm thử tự động chính cho nghiệp vụ Backend/Database nhờ tốc độ cao (~17–40 giây toàn bộ suite) và chi phí bảo trì thấp; đồng thời sử dụng Playwright làm công cụ bổ trợ cho các luồng End-to-End có tương tác JavaScript phức tạp trên trình duyệt thật (phát Audio/TTS, ghi âm Speaking, đồng hồ thi thử, Responsive Mobile và kiểm tra trực quan).")
    doc.add_page_break()

    # ================= CHƯƠNG IV =================
    add_h1(doc, "CHƯƠNG IV: TRIỂN KHAI, ĐÁNH GIÁ VÀ HƯỚNG PHÁT TRIỂN")

    add_h2(doc, "4.1. Môi trường triển khai và Đóng gói vận hành")
    add_p(doc, "Hệ thống StudyPrep được triển khai và kiểm thử ổn định trên môi trường Windows 11 với Laragon (PHP 8.5, MySQL 8.x, Apache/Nginx) hoặc Laravel Built-in Server, kết hợp Python 3.10+ cùng thư viện PyMuPDF (fitz) và Pillow phục vụ pipeline bóc tách đề thi PDF. Các thông số nhạy cảm như GEMINI_API_KEY, GOOGLE_CLIENT_ID, GOOGLE_DRIVE_CREDENTIALS được tách riêng trong tệp .env, không lưu cứng trong mã nguồn.")
    add_p(doc, "Để đảm bảo vận hành lâu dài không phình dung lượng ổ đĩa, hệ thống tích hợp cơ chế tự động dọn dẹp thư mục tạm staging/import_* quá 24 giờ và chuẩn hóa toàn bộ mã nguồn qua Laravel Pint trước khi phát hành.")

    add_h2(doc, "4.2. Đánh giá kết quả đạt được")
    add_p(doc, "So với mục tiêu đề ra ban đầu, hệ thống StudyPrep đã hoàn thiện và đáp ứng đầy đủ các tiêu chí của một nền tảng luyện thi TOEIC 4 kỹ năng hiện đại:")
    add_bullet(doc, "Về mặt nghiệp vụ: ", "Hỗ trợ trọn vẹn 15 phần thi TOEIC chuẩn ETS, tách bạch điểm luyện tập và điểm thi thử thang 990, tích hợp chấm điểm Speaking/Writing bằng Gemini AI và hệ thống Flashcard gắn với Energy.")
    add_bullet(doc, "Về công cụ quản trị: ", "Rút ngắn đáng kể thời gian nhập liệu nhờ Bulk Import PDF/Word và màn hình Staging Review trực quan, kèm quy trình kiểm định đề 100% trước khi xuất bản.")
    add_bullet(doc, "Về chất lượng phần mềm: ", "Độ bao phủ kiểm thử cao với 517 tests PHPUnit (3.141 assertions), bộ Test Case thủ công bài bản và rà soát E2E/Responsive trên trình duyệt thật.")

    add_h2(doc, "4.3. Hạn chế và Hướng phát triển")
    add_p(doc, "Bên cạnh những kết quả đạt được, hệ thống vẫn còn một số điểm cần tiếp tục hoàn thiện trong các phiên bản tiếp theo:")
    add_bullet(doc, "Hạn chế hiện tại: ", "Chưa có chế độ Mini Test rút gọn (50 câu); cần tiếp tục vá triệt để các bug bảo mật IDOR/Guest và lỗi giao diện Mobile ở phân hệ Thi thử (US-07) đã được phát hiện trong đợt kiểm thử E2E; phụ thuộc vào hạn mức (quota) của Google Gemini API miễn phí khi lượng truy cập tăng cao.")
    add_bullet(doc, "Hướng phát triển: ", "Bổ sung chế độ Mini Test & Placement Test đánh giá đầu vào tự động; triển khai hàng đợi Redis Queue cho tác vụ chấm AI và sinh Audio hàng loạt; tích hợp Playwright vào quy trình GitHub Actions CI/CD chạy tự động trước mỗi lần merge code; phát triển ứng dụng di động (Mobile App) đồng bộ tiến độ với nền tảng web.")

    add_h1(doc, "KẾT LUẬN VÀ TÀI LIỆU THAM KHẢO")
    add_p(doc, "Qua quá trình nghiên cứu, thiết kế, cài đặt và kiểm thử hệ thống StudyPrep, nhóm thực hiện đã làm chủ được quy trình xây dựng ứng dụng web quy mô vừa và lớn trên nền tảng Laravel, kết hợp xử lý tài liệu Python/XML và trí tuệ nhân tạo Gemini AI. Quan trọng hơn, việc áp dụng nghiêm túc quy trình kiểm thử Thủ công kết hợp Tự động đã giúp phát hiện và xử lý kịp thời các lỗ hổng bảo mật, sai lệch dữ liệu và tối ưu trải nghiệm người dùng trước khi bàn giao.")
    add_p(doc, "Tài liệu tham khảo:", bold=True, before=8, after=3)
    refs = [
        "[1] Laravel LLC, Laravel 13.x Official Documentation (Routing, Eloquent ORM, Validation, Testing), https://laravel.com/docs.",
        "[2] ETS (Educational Testing Service), TOEIC Listening & Reading / Speaking & Writing Examinee Handbook.",
        "[3] ISTQB, Certified Tester Foundation Level (CTFL) Syllabus v4.0 – Software Testing Principles & Techniques.",
        "[4] Google AI for Developers, Gemini API Documentation & Structured JSON Output.",
        "[5] Microsoft / Playwright, End-to-End Testing Documentation, https://playwright.dev.",
        "[6] Artifex Software, PyMuPDF (fitz) Documentation for PDF Extraction & Rendering.",
    ]
    for ref in refs:
        add_p(doc, ref, size=11.5, before=2, after=2)

    doc.save(OUT_DOCX)
    print(f"SUCCESS: Generated {OUT_DOCX}")


if __name__ == "__main__":
    build_document()
