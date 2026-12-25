# Política de protección y entregables — U3

**Fecha:** 2026-12-20  
**Aplica a:** todo trabajo de U3 en `GRUPO_02` y `Respaldos`.

## 1. Rutas protegidas

- `GRUPO_02/HelpDesRAG/htdocs/` (producción): **no eliminar, no mover, no editar** código, `.env`, credenciales ni logs. Cualquier despliegue futuro requiere respaldo previo y aprobación explícita.
- `GRUPO_02/HelpDesRAG.zip`: respaldo original; **no eliminar ni sobrescribir**.
- `GRUPO_02/Avance_U1/`, `GRUPO_02/Avance_U2/`, `GRUPO_02/Subir despues/`, `GRUPO_02/Auditoria/`, `GRUPO_02/AUDITORIA_K6/`: históricos, solo lectura.
- `Respaldos/2026-12-20_pre_U3/`: respaldo verificado; solo lectura.

## 2. Desarrollo

- El código nuevo se trabaja únicamente en `GRUPO_02/Avance_U3/`.
- Los cambios se confirman en la rama local `u3` mediante commits descriptivos.
- No se versionan `.env`, logs, `vendor/`, `node_modules/`, artefactos de compilación ni sesiones de herramientas.

## 3. Archivos de entorno

| Archivo | Ubicación | Contenido | Uso |
|---|---|---|---|
| `.env` local | `Avance_U3/.env` | Credenciales locales de desarrollo | Ignorado por Git; no se comparte |
| `.env` producción | `HelpDesRAG/htdocs/.env` | Credenciales de producción | Intocable; nunca se copia a entregables |
| `.env.example` | `Avance_U3/.env.example` | Solo nombres de variables; `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD` vacíos | Se versiona y se incluye en el paquete limpio |

## 4. Logs y respaldos sensibles

- Los logs originales se conservan en su ubicación, pero se excluyen de todo paquete, ZIP o carpeta de entrega.
- `GRUPO_02/HelpDesRAG.zip` contiene `.env` y logs históricos: se mantiene como respaldo privado, nunca como entregable.
- `Respaldos/` es privado: no se versiona ni se incluye en `Entregas/U3/`.

## 5. Paquete limpio (preparado en F6 el 22/12/2026 y regenerado en el cierre del 25/12/2026)

Se creó una copia independiente `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip` y el paquete `Entregas/U3/02_Codigo_Fuente/Avance_U3/` (exportado desde el commit final de la rama `u3`) con:

- Código fuente de `Avance_U3` (sin `vendor/`, sin `node_modules/`).
- `.env.example`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`.
- Documentación, dump SQL, dataset y resultados experimentales.
- **Excluidos:** `.env`, cualquier `.env.*` con valores reales, `storage/logs/*`, archivos de sesión, `vendor/`, `node_modules/`, respaldos, credenciales, `storage/app/private/` y `mapa_metodos.csv`.

No se incluye un paquete listo para desplegar en producción; `GRUPO_02/HelpDesRAG/htdocs/` sigue intacto.

## 6. Estructura de la entrega (`Entregas/U3/`)

```text
Entregas/U3/
├─ README.md
├─ 01_Informe/
├─ 02_Codigo_Fuente/
├─ 03_Base_Datos/
├─ 04_Evidencias/
├─ 05_Documentacion/
├─ 06_Investigacion/
└─ 07_Sustentacion/
```

El inventario y la trazabilidad de cada carpeta están en `Entregas/U3/README.md`.

## 7. Fuera de alcance

- k6: no se ejecuta, no se corrige y no se incluye como dependencia ni entregable de U3. Sus archivos históricos permanecen intactos.
- No se configura remoto Git ni CI (decisión E1).
- No se modifica la copia desplegada durante F1–F6.
