"""Convierte los documentos Markdown de U3 a DOCX (informe y artículo).

Uso:
    python md_a_docx_u3.py informe
    python md_a_docx_u3.py articulo
    python md_a_docx_u3.py todos

Salidas:
    docs/Informe_U3_HelpDesk_RAG.docx
    06_Investigacion/articulo.docx

Requiere python-docx y Pillow (no usa Pandoc).
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.image.image import Image as DocxImage
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

BASE = Path(__file__).resolve().parent
ROOT = BASE.parent

AZUL = RGBColor(0x1F, 0x3A, 0x5F)
GRIS = RGBColor(0x55, 0x5F, 0x6D)
GRIS_CLARO = "F2F4F7"
AZUL_CLARO = "DCE6F2"

MIEMBROS = [
    "Flores Vásquez Walter Jeanpierre — 0202414015",
    "Prado Rímac Dastin Joel — 0202414039",
    "Chávez Huingo Luis Angel — 0202414011",
    "Salinas Pinedo Carlos Yampier — 0202414047",
    "Olortigue Gil Sander Sleyther — 0202414032",
]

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


def style_document(doc: Document, header_text: str) -> None:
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
    hrun = header.add_run(header_text)
    hrun.font.size = Pt(8)
    hrun.font.color.rgb = GRIS
    hrun.italic = True

    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    frun = footer.add_run("Universidad Nacional del Santa • Aplicaciones Distribuidas I • ")
    frun.font.size = Pt(8)
    frun.font.color.rgb = GRIS
    add_page_number(footer)


def _cover_paragraph(doc: Document, text: str = "", size: float = 11, bold: bool = False,
                     color=None, space_after: int = 6, italic: bool = False):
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


def add_cover_informe(doc: Document) -> None:
    p = lambda *a, **k: _cover_paragraph(doc, *a, **k)
    p("UNIVERSIDAD NACIONAL DEL SANTA", 16, True, AZUL, 4)
    p("FACULTAD DE INGENIERÍA", 12, True, GRIS, 2)
    p("ESCUELA PROFESIONAL DE SISTEMAS E INFORMÁTICA", 11, False, GRIS, 28)
    p("APLICACIONES DISTRIBUIDAS I — T1", 11, True, GRIS, 34)
    p("HelpDesk RAG", 30, True, AZUL, 6)
    p("Plataforma web para gestión inteligente de tickets y soporte TI", 14, False, GRIS, 14)
    p("INFORME DEL TERCER AVANCE (U3)", 12, True, AZUL, 36)
    p("Docente: Johan Max Alexander López Heredia", 11, False, None, 20)
    p("GRUPO 02", 12, True, AZUL, 8)
    for member in MIEMBROS:
        p(member, 10.5, False, None, 2)
    p("", 10, False, None, 24)
    p("Nuevo Chimbote — 2026", 11, True, GRIS, 2)
    doc.add_page_break()


def add_cover_articulo(doc: Document) -> None:
    p = lambda *a, **k: _cover_paragraph(doc, *a, **k)
    p("UNIVERSIDAD NACIONAL DEL SANTA", 14, True, AZUL, 4)
    p("FACULTAD DE INGENIERÍA", 11, True, GRIS, 2)
    p("ESCUELA PROFESIONAL DE SISTEMAS E INFORMÁTICA", 10.5, False, GRIS, 22)
    p("Evaluación comparativa de un asistente RAG frente a un LLM sin contexto en la gestión de tickets de soporte TI: un estudio exploratorio con datos sintéticos", 19, True, AZUL, 14)
    p("Flores Vásquez Walter Jeanpierre¹, Prado Rímac Dastin Joel¹, Chávez Huingo Luis Angel¹, Salinas Pinedo Carlos Yampier¹, Olortigue Gil Sander Sleyther¹", 11, False, None, 8)
    p("¹ Universidad Nacional del Santa, Facultad de Ingeniería, Escuela Profesional de Sistemas e Informática, Nuevo Chimbote, Perú.", 10, False, GRIS, 26)
    p("Curso: Aplicaciones Distribuidas I — T1", 11, False, None, 4)
    p("Docente: Johan Max Alexander López Heredia", 11, False, None, 4)
    p("Grupo: 02", 11, False, None, 4)
    p("Fecha: 25 de diciembre de 2026", 11, False, None, 28)
    p("Artículo de investigación — Avance U3", 11, True, AZUL, 4)
    p("Nuevo Chimbote — 2026", 11, True, GRIS, 2)
    doc.add_page_break()


INLINE_RE = re.compile(r"(\*\*.+?\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\)|\*[^*]+\*)")


def _format_run(run, size, color, italic, bold):
    if size:
        run.font.size = Pt(size)
    if color is not None:
        run.font.color.rgb = color
    if italic:
        run.italic = True
    if bold:
        run.bold = True


def add_inline(paragraph, text: str, size: float | None = None, color=None, italic=False, bold=False):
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


def add_code_block(doc: Document, lines: list[str]) -> None:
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


def add_image(doc: Document, path: Path, alt: str, base_dir: Path) -> None:
    global figura
    if not path.exists():
        par = doc.add_paragraph()
        par.add_run(f"[Imagen no encontrada: {path}]").italic = True
        return
    figura += 1
    alt_limpio = re.sub(r"^Figura\s+\d+\.\s*", "", alt)
    max_w_cm = 16.2
    max_h_cm = 19.0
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
    run = caption.add_run(f"Figura {figura}. {alt_limpio}")
    run.italic = True
    run.font.size = Pt(8.5)
    run.font.color.rgb = GRIS


def parse_table(lines: list[str]) -> list[list[str]]:
    rows = []
    for line in lines:
        raw = line.strip().strip("|")
        cells = [cell.strip() for cell in raw.split("|")]
        rows.append(cells)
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
    h_size = 8.0 if cols >= 7 else 8.3
    b_size = 7.2 if cols >= 7 else (7.7 if cols >= 5 else 8.0)

    hdr = table.rows[0]
    for idx, text in enumerate(header):
        cell = hdr.cells[idx]
        cell.text = ""
        par = cell.paragraphs[0]
        par.paragraph_format.space_after = Pt(1)
        add_inline(par, text, size=h_size, bold=True)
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
            add_inline(par, text, size=b_size)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def add_body(doc: Document, md: str, docs_dir: Path) -> None:
    lines = md.splitlines()
    start = 0
    for idx, line in enumerate(lines):
        if line.strip() == "---":
            start = idx + 1
            break

    in_code = False
    code_lines: list[str] = []
    table_lines: list[str] = []

    def flush_table():
        nonlocal table_lines
        if table_lines:
            add_table(doc, table_lines)
            table_lines = []

    for raw in lines[start:]:
        line = raw.rstrip()
        if in_code:
            if line.strip().startswith("```"):
                add_code_block(doc, code_lines)
                in_code = False
                code_lines = []
            else:
                code_lines.append(raw)
            continue

        if line.strip().startswith("```"):
            flush_table()
            in_code = True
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
                add_image(doc, docs_dir / rel, alt, docs_dir)
            continue

        # Evita duplicar el pie de figura que ya agrega add_image.
        if re.match(r"^\*\*Figura\s+\d+\.\*\*", stripped):
            continue

        if stripped.startswith("#"):
            level = len(stripped) - len(stripped.lstrip("#"))
            text = stripped[level:].strip()
            style = "Heading 1" if level <= 2 else ("Heading 2" if level == 3 else "Heading 3")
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
        add_code_block(doc, code_lines)
    flush_table()


def build(md_path: Path, out_path: Path, cover, header: str) -> None:
    global figura
    figura = 0
    md = md_path.read_text(encoding="utf-8")
    doc = Document()
    style_document(doc, header)
    cover(doc)
    add_body(doc, md, md_path.parent)
    doc.save(out_path)
    print(f"Generado: {out_path} ({out_path.stat().st_size} bytes)")


def main() -> None:
    modo = sys.argv[1].lower() if len(sys.argv) > 1 else "todos"
    if modo in ("informe", "todos"):
        build(
            ROOT / "docs" / "informe_u3.md",
            ROOT / "docs" / "Informe_U3_HelpDesk_RAG.docx",
            add_cover_informe,
            "HelpDesk RAG — Informe del Avance U3 | Grupo 02",
        )
    if modo in ("articulo", "todos"):
        build(
            ROOT / "06_Investigacion" / "articulo.md",
            ROOT / "06_Investigacion" / "articulo.docx",
            add_cover_articulo,
            "HelpDesk RAG — Artículo de investigación U3 | Grupo 02",
        )


if __name__ == "__main__":
    main()
