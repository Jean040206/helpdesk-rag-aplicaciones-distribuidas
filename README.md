# GRUPO 02 — HelpDesk RAG

Repositorio local del proyecto **HelpDesk RAG: Plataforma web para gestión inteligente de tickets y soporte TI**, correspondiente al curso Aplicaciones Distribuidas I (Tercer Avance / Trabajo Final, Semana 16).

**Sitio público U3:** <https://u3-helpdeskrag.infinityfree.me/login>  
**Entrega final:** `PRODUCTO/Entregas/U3/` y copia limpia `PRODUCTO/Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip`.

## Estructura

```text
GRUPO_02/
├── Avance_U1/   Prototipo funcional de la Semana 06 (PHP + PDO + MySQL)
├── Avance_U2/   Evolución Laravel 13 para la Semana 11 (congelado)
└── Avance_U3/   Producto final U3 (Laravel 13, documentación, artículo y sustentación)
```

## Avance U3 — estado final

- Rama local `u3`, sin remoto ni CI (decisión E1). `HelpDesRAG/` (copia histórica) y `HelpDesRAG.zip` no se versionan ni se modificaron.
- Las carpetas históricas (`Avance_U1`, `Avance_U2`, `Subir despues`, `Auditoria`, `AUDITORIA_K6`) permanecen fuera del alcance de U3; k6 no se ejecutó.
- **Funcionalidad:** 12/12 RF cumplidos (RF02 con TXT excluido por seguridad; RF08 con gestión para Supervisor/Administrador y consulta para Técnico); 10/12 RNF cumplidos y 2 parciales declarados (RNF09 sin prueba de carga formal, RNF11 Git local sin remoto/CI).
  - U3 incorporó dashboard con tickets por servicio (RF07), administración de usuarios/roles y catálogo de servicios (RF09), auditoría filtrable (RF10), aplicación validada de sugerencias RAG (human-in-the-loop) e importación de manuales PDF/MD con almacenamiento privado del original.
- **Pruebas:** **219 pruebas / 1769 aserciones**, 0 fallos (189,24 s, 25/12/2026); `vendor\bin\pint --test` → `passed`.
- **E2E Playwright Core:** `resultado: ok`, 17 pasos, **90 613 ms**, 0 errores JavaScript, CSRF real 419 y `/admin` como Solicitante 403 (re-ejecutado el 25/12/2026 tras corregir la CSP).
- **CSP:** el filtro de categorías de las vistas de importación se movió a `public/assets/js/kb-importar.js`; no quedan scripts inline en esas vistas.
- **Sitio público:** login y dashboard de Administrador verificados el 25/12/2026 con navegador real y 0 errores JavaScript (evidencia en `Avance_U3/docs/evidencias/despliegue_publico/`). Las cuentas de evaluación por rol (Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro) están en `PRODUCTO/IMPORTANTE.txt`, documento privado fuera del repositorio y de la entrega; sus contraseñas no se publican. No se probaron flujos de escritura ni el resto de roles en producción.
- **IA y experimento:** tres métodos (`Asistente_RAG`, `LLM_Sin_Contexto`, `Recuperacion_KB`), dataset sintético versionado (18 artículos / 30 casos, CC0-1.0), métricas, validación 6/6, intervalos de confianza, cuadernillos ciegos de evaluación humana y paquete de reproducibilidad. Corrida principal: 27 filas, 24 exitosas / 3 errores (n = 9; exploratoria, sin notas humanas reales). Corrida de incidencia: 16/30 exitosas.
- **Base de datos:** 14 tablas de negocio + `migrations` (8 migraciones); `script_sql.sql` y `dump.sql` validados en bases temporales.
- **Seguridad:** matriz IDOR/roles/CSRF (`SeguridadMatrizTest`, 9 pruebas), `SecurityHardeningTest` (13), CSP estricta sin scripts inline, sesiones cifradas y cabeceras de seguridad.
- **API REST:** no aplica; la aplicación es un monolito MVC con rutas web y no expone endpoints REST.
- **Turnitin:** exceptuado por indicación del docente; no se adjunta comprobante y el punto de rúbrica (1/20) se otorga a favor.
- **Dependencias:** `composer audit --locked` (21/12/2026) reporta 73 avisos en 12 paquetes (10 alta, 51 media, 12 baja); no se actualizaron en U3.

## Documentación principal (Avance U3)

- [README técnico del Avance U3](Avance_U3/README.md)
- [Informe U3 (Markdown)](Avance_U3/docs/informe_u3.md) · [DOCX](Avance_U3/docs/Informe_U3_HelpDesk_RAG.docx) · [PDF](Avance_U3/docs/Informe_U3_HelpDesk_RAG.pdf)
- [Artículo de investigación](Avance_U3/06_Investigacion/articulo.md) · [PDF](Avance_U3/06_Investigacion/articulo.pdf)
- [Arquitectura](Avance_U3/docs/arquitectura.md) · [ERD y diccionario](Avance_U3/docs/erd.md) · [Base de datos](Avance_U3/docs/base_de_datos.md)
- [Seguridad](Avance_U3/docs/seguridad.md) · [Pruebas](Avance_U3/docs/pruebas.md) · [Trazabilidad](Avance_U3/docs/trazabilidad.md) · [Asistente RAG](Avance_U3/docs/asistente_rag.md)
- [Manual técnico](Avance_U3/docs/manual_tecnico.md) · [Manual de usuario](Avance_U3/docs/manual_usuario.md) · [Despliegue](Avance_U3/docs/despliegue.md)
- [Guion de demo](Avance_U3/docs/sustentacion/guion_demo.md) · [Checklist](Avance_U3/docs/sustentacion/checklist.md) · [Ensayo de demo](Avance_U3/docs/sustentacion/ensayo_demo.md) · [Presentación final](Avance_U3/docs/sustentacion/Presentacion_Final.pptx)
- [Verificación final](Avance_U3/docs/evidencias/verificacion_final.md) · [Capturas actuales U3](Avance_U3/docs/capturas_u3/) · [Evidencias E2E](Avance_U3/docs/evidencias/e2e/) · [Evidencia del sitio público](Avance_U3/docs/evidencias/despliegue_publico/)
- [Inventario](Avance_U3/docs/00_inventario.md) · [Política de entregables](Avance_U3/docs/00_politica_entregables.md) · [Riesgos de secretos](Avance_U3/docs/00_riesgos_secretos.md)
- [Material histórico del Avance U2](Avance_U3/docs/historico_U2/) (informe U2, capturas antiguas, documentos de módulo y `Documentacion.zip`, conservados como referencia)

## Instalación local rápida

```bash
cd Avance_U3
composer install
copy .env.example .env    # En Linux/macOS: cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Abrir `http://127.0.0.1:8000`. Los usuarios sintéticos de demostración local (`@demo.test`, contraseña de demostración `123456`) están en el [README del Avance U3](Avance_U3/README.md). Para el sitio público, usar las cuentas por rol de `PRODUCTO/IMPORTANTE.txt` (privado). No versionar `.env` ni claves.

## Protección de archivos históricos

- `GRUPO_02/HelpDesRAG.zip` conserva su SHA-256 original `999D687E40C7694181073A4DF5962068A6C8D2D75CDF68DF56460041205FB04C` y no fue sobrescrito.
- `GRUPO_02/HelpDesRAG/htdocs/` no fue editado, movido ni copiado a la entrega.
- Los cambios preexistentes en el árbol de trabajo de `Avance_U2` no son de U3 y no se versionaron; el detalle histórico de U2 queda disponible en `Avance_U3/docs/historico_U2/`.
- `AUDITORIA_K6` permanece intacto.
