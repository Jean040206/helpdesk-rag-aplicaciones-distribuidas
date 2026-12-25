"""Genera los PDF de U3 desde Markdown: HTML + Chromium (Playwright) y portada.

Uso:
    python md_a_pdf_u3.py informe
    python md_a_pdf_u3.py articulo
    python md_a_pdf_u3.py todos

Salidas:
    docs/Informe_U3_HelpDesk_RAG.pdf
    06_Investigacion/articulo.pdf

Requiere Python (`markdown`, `pypdf`), Node con `playwright-core` instalado en
Avance_U3 (ya es devDependency del proyecto) y Chrome o Edge local. El DOCX
equivalente se genera con `md_a_docx_u3.py`; este script reproduce la misma
estructura (portada, estilos, tablas, figuras, cabecera y pie con numeracion).
"""

from __future__ import annotations

import html as html_lib
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

import markdown as mdlib
from pypdf import PdfReader, PdfWriter

BASE = Path(__file__).resolve().parent
ROOT = BASE.parent
NODE_RENDER = BASE / "render_pdf_u3.mjs"

AZUL = "#1F3A5F"
GRIS = "#555F6D"

MIEMBROS = [
    "Flores Vásquez Walter Jeanpierre — 0202414015",
    "Prado Rímac Dastin Joel — 0202414039",
    "Chávez Huingo Luis Angel — 0202414011",
    "Salinas Pinedo Carlos Yampier — 0202414047",
    "Olortigue Gil Sander Sleyther — 0202414032",
]

CSS_COMUN = f"""
@charset "utf-8";
html {{ background: #ffffff; }}
body {{
    margin: 0;
    font-family: "Calibri", "Segoe UI", Arial, sans-serif;
    font-size: 10.5pt;
    line-height: 1.12;
    color: #222222;
}}
p {{ margin: 0 0 4pt 0; text-align: justify; orphans: 2; widows: 2; }}
h1, h2, h3, h4 {{ color: {AZUL}; font-weight: 700; line-height: 1.1; page-break-after: avoid; break-after: avoid; }}
h1, h2 {{ font-size: 15pt; margin: 12pt 0 5pt 0; }}
h3 {{ font-size: 12.5pt; margin: 9pt 0 5pt 0; }}
h4 {{ font-size: 11pt; margin: 9pt 0 5pt 0; }}
ul, ol {{ margin: 2pt 0 5pt 0; padding-left: 0.68cm; }}
li {{ margin: 0 0 2pt 0; }}
li p {{ margin: 0 0 2pt 0; text-align: left; }}
ul li::marker {{ font-size: 0.9em; }}
code {{
    font-family: "Consolas", "Courier New", monospace;
    font-size: 0.92em;
    color: #7A1F1F;
}}
a {{ color: #1F4E79; text-decoration: underline; }}
strong {{ font-weight: 700; }}
pre {{
    background: #F2F4F7;
    margin: 4pt 0 6pt 0;
    padding: 5pt 7pt;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    page-break-inside: avoid;
    break-inside: avoid;
}}
pre code {{
    font-family: "Consolas", "Courier New", monospace;
    font-size: 8.2pt;
    color: #333333;
    line-height: 1.04;
}}
blockquote {{
    margin: 4pt 0 6pt 0.6cm;
    color: {GRIS};
    font-style: italic;
    font-size: 9.5pt;
}}
blockquote p {{ margin: 0 0 2pt 0; text-align: left; }}
figure.fig {{
    margin: 6pt 0 8pt 0;
    text-align: center;
    page-break-inside: avoid;
    break-inside: avoid;
}}
figure.fig img {{
    max-width: 16.2cm;
    max-height: 19cm;
    width: auto;
    height: auto;
}}
figcaption {{
    margin-top: 2pt;
    font-size: 8.5pt;
    font-style: italic;
    color: {GRIS};
}}
.fig-missing {{ font-style: italic; color: {GRIS}; }}
table.t {{
    width: 100%;
    table-layout: auto;
    border-collapse: collapse;
    margin: 5pt 0 8pt 0;
    font-size: 7.9pt;
    line-height: 1.05;
    page-break-inside: auto;
}}
table.t thead {{ display: table-header-group; }}
table.t tr {{ page-break-inside: avoid; break-inside: avoid; }}
table.t th, table.t td {{
    border: 0.5pt solid #7F8C9A;
    padding: 2pt 2.6pt;
    vertical-align: top;
    text-align: left;
    overflow-wrap: break-word;
    word-break: normal;
}}
table.t th {{
    background: #DCE6F2;
    font-weight: 700;
    font-size: 8.1pt;
}}
table.t td p, table.t th p {{ margin: 0; text-align: left; }}
table.t code {{ font-size: 0.9em; }}
"""

# Ajuste de densidad para tablas anchas (como el DOCX, que reduce la fuente).
for _cols, _td, _th in (
    (5, 7.6, 8.0), (6, 7.6, 8.0),
    (7, 7.1, 7.5), (8, 7.1, 7.5), (9, 7.1, 7.5),
    (10, 6.6, 6.9), (11, 6.6, 6.9), (12, 6.6, 6.9), (13, 6.6, 6.9),
    (14, 6.2, 6.5), (15, 6.2, 6.5), (16, 6.2, 6.5),
):
    CSS_COMUN += f"""
table.t.cols-{_cols} {{ font-size: {_td}pt; }}
table.t.cols-{_cols} th {{ font-size: {_th}pt; }}
"""
    if _cols >= 10:
        CSS_COMUN += f"""
table.t.cols-{_cols} th, table.t.cols-{_cols} td {{ padding: 1.6pt 1.8pt; }}
"""

CSS_PORTADA = """
.cover { text-align: center; }
.cover p { margin: 0; text-align: center; }
.c-blue { color: #1F3A5F; font-weight: 700; }
.c-gray { color: #555F6D; font-weight: 700; }
.c-gray-thin { color: #555F6D; }
"""


def _p(texto: str, tam: float, negrita: bool = False, color: str | None = None,
       despues: int = 6, italic: bool = False) -> str:
    estilos = [f"font-size:{tam}pt", f"margin:0 0 {despues}pt 0"]
    if negrita:
        estilos.append("font-weight:700")
    if color:
        estilos.append(f"color:{color}")
    if italic:
        estilos.append("font-style:italic")
    return f'<p style="{";".join(estilos)}">{html_lib.escape(texto)}</p>'


def portada_informe() -> str:
    partes = [
        _p("UNIVERSIDAD NACIONAL DEL SANTA", 16, True, AZUL, 4),
        _p("FACULTAD DE INGENIERÍA", 12, True, GRIS, 2),
        _p("ESCUELA PROFESIONAL DE SISTEMAS E INFORMÁTICA", 11, False, GRIS, 28),
        _p("APLICACIONES DISTRIBUIDAS I — T1", 11, True, GRIS, 34),
        _p("HelpDesk RAG", 30, True, AZUL, 6),
        _p("Plataforma web para gestión inteligente de tickets y soporte TI", 14, False, GRIS, 14),
        _p("INFORME DEL TERCER AVANCE (U3)", 12, True, AZUL, 36),
        _p("Docente: Johan Max Alexander López Heredia", 11, False, None, 20),
        _p("GRUPO 02", 12, True, AZUL, 8),
    ]
    for miembro in MIEMBROS:
        partes.append(_p(miembro, 10.5, False, None, 2))
    partes.append('<p style="font-size:10pt;margin:0 0 22pt 0">&nbsp;</p>')
    partes.append(_p("Nuevo Chimbote — 2026", 11, True, GRIS, 2))
    return '<div class="cover">' + "".join(partes) + "</div>"


def portada_articulo() -> str:
    titulo = (
        "Evaluación comparativa de un asistente RAG frente a un LLM sin contexto en la "
        "gestión de tickets de soporte TI: un estudio exploratorio con datos sintéticos"
    )
    autores = (
        "Flores Vásquez Walter Jeanpierre¹, Prado Rímac Dastin Joel¹, Chávez Huingo Luis Angel¹, "
        "Salinas Pinedo Carlos Yampier¹, Olortigue Gil Sander Sleyther¹"
    )
    partes = [
        _p("UNIVERSIDAD NACIONAL DEL SANTA", 14, True, AZUL, 4),
        _p("FACULTAD DE INGENIERÍA", 11, True, GRIS, 2),
        _p("ESCUELA PROFESIONAL DE SISTEMAS E INFORMÁTICA", 10.5, False, GRIS, 22),
        _p(titulo, 19, True, AZUL, 14),
        _p(autores, 11, False, None, 8),
        _p("¹ Universidad Nacional del Santa, Facultad de Ingeniería, Escuela Profesional de "
           "Sistemas e Informática, Nuevo Chimbote, Perú.", 10, False, GRIS, 26),
        _p("Curso: Aplicaciones Distribuidas I — T1", 11, False, None, 4),
        _p("Docente: Johan Max Alexander López Heredia", 11, False, None, 4),
        _p("Grupo: 02", 11, False, None, 4),
        _p("Fecha: 25 de diciembre de 2026", 11, False, None, 28),
        _p("Artículo de investigación — Avance U3", 11, True, AZUL, 4),
        _p("Nuevo Chimbote — 2026", 11, True, GRIS, 2),
    ]
    return '<div class="cover">' + "".join(partes) + "</div>"


def pagina_html(titulo: str, cuerpo: str) -> str:
    return (
        '<!DOCTYPE html>\n<html lang="es">\n<head>\n<meta charset="utf-8">\n'
        f"<title>{html_lib.escape(titulo)}</title>\n"
        f"<style>{CSS_COMUN}{CSS_PORTADA}</style>\n</head>\n<body>\n{cuerpo}\n</body>\n</html>\n"
    )


def preparar_markdown(md: str, base_dir: Path) -> tuple[str, dict[int, tuple[str, str, bool]]]:
    lineas = md.splitlines()
    inicio = 0
    for idx, linea in enumerate(lineas):
        if linea.strip() == "---":
            inicio = idx + 1
            break

    figuras: dict[int, tuple[str, str, bool]] = {}
    salida: list[str] = []
    en_codigo = False
    for raw in lineas[inicio:]:
        linea = raw.rstrip()
        if en_codigo:
            salida.append(linea)
            if linea.strip().startswith("```"):
                en_codigo = False
            continue
        if linea.strip().startswith("```"):
            en_codigo = True
            salida.append(linea)
            continue
        if re.match(r"^\*\*Figura\s+\d+\.\*\*", linea.strip()):
            continue
        m = re.match(r"^!\[([^\]]*)\]\(([^)]+)\)\s*$", linea.strip())
        if m:
            alt, rel = m.group(1), m.group(2)
            numero = len(figuras) + 1
            ruta = (base_dir / rel).resolve()
            figuras[numero] = (alt, ruta.as_uri(), ruta.exists())
            salida.append("")
            salida.append(f"@@FIGURA_{numero}@@")
            salida.append("")
            continue
        salida.append(linea)
    return "\n".join(salida), figuras


def construir_cuerpo(md_texto: str, base_dir: Path) -> str:
    texto, figuras = preparar_markdown(md_texto, base_dir)
    cuerpo = mdlib.markdown(
        texto,
        extensions=["tables", "fenced_code", "sane_lists"],
        output_format="html5",
    )

    def _figura(m: re.Match[str]) -> str:
        n = int(m.group(1))
        alt, uri, existe = figuras[n]
        alt_limpio = re.sub(r"^Figura\s+\d+\.\s*", "", alt).strip()
        if not existe:
            return f'<p class="fig-missing">[Imagen no encontrada: {html_lib.escape(alt_limpio)}]</p>'
        return (
            f'<figure class="fig"><img src="{html_lib.escape(uri)}" alt="{html_lib.escape(alt_limpio)}">'
            f"<figcaption>Figura {n}. {html_lib.escape(alt_limpio)}</figcaption></figure>"
        )

    cuerpo = re.sub(r"<p>\s*@@FIGURA_(\d+)@@\s*</p>", _figura, cuerpo)
    # Si quedo un token suelto fuera de <p>, tambien se reemplaza.
    cuerpo = re.sub(r"@@FIGURA_(\d+)@@", _figura, cuerpo)

    def _tabla(m: re.Match[str]) -> str:
        bloque = m.group(0)
        primera = re.search(r"<tr[^>]*>(.*?)</tr>", bloque, re.S)
        cols = len(re.findall(r"<t[hd][ >]", primera.group(1))) if primera else 0
        return bloque.replace("<table>", f'<table class="t cols-{cols}">', 1)

    cuerpo = re.sub(r"<table>.*?</table>", _tabla, cuerpo, flags=re.S)
    return cuerpo


def cabecera_pie(texto_cabecera: str) -> tuple[str, str]:
    cabecera = (
        '<div style="font-family:Calibri,\'Segoe UI\',Arial,sans-serif;font-size:8pt;'
        'font-style:italic;color:#555F6D;width:100%;text-align:right;padding:0 0.15cm;'
        f'box-sizing:border-box;">{html_lib.escape(texto_cabecera)}</div>'
    )
    pie = (
        '<div style="font-family:Calibri,\'Segoe UI\',Arial,sans-serif;font-size:8pt;'
        'color:#555F6D;width:100%;text-align:center;padding:0 0.15cm;box-sizing:border-box;">'
        'Universidad Nacional del Santa • Aplicaciones Distribuidas I • '
        '<span class="pageNumber"></span></div>'
    )
    return cabecera, pie


def ejecutar(cmd: list[str]) -> None:
    resultado = subprocess.run(cmd, capture_output=True, text=True, encoding="utf-8", errors="replace")
    if resultado.stdout.strip():
        print(resultado.stdout.strip())
    if resultado.returncode != 0:
        if resultado.stderr.strip():
            print(resultado.stderr.strip(), file=sys.stderr)
        raise RuntimeError(f"Fallo el comando: {' '.join(cmd)}")


def generar(titulo: str, md_path: Path, cover_html: str, cover_titulo: str,
            salida: Path, cabecera: str) -> None:
    if not NODE_RENDER.exists():
        raise FileNotFoundError(f"No existe {NODE_RENDER}")
    if shutil.which("node") is None:
        raise RuntimeError("No se encontro Node.js en PATH")

    md_texto = md_path.read_text(encoding="utf-8")
    cuerpo = construir_cuerpo(md_texto, md_path.parent)
    cab, pie = cabecera_pie(cabecera)

    with tempfile.TemporaryDirectory(prefix="u3_pdf_") as tmp:
        tmp_dir = Path(tmp)
        cover_file = tmp_dir / "portada.html"
        body_file = tmp_dir / "cuerpo.html"
        cover_pdf = tmp_dir / "portada.pdf"
        body_pdf = tmp_dir / "cuerpo.pdf"
        cover_file.write_text(pagina_html(cover_titulo, cover_html), encoding="utf-8")
        body_file.write_text(pagina_html(titulo, cuerpo), encoding="utf-8")

        ejecutar(["node", str(NODE_RENDER), str(cover_file), str(cover_pdf)])
        ejecutar(["node", str(NODE_RENDER), str(body_file), str(body_pdf), cab, pie])

        writer = PdfWriter()
        for pdf in (cover_pdf, body_pdf):
            for page in PdfReader(str(pdf)).pages:
                writer.add_page(page)
        writer.add_metadata({
            "/Title": titulo,
            "/Author": "Grupo 02 — Universidad Nacional del Santa",
            "/Subject": "Aplicaciones Distribuidas I — Avance U3 — HelpDesk RAG",
            "/Creator": "md_a_pdf_u3.py (Markdown + HTML + Chromium/Playwright)",
        })
        salida.parent.mkdir(parents=True, exist_ok=True)
        with salida.open("wb") as fh:
            writer.write(fh)

    paginas = len(PdfReader(str(salida)).pages)
    print(f"Generado: {salida} ({salida.stat().st_size} bytes, {paginas} paginas)")


def main() -> None:
    modo = sys.argv[1].lower() if len(sys.argv) > 1 else "todos"
    if modo in ("informe", "todos"):
        generar(
            "HelpDesk RAG - Tercer Avance (U3)",
            ROOT / "docs" / "informe_u3.md",
            portada_informe(),
            "HelpDesk RAG — Informe del Tercer Avance (U3)",
            ROOT / "docs" / "Informe_U3_HelpDesk_RAG.pdf",
            "HelpDesk RAG — Informe del Avance U3 | Grupo 02",
        )
    if modo in ("articulo", "todos"):
        generar(
            "Evaluación comparativa de un asistente RAG frente a un LLM sin contexto en la "
            "gestión de tickets de soporte TI: un estudio exploratorio con datos sintéticos",
            ROOT / "06_Investigacion" / "articulo.md",
            portada_articulo(),
            "Artículo de investigación — Avance U3 (Grupo 02)",
            ROOT / "06_Investigacion" / "articulo.pdf",
            "HelpDesk RAG — Artículo de investigación U3 | Grupo 02",
        )


if __name__ == "__main__":
    main()
