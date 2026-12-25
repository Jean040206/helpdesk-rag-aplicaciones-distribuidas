"""Convierte docs/informe_u2.md a un DOCX con portada, tablas e imágenes.

Uso:
    python md_a_docx.py

El documento resultante es docs/Informe_U2_HelpDesk_RAG.docx.
No requiere dependencias externas aparte de python-docx y Pillow.
"""

from __future__ import annotations

import re
from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK, WD_LINE_SPACING
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor
from docx.image.image import Image as DocxImage

BASE = Path(__file__).resolve().parent
DOCS = BASE
MD_PATH = DOCS / "informe_u2.md"
OUT_PATH = DOCS / "Informe_U2_HelpDesk_RAG.docx"

AZUL = RGBColor(0x1F, 0x3A, 0x5F)
GRIS = RGBColor(0x55, 0x5F, 0x6D)
GRIS_CLARO = "F2F4F7"
AZUL_CLARO = "DCE6F2"

figura = 0


def set_cell_shading(cell, color: str) -> None:
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), color)
    tc_pr.append(shd)


def set_paragraph_shading(paragraph, color: str) -> None:
    p_pr = paragraph._p.get_or_add_pPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), color)
    p_pr.append(shd)


def add_page_number(paragraph) -> None:
    run = paragraph.add_run()
    fld_begin = OxmlElement("w:fldChar")
    fld_begin.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = "PAGE"
    fld_end = OxmlElement("w:fldChar")
    fld_end.set(qn("w:fldCharType"), "end")
    run._r.append(fld_begin)
    run._r.append(instr)
    run._r.append(fld_end)


def style_document(doc: Document) -> None:
    normal = doc.styles["Normal"]
    normal.font.name = "Calibri"
    normal.font.size = Pt(10.5)
    normal.element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
    normal.paragraph_format.line_spacing = 1.12
    normal.paragraph_format.space_after = Pt(4)

    for name, size in (("Heading 1", 15), ("Heading 2", 12.5), ("Heading 3", 11)):
        style = doc.styles[name]
        style.font.name = "Calibri"
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = AZUL
        style.paragraph_format.space_before = Pt(12 if name == "Heading 1" else 9)
        style.paragraph_format.space_after = Pt(5)
        style.paragraph_format.keep_with_next = True

    for section in doc.sections:
        section.page_width = Cm(21)
        section.page_height = Cm(29.7)
        section.top_margin = Cm(2.1)
        section.bottom_margin = Cm(2.0)
        section.left_margin = Cm(2.2)
        section.right_margin = Cm(2.2)

    section = doc.sections[0]
    section.different_first_page_header_footer = True

    header = section.header.paragraphs[0]
    header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    hrun = header.add_run("HelpDesk RAG — Informe del Avance U2 | Grupo 02")
    hrun.font.size = Pt(8)
    hrun.font.color.rgb = GRIS
    hrun.italic = True

    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    frun = footer.add_run("Universidad Nacional del Santa • Aplicaciones Distribuidas I • ")
    frun.font.size = Pt(8)
    frun.font.color.rgb = GRIS
    add_page_number(footer)


def add_cover(doc: Document) -> None:
    def p(text="", size=11, bold=False, color=None, space_after=6, italic=False):
        par = doc.add_paragraph()
        par.alignment = WD_ALIGN_PARAGRAPH.CENTER
        par.paragraph_format.space_after = Pt(space_after)
        run = par.add_run(text)
        run.font.size = Pt(size)
        run.bold = bold
        run.italic = italic
        if color is not None:
            run.font.color.rgb = color
        return par

    p("UNIVERSIDAD NACIONAL DEL SANTA", 16, True, AZUL, 4)
    p("FACULTAD DE INGENIERÍA", 12, True, GRIS, 2)
    p("ESCUELA PROFESIONAL DE SISTEMAS E INFORMÁTICA", 11, False, GRIS, 28)
    p("APLICACIONES DISTRIBUIDAS I — T1", 11, True, GRIS, 34)
    p("HelpDesk RAG", 30, True, AZUL, 6)
    p("Plataforma web para gestión inteligente de tickets y soporte TI", 14, False, GRIS, 14)
    p("INFORME DEL SEGUNDO AVANCE — SEMANA 11", 12, True, AZUL, 36)
    p("Docente: Johan Max Alexander López Heredia", 11, False, None, 20)
    p("GRUPO 02", 12, True, AZUL, 8)

    members = [
        "Flores Vásquez Walter Jeanpierre — 0202414015",
        "Prado Rímac Dastin Joel — 0202414039",
        "Chávez Huingo Luis Angel — 0202414011",
        "Salinas Pinedo Carlos Yampier — 0202414047",
        "Olortigue Gil Sander Sleyther — 0202414032",
    ]
    for member in members:
        p(member, 10.5, False, None, 2)

    p("", 10, False, None, 28)
    p("Nuevo Chimbote — 2026", 11, True, GRIS, 2)

    doc.add_page_break()


INLINE_RE = re.compile(
    r"(\*\*.+?\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\)|\*[^*]+\*)"
)


def add_inline(paragraph, text: str, size: float | None = None, color=None, italic=False, bold=False):
    """Agrega runs con formato inline (negrita, código, enlaces, cursiva)."""
    pos = 0
    for match in INLINE_RE.finditer(text):
        if match.start() > pos:
            run = paragraph.add_run(text[pos:match.start()])
            _format_run(run, size, color, italic, bold)
        token = match.group(0)
        if token.startswith("**") and token.endswith("**"):
            run = paragraph.add_run(token[2:-2])
            _format_run(run, size, color, italic, True)
        elif token.startswith("`") and token.endswith("`"):
            run = paragraph.add_run(token[1:-1])
            _format_run(run, size, color, italic, bold)
            run.font.name = "Consolas"
            run.font.size = Pt((size or 10.5) - 0.8)
            run.font.color.rgb = RGBColor(0x7A, 0x1F, 0x1F)
        elif token.startswith("["):
            link_text = token[1:token.index("]")]
            run = paragraph.add_run(link_text)
            _format_run(run, size, color, italic, bold)
            run.underline = True
            run.font.color.rgb = RGBColor(0x1F, 0x4E, 0x79)
        elif token.startswith("*") and token.endswith("*") and len(token) > 2:
            run = paragraph.add_run(token[1:-1])
            _format_run(run, size, color, True, bold)
        pos = match.end()

    if pos < len(text):
        run = paragraph.add_run(text[pos:])
        _format_run(run, size, color, italic, bold)


def _format_run(run, size, color, italic, bold):
    if size:
        run.font.size = Pt(size)
    if color is not None:
        run.font.color.rgb = color
    if italic:
        run.italic = True
    if bold:
        run.bold = True


def add_code_block(doc: Document, lines: list[str], lang: str) -> None:
    text = "\n".join(lines)
    par = doc.add_paragraph()
    par.paragraph_format.left_indent = Cm(0.3)
    par.paragraph_format.space_before = Pt(4)
    par.paragraph_format.space_after = Pt(6)
    par.paragraph_format.line_spacing = 1.0
    set_paragraph_shading(par, GRIS_CLARO)
    run = par.add_run(text)
    run.font.name = "Consolas"
    run.font.size = Pt(8.2)
    run.font.color.rgb = RGBColor(0x33, 0x33, 0x33)
    run._r.get_or_add_rPr().rFonts.set(qn("w:eastAsia"), "Consolas")


def add_image(doc: Document, path: Path, alt: str) -> None:
    global figura
    if not path.exists():
        par = doc.add_paragraph()
        par.add_run(f"[Imagen no encontrada: {path}]").italic = True
        return

    figura += 1
    max_w_cm = 16.2
    max_h_cm = 19.5
    img = DocxImage.from_file(str(path))
    w_px, h_px = img.px_width, img.px_height
    width_cm = max_w_cm
    height_cm = width_cm * h_px / w_px
    if height_cm > max_h_cm:
        height_cm = max_h_cm
        width_cm = height_cm * w_px / h_px

    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    par.paragraph_format.space_before = Pt(6)
    par.paragraph_format.space_after = Pt(2)
    par.paragraph_format.keep_with_next = True
    par.add_run().add_picture(str(path), width=Cm(width_cm))

    caption = doc.add_paragraph()
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    caption.paragraph_format.space_after = Pt(8)
    run = caption.add_run(f"Figura {figura}. {alt}")
    run.italic = True
    run.font.size = Pt(8.5)
    run.font.color.rgb = GRIS


def parse_table(lines: list[str]) -> list[list[str]]:
    rows = []
    for line in lines:
        raw = line.strip().strip("|")
        rows.append([cell.strip() for cell in raw.split("|")])
    return rows


def is_separator(line: str) -> bool:
    return bool(re.match(r"^\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)+\|?$", line.strip()))


def add_table(doc: Document, lines: list[str]) -> None:
    rows = parse_table(lines)
    if len(rows) < 2:
        return
    header = rows[0]
    body = rows[2:] if is_separator(lines[1]) else rows[1:]
    cols = len(header)
    table = doc.add_table(rows=1, cols=cols)
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = True

    hdr = table.rows[0]
    for idx, text in enumerate(header):
        cell = hdr.cells[idx]
        cell.text = ""
        par = cell.paragraphs[0]
        par.paragraph_format.space_after = Pt(1)
        add_inline(par, text, size=8.3, bold=True)
        set_cell_shading(cell, AZUL_CLARO)

    tr_pr = hdr._tr.get_or_add_trPr()
    tbl_header = OxmlElement("w:tblHeader")
    tbl_header.set(qn("w:val"), "true")
    tr_pr.append(tbl_header)

    for row_data in body:
        row = table.add_row()
        for idx in range(cols):
            cell = row.cells[idx]
            cell.text = ""
            par = cell.paragraphs[0]
            par.paragraph_format.space_after = Pt(1)
            par.paragraph_format.line_spacing = 1.0
            text = row_data[idx] if idx < len(row_data) else ""
            add_inline(par, text, size=8.0)

    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def add_body(doc: Document, md: str) -> None:
    lines = md.splitlines()
    # Saltar la portada en Markdown (todo antes del primer separador ---)
    start = 0
    for idx, line in enumerate(lines):
        if line.strip() == "---":
            start = idx + 1
            break

    in_code = False
    code_lang = ""
    code_lines: list[str] = []
    table_lines: list[str] = []
    erd_inserted = False

    def flush_table():
        nonlocal table_lines
        if table_lines:
            add_table(doc, table_lines)
            table_lines = []

    for raw in lines[start:]:
        line = raw.rstrip()

        if in_code:
            if line.strip().startswith("```"):
                if code_lang == "mermaid":
                    if not erd_inserted:
                        add_image(doc, DOCS / "capturas" / "erd.png",
                                  "Diagrama entidad-relación de HelpDesk RAG (14 tablas de negocio).")
                        erd_inserted = True
                else:
                    add_code_block(doc, code_lines, code_lang)
                in_code = False
                code_lang = ""
                code_lines = []
            else:
                code_lines.append(raw)
            continue

        if line.strip().startswith("```"):
            flush_table()
            in_code = True
            code_lang = line.strip().strip("`").strip().lower()
            code_lines = []
            continue

        if line.strip().startswith("|"):
            table_lines.append(line)
            continue
        else:
            flush_table()

        stripped = line.strip()

        if not stripped:
            continue

        if stripped == "---":
            continue

        if stripped.startswith("!["):
            m = re.match(r"!\[([^\]]*)\]\(([^)]+)\)", stripped)
            if m:
                alt, rel = m.group(1), m.group(2)
                add_image(doc, DOCS / rel, alt)
            continue

        if stripped.startswith("#"):
            level = len(stripped) - len(stripped.lstrip("#"))
            text = stripped[level:].strip()
            if level <= 2:
                style = "Heading 1"
            elif level == 3:
                style = "Heading 2"
            else:
                style = "Heading 3"
            par = doc.add_paragraph(style=style)
            add_inline(par, text)
            continue

        if stripped.startswith(">"):
            par = doc.add_paragraph()
            par.paragraph_format.left_indent = Cm(0.6)
            par.paragraph_format.space_after = Pt(6)
            add_inline(par, stripped.lstrip("> ").strip(), size=9.5, color=GRIS, italic=True)
            continue

        m = re.match(r"^[-*]\s+(.*)$", stripped)
        if m:
            par = doc.add_paragraph(style="List Bullet")
            par.paragraph_format.space_after = Pt(2)
            add_inline(par, m.group(1))
            continue

        m = re.match(r"^(\d+)\.\s+(.*)$", stripped)
        if m:
            par = doc.add_paragraph()
            par.paragraph_format.left_indent = Cm(0.75)
            par.paragraph_format.first_line_indent = Cm(-0.45)
            par.paragraph_format.space_after = Pt(2)
            num = par.add_run(f"{m.group(1)}. ")
            num.bold = True
            add_inline(par, m.group(2))
            continue

        par = doc.add_paragraph()
        par.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
        add_inline(par, stripped)

    if in_code and code_lines:
        add_code_block(doc, code_lines, code_lang)
    flush_table()


def main() -> None:
    md = MD_PATH.read_text(encoding="utf-8")
    doc = Document()
    style_document(doc)
    add_cover(doc)
    add_body(doc, md)
    doc.save(OUT_PATH)
    print(f"Generado: {OUT_PATH}")
    print(f"Tamaño: {OUT_PATH.stat().st_size} bytes")


if __name__ == "__main__":
    main()
