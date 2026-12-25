# Ensayo de demostración — HelpDesk RAG (Avance U3)

**Fecha del ensayo:** 25/12/2026  
**Modalidad:** ensayo de escritorio sobre el guion (`guion_demo.md`), la presentación (`Presentacion_Final.pptx`), las capturas del 25/12/2026 y las evidencias guardadas.  
**Duración objetivo:** 8–10 minutos (versión completa); 5 minutos (versión corta sin pasos 6 y 8).  
**Sitio público de evaluación:** `https://u3-helpdeskrag.infinityfree.me/login` (cuentas en `PRODUCTO/IMPORTANTE.txt`, documento privado; aquí no se reproducen contraseñas).

> **Declaración de honestidad:** este ensayo verifica recursos, enlaces, cifras y tiempos del guion; **no** ejecuta una nueva corrida del flujo completo con Gemini real ni prueba escrituras en producción. La evidencia funcional proviene del E2E automatizado con stub local (25/12/2026, 90 613 ms, 0 errores JavaScript) y del sitio público verificado en login y dashboard de Administrador (25/12/2026, 2 capturas). No se simularon llamadas a la API real ni notas humanas.

## 1. Verificación de recursos del guion

| Recurso referenciado en `guion_demo.md` | Ruta / URL | Estado verificado (25/12/2026) |
|---|---|---|
| Presentación de apoyo | `docs/sustentacion/Presentacion_Final.pptx` y `.pdf` | Existen; 12 diapositivas exportadas a PDF con PowerPoint COM |
| Guion y checklist | `docs/sustentacion/guion_demo.md`, `checklist.md` | Existen y están alineados con el cierre del 25/12/2026 |
| E2E (capturas + JSON) | `docs/evidencias/e2e/` | 10 PNG + `resultados_e2e.json`; `resultado: ok`, 17 pasos, 90 613 ms, 0 errores JS, 419 y 403 |
| Capturas U3 actuales | `docs/capturas_u3/` | 13 PNG del 25/12/2026 (incluye `erd.png`) |
| Capturas del sitio público | `docs/evidencias/despliegue_publico/` | 2 PNG: login público y dashboard de Administrador |
| Artículo y resultados | `06_Investigacion/articulo.pdf`, `06_Investigacion/resultados/README.md` | Existen; cifras contrastadas con `corrida_principal_flashlite/metricas.json` |
| Manuales de ejemplo para importar | `docs/manuales/arch-install-03-internet.md`, `docs/manuales/puntovivo-printer-setup.md` | Existen y están referenciados en el guion |
| Informe U3 | `docs/Informe_U3_HelpDesk_RAG.pdf` y `.docx` | Existen; regenerados tras la edición final de `informe_u3.md` |
| Seeder de demo local | `database/seeders/` | Contiene las 6 cuentas `*@demo.test` del guion (Solicitante, Solicitante 2, Supervisor, Técnico 1, Técnico 2, Administrador) |
| Sitio público | `https://u3-helpdeskrag.infinityfree.me/login` | Verificado en login y dashboard de Administrador; escrituras y demás roles no probados en producción |

## 2. Recorrido cronometrado estimado (versión completa)

| Bloque | Diapositiva de apoyo | Tiempo estimado | Punto de control |
|---|---|---:|---|
| Apertura, problema y propuesta | 1–2 | 1:00 min | Enunciar «la IA propone, la persona decide y el sistema audita» |
| Arquitectura MVC y seguridad por rol | 3–4 | 1:00 min | Aclarar que no aplica API REST (monolito MVC) |
| Flujo del ticket con IA human-in-the-loop | 5 | 1:00 min | Explicar qué ocurre si Gemini falla (estado `error`, no se inventa solución) |
| Base de conocimiento e importación | 6 | 0:45 min | Mencionar CSP corregida y límite sin OCR |
| Demo en vivo (pasos 1–5 del guion) | 7 y producto local | 4:00–5:00 min | Si Gemini falla, aplicar contingencia y usar capturas E2E |
| Pasos opcionales 6–8 (admin, seguridad, resultados) | 8–9 | 1:00–1:30 min | Cifras exactas de la corrida principal |
| Límites y cierre (Turnitin exceptuado, entrega) | 10–12 | 1:00 min | No afirmar superioridad estadística del RAG |

**Total estimado:** 9–10 minutos en versión completa; ~5 minutos omitiendo los pasos 6 y 8 del guion.

## 3. Cifras contrastadas contra las fuentes

| Afirmación del guion | Fuente | Valor verificado |
|---|---|---|
| Suite de pruebas | `php artisan test` (25/12/2026) | 219 passed / 1769 assertions, 0 fallos, 189,24 s |
| Estilo de código | `vendor\bin\pint --test` | `passed` |
| E2E Playwright | `docs/evidencias/e2e/resultados_e2e.json` | `resultado: ok`, 17 pasos, 90 613 ms, 1 llamada al stub, 0 errores JS, CSRF 419, `/admin` como Solicitante 403 |
| Validación del experimento | `rag:validar --estricto --guardar` | 6/6 OK |
| Diseño experimental | `metricas.json` | 9 casos × 3 métodos × 1 repetición = 27 filas |
| Filas exitosas | `metricas.json` | 24/27: `Asistente_RAG` 9/9, `LLM_Sin_Contexto` 6/9 (3 errores: 2× HTTP 503 y 1 timeout), `Recuperacion_KB` 9/9 |
| Clasificación de categoría | `metricas.json` | `Asistente_RAG` 100,0 % (macro F1 100,0 %); `LLM_Sin_Contexto` 66,7 % (macro F1 72,2 %); `Recuperacion_KB` 100,0 % |
| Prioridad | `metricas.json` | 22,2 % en `Asistente_RAG`; 0 % en los demás métodos |
| Recuperación | `metricas.json` | P@5 = 0,267; R@5 = 1,000; MRR = 1,000 en `Asistente_RAG` y `Recuperacion_KB` |
| Latencia mediana | `metricas.json` | 7 278 ms (`Asistente_RAG`); 8 278 ms (`LLM_Sin_Contexto`); 52 ms (`Recuperacion_KB`) |
| Confianza media | `metricas.json` | 98,33 (`Asistente_RAG`); 92,5 (`LLM_Sin_Contexto`) |
| Tokens totales | `metricas.json` | Entrada 12 723 / salida 1 989 (`Asistente_RAG`) |

## 4. Contingencias preparadas (no ejecutadas en el ensayo)

1. **Gemini responde 503, 429 o timeout:** mostrar la evaluación en estado `error`, explicar la regla de respaldo (solo 404/400 por modelo inexistente y 503; nunca 429, autenticación ni timeout), no reintentar en bucle y apoyarse en `docs/evidencias/e2e/04_rag_generado.png`, `docs/capturas_u3/rag_detalle_error.png` y los resultados guardados en `06_Investigacion/resultados/`.
2. **Falla la red o el proyector:** usar `docs/capturas_u3/` (13 PNG), `docs/evidencias/e2e/` (10 PNG) y `docs/evidencias/despliegue_publico/` (2 PNG).
3. **El sitio público no responde:** mostrar las 2 capturas de `docs/evidencias/despliegue_publico/` y aclarar que solo se verificaron login y dashboard de Administrador; la demo funcional se hace en local.
4. **Falla MariaDB local:** iniciar el servicio de XAMPP con el comando del guion y, si no se recupera, continuar con capturas y resultados guardados sin afirmar ejecuciones nuevas.

## 5. Riesgos y reglas que se recordaron durante el ensayo

- No abrir `.env`, no mostrar la API key, tokens de sesión ni `storage/app/private`.
- No mostrar ni dictar las contraseñas de `PRODUCTO/IMPORTANTE.txt`; las cuentas del sitio público son privadas y quedan fuera de la entrega.
- No ejecutar `migrate:fresh` sobre `helpdesk_rag_eval_db`.
- No presentar la corrida `gemini-helium` (16/30 exitosas) como resultados de calidad; es evidencia de incidencia del proveedor.
- No mencionar k6 como parte de U3 ni abrir `AUDITORIA_K6`.
- No afirmar superioridad estadística del RAG (n = 9, un modelo efectivo, intervalos amplios).
- Si se pregunta por Turnitin: el docente lo exceptuó; el punto de rúbrica se otorga a favor y no hay comprobante. Si se pregunta por API REST: no aplica, es monolito MVC web.

## 6. Resultado del ensayo

- **Recursos:** todos los archivos y enlaces internos del guion existen y son coherentes con el cierre del 25/12/2026.
- **Tiempos:** el recorrido completo cabe en 8–10 minutos; la versión corta en ~5 minutos.
- **Ajustes derivados:** ninguno pendiente. La presentación de 12 diapositivas se revisó visualmente (export PDF y capturas) y se corrigió la legibilidad de las viñetas en tarjetas oscuras y el indicador de pruebas de la diapositiva de cierre.
- **Pendiente fuera del ensayo:** la demostración local en vivo con Gemini real y la prueba de escritura en el sitio público no se ejecutaron en esta sesión; el guion ya incluye el plan de contingencia para ambos casos.
