# Inventario base U3 — HelpDesk RAG

**Fecha:** 2026-12-20  
**Fase:** F0 (organización, protección y preparación)  
**Alcance:** inventario del entorno, respaldo verificado y línea base de código/pruebas antes de iniciar F1. No se modificó la copia desplegada ni el avance histórico.

## 1. Ubicaciones y estado

| Ruta | Rol | Estado en F0 |
|---|---|---|
| `GRUPO_02/Avance_U1/` | Prototipo histórico Semana 06 | Intacto, solo lectura |
| `GRUPO_02/Avance_U2/` | Código y evidencia U2 | Congelado; no se modificó |
| `GRUPO_02/Avance_U3/` | Árbol de trabajo U3 | Creado por copia de `Avance_U2`, con `docs/` y `tests/` restaurados desde `Subir despues/` |
| `GRUPO_02/Subir despues/` | Documentos y pruebas U2 movidos fuera de `Avance_U2` | Solo lectura, no se movió |
| `GRUPO_02/HelpDesRAG/htdocs/` | Copia desplegada (producción) | Intocable; no se editó `.env`, código ni logs |
| `GRUPO_02/HelpDesRAG.zip/` | Respaldo original del despliegue (30/11/2026) | Intacto; no sobrescribir |
| `GRUPO_02/Auditoria/` | Evidencias ZAP | Histórico, intacto |
| `GRUPO_02/AUDITORIA_K6/` | Evidencias históricas k6 de U2 | Histórico, intacto y fuera de alcance U3 |
| `Respaldos/2026-12-20_pre_U3/` | Respaldo integral previo a U3 | Creado y verificado por SHA256 |
| `GRUPO_02/Avance_U3/docs/00_*.md` | Documentos de organización F0 | Nuevos (este documento, política y riesgos) |

## 2. Respaldo previo a cambios

- **Ubicación:** `Respaldos/2026-12-20_pre_U3/`
- **Contenido:** copia completa de `GRUPO_02/` (incluye `.git`, `Avance_U1`, `Avance_U2`, `Subir despues`, `Auditoria`, `AUDITORIA_K6`, `HelpDesRAG` y `HelpDesRAG.zip`), documentos raíz y carpeta histórica `HelpDesk RAG - Aplicaciones Distribuidas`.
- **Verificación:** 14 556 archivos comparados por SHA256 contra el origen: 0 diferencias, 0 faltantes, 0 sobrantes. Manifiesto: `Respaldos/2026-12-20_pre_U3/MANIFEST_SHA256.txt`.
- **Copia del respaldo:** `GRUPO_02` completo, 124,0 MB en 14 586 archivos (incluye documentos raíz y carpeta histórica).

## 3. Entorno verificado

| Componente | Versión / estado |
|---|---|
| PHP | 8.5.12 (CLI, ZTS VC22 x64) |
| Laravel | 13.40.0 |
| Composer | 2.11.1 |
| PHPUnit | 12.5.43 |
| Base de datos | MariaDB 10.11.16 (XAMPP), activa en 127.0.0.1:3306 |
| Node / npm | 22.23.4 / 10.9.9 |
| Git | Repositorio local en `GRUPO_02`, rama `u3`, sin remoto (decisión E1) |

**Bases de datos locales:** `helpdesk_rag_db` y `helpdesk_rag_db_test`, con 15 tablas cada una (14 de negocio + `migrations`).

## 4. Línea base de pruebas

- En `Avance_U3` se ejecutó `composer install` para instalar dependencias de desarrollo (no existían en el `vendor` copiado: faltaban PHPUnit y Collision).
- Comando: `php artisan test --compact`
- **Resultado: 143 pruebas aprobadas, 828 aserciones, 46,18 s.**
- Los tests usan `Http::fake()` para Gemini; no realizan llamadas reales a la API.
- El log generado por la ejecución (`Avance_U3/storage/logs/laravel.log`) queda ignorado por Git y excluido de entregables.

## 5. Hashes de referencia

| Archivo | SHA256 | Tamaño |
|---|---|---:|
| `GRUPO_02/HelpDesRAG.zip` | `999D687E40C7694181073A4DF5962068A6C8D2D75CDF68DF56460041205FB04C` | 8 710 512 B |
| `GRUPO_02/Subir despues/docs/trazabilidad.md` | `452B7D195FF838100E3C72844FE1AE6F324B6532459EF7567E46B4D9CA15A692` | 18 146 B |
| `GRUPO_02/Avance_U3/docs/trazabilidad.md` | `452B7D195FF838100E3C72844FE1AE6F324B6532459EF7567E46B4D9CA15A692` | 18 146 B |
| `GRUPO_02/Avance_U3/composer.lock` | `1D81EEA8BDE404CB3366DBB8301DA51170846418EF216E43294F0572F2BBFB2B` | 313 713 B |
| `GRUPO_02/Avance_U3/database/script_sql.sql` | `47CCEF2889BB3C09E4BB6F927329744431B0EFA8A9DB00CC23D58EFC221A3EBC` | 19 465 B |

## 6. Estado de Git al cierre de F0

- Historial previo: 9 commits (M0–M8) hasta `7335c63`.
- Nueva rama local `u3` creada desde `7335c63`.
- Commit base: integra `Avance_U3/` (código + docs + tests), `.gitignore` actualizado y nota en el README raíz. Etiqueta local: `u3-base`.
- El estado previo de `Avance_U2` (documentos/tests eliminados del árbol de trabajo y ajuste local en `GeminiClient.php`) se preserva sin alterar; no forma parte del commit base de U3.
- Sin remoto ni CI (decisión E1: el grupo publicará cuando corresponda).

## 7. Observaciones abiertas para fases siguientes

- **F2.1 (resuelto):** la configuración quedó unificada en `gemini-4-hydrogen` con respaldo `gemini-helium`; `.env.example`, `config/services.php`, `GeminiClient`, `AsistenteRagService`, pruebas y documentación coinciden. La verificación real está en `docs/evidencias/F2_modelo_gemini.md`: la lista de modelos respondió HTTP 200 (54 modelos con `generateContent`); `gemini-4-hydrogen` respondió HTTP 503 por alta demanda y el respaldo `gemini-helium` respondió correctamente (`modelVersion: gemini-helium`).
- `Avance_U3/docs/trazabilidad.md` es copia exacta del original U2; su actualización corresponde a F5.1, conservando respaldo.
- Existe una copia explícita del original en `Respaldos/2026-12-20_pre_U3/documentos/trazabilidad_u2_original.md`.
- No se inició ninguna tarea de F1.
