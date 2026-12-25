"""Genera las figuras del artículo científico U3 a partir de métricas validadas.

Uso (desde Avance_U3):
    python 06_Investigacion/figuras/generar_figuras.py
"""

from __future__ import annotations

import json
import math
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[2]
RUN_B = ROOT / "storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21"
RUN_A = ROOT / "storage/app/private/experimentos/rag/u3-formal-reducido-2026-12-21"
OUT = Path(__file__).resolve().parent

AZUL = "#1F3A5F"
AZUL_CLARO = "#DCE6F2"
TEAL = "#2E86AB"
NARANJA = "#D9772F"
VERDE = "#2E8B57"
ROJO = "#C0392B"
GRIS = "#555F6D"
GRIS_CLARO = "#F2F4F7"
BLANCO = "#FFFFFF"


def fuente(tam: int, negrita: bool = False):
    nombre = "arialbd.ttf" if negrita else "arial.ttf"
    for base in (Path("C:/Windows/Fonts"), Path("/usr/share/fonts/truetype/dejavu")):
        ruta = base / nombre
        if ruta.exists():
            return ImageFont.truetype(str(ruta), tam)
        ruta2 = base / ("DejaVuSans-Bold.ttf" if negrita else "DejaVuSans.ttf")
        if ruta2.exists():
            return ImageFont.truetype(str(ruta2), tam)
    return ImageFont.load_default()


def caja(draw: ImageDraw.ImageDraw, xy, texto: str, fnt, relleno: str, borde: str = AZUL, radio: int = 14):
    draw.rounded_rectangle(xy, radius=radio, fill=relleno, outline=borde, width=3)
    x0, y0, x1, y1 = xy
    lineas = texto.split("\n")
    alto_linea = fnt.size + 6
    total = alto_linea * len(lineas)
    y = (y0 + y1) / 2 - total / 2
    for linea in lineas:
        ancho = draw.textlength(linea, font=fnt)
        draw.text(((x0 + x1) / 2 - ancho / 2, y), linea, font=fnt, fill=AZUL)
        y += alto_linea


def flecha(draw: ImageDraw.ImageDraw, inicio, fin, color: str = AZUL, ancho: int = 4):
    draw.line([inicio, fin], fill=color, width=ancho)
    ang = math.atan2(fin[1] - inicio[1], fin[0] - inicio[0])
    largo = 14
    for delta in (math.pi - 0.45, math.pi + 0.45):
        draw.line(
            [fin, (fin[0] + largo * math.cos(ang + delta), fin[1] + largo * math.sin(ang + delta))],
            fill=color,
            width=ancho,
        )


def cargar_metricas() -> tuple[dict, dict]:
    with open(RUN_A / "metricas.json", encoding="utf-8") as fh:
        a = json.load(fh)
    with open(RUN_B / "metricas.json", encoding="utf-8") as fh:
        b = json.load(fh)
    return a, b


def figura_1_diseno():
    img = Image.new("RGB", (1800, 1020), BLANCO)
    d = ImageDraw.Draw(img)
    f_tit = fuente(34, True)
    f_sub = fuente(22)
    f_box = fuente(22, True)
    f_mini = fuente(18)

    d.text((40, 26), "Figura 1. Diseño del experimento comparativo y flujo de datos", font=f_tit, fill=AZUL)
    d.text(
        (40, 76),
        "Dataset sintético versionado · BD aislada helpdesk_rag_eval_db · prompt ciego · temperatura 0,2 · 1 repetición",
        font=f_sub,
        fill=GRIS,
    )

    caja(d, (60, 150, 460, 300), "Dataset sintético v1\n30 casos EVAL-001..030\n18 artículos KB-EVAL-001..018", f_box, AZUL_CLARO)
    caja(d, (560, 150, 1000, 300), "Subconjunto por cuota\nCorrida A: 10 casos (incluye EVAL-028)\nCorrida B (principal): 9 casos", f_box, AZUL_CLARO)
    caja(d, (1100, 150, 1740, 300), "Ejecutor: php artisan rag:experiment\nJSON + CSV por ejecución · hasta 5 fuentes\npersistencia en asistente_rag_evaluaciones", f_box, AZUL_CLARO)

    flecha(d, (460, 225), (560, 225))
    flecha(d, (1000, 225), (1100, 225))

    y0 = 400
    metodos = [
        ("Asistente_RAG\nFULLTEXT + Gemini\n(recuperación + generación)", AZUL),
        ("LLM_Sin_Contexto\nGemini sin base de conocimiento\n(línea base)", NARANJA),
        ("Recuperacion_KB\nFULLTEXT sin LLM\n(artículo principal)", VERDE),
    ]
    for i, (texto, color) in enumerate(metodos):
        x0 = 120 + i * 560
        caja(d, (x0, y0, x0 + 460, y0 + 170), texto, f_box, BLANCO, borde=color)
        flecha(d, (x0 + 230, 300), (x0 + 230, y0), color=color)

    caja(d, (60, 650, 560, 810), "rag:metrics\nAccuracy · macro F1 · P@5 · R@5\nMRR · latencias · tokens · errores", f_box, GRIS_CLARO)
    caja(d, (640, 650, 1140, 810), "rag:validar --estricto\nIntegridad de filas · CSV ·\nrecálculo de métricas y manifiesto", f_box, GRIS_CLARO)
    caja(d, (1220, 650, 1740, 810), "Análisis complementario\nIC95 Wilson / bootstrap · figuras\ncuadernillo ciego de evaluación humana", f_box, GRIS_CLARO)

    for x in (310, 890, 1480):
        flecha(d, (x, 570), (x, 650), color=GRIS)

    d.text(
        (60, 858),
        "Nota: la cuota gratuita (20 solicitudes/día por modelo) obligó a reducir el diseño de 30 a 9–10 casos. "
        "Los errores HTTP 503/429 y timeouts se registran como estado=error y cuentan en el denominador.",
        font=f_mini,
        fill=GRIS,
    )
    d.text(
        (60, 892),
        "El E2E y la suite PHPUnit usan stub/Http::fake y no consumen cuota real; la evidencia real es la de las corridas A y B.",
        font=f_mini,
        fill=GRIS,
    )
    img.save(OUT / "fig1_diseno_experimental.png")


def panel_barras(d, x0, y0, ancho, alto, titulo, categorias, series, colores, maximo=100.0, sufijo=" %"):
    f_tit = fuente(22, True)
    f_cat = fuente(17)
    f_val = fuente(15, True)
    f_leg = fuente(16)

    d.text((x0, y0), titulo, font=f_tit, fill=AZUL)
    top = y0 + 74
    base = y0 + alto - 34
    izq = x0 + 60
    der = x0 + ancho - 30

    # leyenda
    lx = izq
    for nombre, color in zip(series, colores):
        d.rectangle((lx, y0 + 36, lx + 16, y0 + 52), fill=color)
        d.text((lx + 22, y0 + 34), nombre, font=f_leg, fill=GRIS)
        lx += 22 + int(d.textlength(nombre, font=f_leg)) + 20

    for i in range(0, 6):
        v = maximo * i / 5
        y = base - (base - top) * i / 5
        d.line([(izq, y), (der, y)], fill="#D9DEE5", width=1)
        etiqueta = f"{v:.0f}{sufijo.strip()}" if sufijo else f"{v:.0f}"
        d.text((izq - 10 - d.textlength(etiqueta, font=f_val), y - 9), etiqueta, font=f_val, fill=GRIS)

    n_cat = len(categorias)
    ancho_grupo = (der - izq) / n_cat
    n_ser = len(series)
    ancho_barra = min(44, (ancho_grupo - 26) / n_ser)

    for j, cat in enumerate(categorias):
        gx = izq + j * ancho_grupo
        for k, color in enumerate(colores):
            valor = valor_de(cat, k)
            bx0 = gx + (ancho_grupo - ancho_barra * n_ser) / 2 + k * ancho_barra
            bx1 = bx0 + ancho_barra - 4
            by = base - (base - top) * (valor / maximo)
            d.rectangle((bx0, by, bx1, base), fill=color)
            etiqueta = f"{valor:.1f}".replace(".", ",")
            d.text((bx0 + (bx1 - bx0) / 2 - d.textlength(etiqueta, font=f_val) / 2, by - 20), etiqueta, font=f_val, fill=AZUL)
        # etiqueta de categoría en dos líneas
        partes = cat.split("\n")
        yy = base + 8
        for p in partes:
            d.text((gx + ancho_grupo / 2 - d.textlength(p, font=f_cat) / 2, yy), p, font=f_cat, fill=AZUL)
            yy += 20


def figura_2_clasificacion(b):
    img = Image.new("RGB", (1700, 820), BLANCO)
    d = ImageDraw.Draw(img)
    f_tit = fuente(32, True)
    f_sub = fuente(20)
    d.text((40, 24), "Figura 2. Desempeño de clasificación y recuperación — corrida principal (n = 9 por método)", font=f_tit, fill=AZUL)
    d.text(
        (40, 70),
        "Corrida u3-formal-reducido-flashlite-2026-12-21 · gemini-3.5-flash-lite · errores incluidos en el denominador · validación 6/6 OK",
        font=f_sub,
        fill=GRIS,
    )

    metodos = ["Asistente_RAG", "LLM_Sin_Contexto", "Recuperacion_KB"]
    colores = [AZUL, NARANJA, VERDE]
    res = b["resumen"]["por_metodo"]

    global valor_de
    categorias = ["Éxito de\nejecución", "Accuracy\nservicio", "Accuracy\ncategoría", "Accuracy\nprioridad"]
    claves = ["tasa_exito", "accuracy_servicio", "accuracy_categoria", "accuracy_prioridad"]

    def valor_de(cat, k):
        clave = claves[categorias.index(cat)]
        if clave == "tasa_exito":
            valor = res[metodos[k]]["tasa_exito"]
        else:
            valor = res[metodos[k]]["clasificacion"][clave]
        return round(float(valor) * 100, 1)

    panel_barras(d, 40, 112, 980, 660, "Tasas observadas (0–100 %)", categorias, metodos, colores, maximo=100.0)

    # Panel derecho: recuperación y errores
    x0 = 1060
    f_tit = fuente(22, True)
    f_txt = fuente(18)
    f_b = fuente(19, True)
    d.text((x0, 112), "Recuperación (métodos con KB) y errores", font=f_tit, fill=AZUL)
    rec = res["Asistente_RAG"]["recuperacion"]
    y = 164
    lineas = [
        ("Precision@5", f"{rec['precision_at_5']:.3f}".replace(".", ",")),
        ("Recall@5", f"{rec['recall_at_5']:.3f}".replace(".", ",")),
        ("MRR", f"{rec['mrr']:.3f}".replace(".", ",")),
        ("Hit@1", f"{rec['hit_at_1'] * 100:.1f} %".replace(".", ",")),
        ("Hit@5", f"{rec['hit_at_5'] * 100:.1f} %".replace(".", ",")),
        ("k", str(rec["k"])),
    ]
    d.text((x0, y), "Asistente_RAG y Recuperacion_KB (idénticos en recuperación):", font=f_b, fill=AZUL)
    y += 32
    for nombre, valor in lineas:
        d.text((x0 + 16, y), nombre, font=f_txt, fill=GRIS)
        d.text((x0 + 330, y), valor, font=f_b, fill=AZUL)
        y += 28
    y += 12
    d.text((x0, y), "Errores por método (corrida principal):", font=f_b, fill=AZUL)
    y += 32
    for m in metodos:
        err = res[m]["errores"]
        d.text((x0 + 16, y), f"{m}: {err} de 9".replace(".", ","), font=f_txt, fill=GRIS)
        y += 28
    y += 12
    d.text((x0, y), "Tokens (entrada / salida):", font=f_b, fill=AZUL)
    y += 32
    for m in metodos:
        t = res[m]["tokens"]
        d.text((x0 + 16, y), f"{m}: {t['entrada_total']} / {t['salida_total']}", font=f_txt, fill=GRIS)
        y += 28

    img.save(OUT / "fig2_metricas_clasificacion.png")


def figura_3_latencias(b):
    img = Image.new("RGB", (1700, 760), BLANCO)
    d = ImageDraw.Draw(img)
    f_tit = fuente(32, True)
    f_sub = fuente(20)
    f_m = fuente(20, True)
    f_v = fuente(17)
    d.text((40, 24), "Figura 3. Latencia por método — corrida principal (n = 9 por método)", font=f_tit, fill=AZUL)
    d.text(
        (40, 70),
        "Escala logarítmica en milisegundos. Se muestran mínimo, mediana, media, P95 y máximo observados; los timeouts cuentan como latencia de la fila.",
        font=f_sub,
        fill=GRIS,
    )

    metodos = [("Asistente_RAG", AZUL), ("LLM_Sin_Contexto", NARANJA), ("Recuperacion_KB", VERDE)]
    res = b["resumen"]["por_metodo"]
    izq, der = 270, 1600
    top, base = 170, 620
    vmin, vmax = 10.0, 200000.0
    x_de = lambda v: izq + (der - izq) * (math.log10(max(v, vmin)) - math.log10(vmin)) / (math.log10(vmax) - math.log10(vmin))

    for potencia in range(1, 6):
        v = 10 ** potencia
        x = x_de(v)
        d.line([(x, top), (x, base)], fill="#D9DEE5", width=1)
        etiqueta = f"{v:,}".replace(",", ".") + " ms"
        d.text((x - d.textlength(etiqueta, font=f_v) / 2, base + 12), etiqueta, font=f_v, fill=GRIS)

    for i, (m, color) in enumerate(metodos):
        lat = res[m]["latencia_ms"]
        y = top + 70 + i * 145
        d.text((40, y - 14), m, font=f_m, fill=color)
        # línea min-max
        d.line([(x_de(lat["min"]), y), (x_de(lat["max"]), y)], fill=color, width=8)
        for clave, radio, relleno in (("min", 6, BLANCO), ("max", 6, BLANCO), ("media", 9, color), ("mediana", 9, AZUL), ("p95", 8, NARANJA)):
            x = x_de(lat[clave])
            d.ellipse((x - radio, y - radio, x + radio, y + radio), fill=relleno, outline=color, width=2)
        d.text((x_de(lat["mediana"]) - 10, y - 48), f"mediana {lat['mediana']:,.0f} ms".replace(",", "."), font=f_v, fill=AZUL)
        d.text((min(x_de(lat["p95"]) + 10, der - 150), y + 18), f"P95 {lat['p95']:,.0f} ms".replace(",", "."), font=f_v, fill=NARANJA)

    # leyenda
    lx = 270
    for nombre, color in (("mín/máx", GRIS), ("mediana", AZUL), ("media", AZUL), ("P95", NARANJA)):
        d.ellipse((lx, 690, lx + 16, 706), fill=color if nombre != "mín/máx" else BLANCO, outline=GRIS if nombre == "mín/máx" else color, width=2)
        d.text((lx + 22, 688), nombre, font=f_v, fill=GRIS)
        lx += 130

    img.save(OUT / "fig3_latencias.png")


def figura_4_errores():
    img = Image.new("RGB", (1700, 700), BLANCO)
    d = ImageDraw.Draw(img)
    f_tit = fuente(32, True)
    f_sub = fuente(20)
    f_m = fuente(21, True)
    f_v = fuente(18, True)
    f_t = fuente(17)
    d.text((40, 24), "Figura 4. Errores registrados por tipo en las dos corridas reales", font=f_tit, fill=AZUL)
    d.text(
        (40, 70),
        "Cada barra apilada representa las filas con estado=error. Los errores no se descartan: cuentan como acierto 0 en accuracy y alimentan la tasa de error.",
        font=f_sub,
        fill=GRIS,
    )

    datos = [
        ("Corrida A · gemini-helium\n30 filas · 10 casos · timeout 45 s", [("HTTP 503", 7, "#C0392B"), ("Timeout cURL 28", 6, NARANJA), ("HTTP 429 cuota", 1, "#8E44AD")], 14),
        ("Corrida B · gemini-3.5-flash-lite\n27 filas · 9 casos · timeout 120 s", [("HTTP 503", 2, "#C0392B"), ("Timeout cURL 28", 1, NARANJA), ("HTTP 429 cuota", 0, "#8E44AD")], 3),
    ]
    izq, der = 480, 1560
    maxv = 15

    # Rejilla y eje (antes de las barras para no tapar etiquetas)
    for v in range(0, maxv + 1, 3):
        x = izq + (der - izq) * v / maxv
        d.line([(x, 180), (x, 600)], fill="#E3E7ED", width=1)
        d.text((x - 8, 610), str(v), font=f_t, fill=GRIS)

    for i, (titulo, partes, total) in enumerate(datos):
        y = 210 + i * 230
        for j, linea in enumerate(titulo.split("\n")):
            d.text((40, y + j * 26), linea, font=f_m if j == 0 else f_t, fill=AZUL if j == 0 else GRIS)
        x = izq
        for nombre, valor, color in partes:
            if valor == 0:
                continue
            ancho = (der - izq) * valor / maxv
            etiqueta = f"{nombre}: {valor}"
            ancho_texto = d.textlength(etiqueta, font=f_v)
            d.rectangle((x, y, x + ancho, y + 64), fill=color)
            if ancho >= ancho_texto + 20:
                d.text((x + 10, y + 21), etiqueta, font=f_v, fill=BLANCO)
            else:
                d.text((x + 2, y - 28), etiqueta, font=f_v, fill=color)
            x += ancho
        d.text((der + 14, y + 18), f"Total: {total}", font=f_v, fill=AZUL)

    img.save(OUT / "fig4_errores.png")


def main() -> None:
    a, b = cargar_metricas()
    figura_1_diseno()
    figura_2_clasificacion(b)
    figura_3_latencias(b)
    figura_4_errores()
    print("Figuras generadas en", OUT)
    for p in sorted(OUT.glob("fig*.png")):
        print(" -", p.name, p.stat().st_size, "bytes")


if __name__ == "__main__":
    main()
