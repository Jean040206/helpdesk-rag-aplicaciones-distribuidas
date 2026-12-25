# Registro de riesgos de secretos — U3

**Fecha:** 2026-12-20  
**Nota:** este documento registra riesgos sin reproducir contraseñas, claves ni cadenas de conexión.

## 1. Hallazgos

| Artefacto | Contenido sensible | Riesgo | Tratamiento |
|---|---|---|---|
| `GRUPO_02/HelpDesRAG.zip` (30/11/2026) | Incluye `htdocs/.env` y `htdocs/storage/logs/laravel.log` | Alto si se comparte o se entrega | Se conserva intacto como respaldo privado; nunca se adjunta a la entrega. Para entregar se creará `HelpDesRAG_ENTREGA_LIMPIA.zip` sin `.env` ni logs |
| `GRUPO_02/Avance_U2/storage/logs/laravel.log` (~26 MB) | Menciones de host de base de datos, correos y referencias a credenciales (sin API keys detectadas en la revisión previa) | Alto | Se conserva como evidencia histórica local; excluido de Git y de entregables |
| `GRUPO_02/HelpDesRAG/htdocs/storage/logs/laravel.log` (~0,33 MB) | Referencias a credenciales en trazas | Medio | Copia de producción intocable; excluido de entregables |
| `GRUPO_02/Avance_U3/storage/logs/laravel.log` | Log generado por la ejecución de pruebas | Bajo/Medio | Ignorado por Git; se excluye de paquetes |
| `Respaldos/2026-12-20_pre_U3/` | Copia íntegra de `.env`, logs y despliegue | Alto si se comparte | Carpeta privada; no se versiona ni se incluye en `Entregas/` |
| `.env.example` | Variables sin valores en `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD` | Bajo | Se versiona y se incluye en el paquete limpio |

## 2. Reglas

1. No copiar valores de `.env` a documentación, capturas, informes ni mensajes.
2. No incluir `.env`, logs ni respaldos en ZIP de entrega.
3. Antes de cualquier entrega o publicación, ejecutar una revisión de archivos candidatos buscando `.env`, `*.log`, `*.session*` y claves conocidas.
4. Si el ZIP original o algún log llegara a compartirse fuera del grupo, rotar las credenciales afectadas (base de datos, `APP_KEY`, API key de Gemini) antes de continuar.
5. Las credenciales de demostración que aparezcan en manuales o seeders deben ser solo de cuentas de prueba locales, nunca de producción.

## 3. Verificación realizada en F0

- Se confirmó que `Avance_U3/.gitignore` y `GRUPO_02/.gitignore` excluyen `.env`, logs, `vendor/`, artefactos de compilación y sesiones.
- Se confirmó que `Avance_U3/.env.example` mantiene vacíos `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD`.
- No se imprimieron ni copiaron valores secretos durante la revisión.
