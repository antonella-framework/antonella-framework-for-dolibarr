# Notas para agentes

## Verificación rápida

- Lint del framework: `php antonella lint`
- Lint de un módulo generado: `php antonella lint --path=<ruta-del-modulo>`
- Regenerar proxy de hooks: `php antonella build --path=<ruta-del-modulo>`
- Crear paquete runtime: `php antonella makeup --path=<ruta-del-modulo>`
- Comprobación de idiomas de un módulo: `php antonella lang:check --path=<ruta-del-modulo>` (opcional `--locale=xx_YY`).
- Auditoría general de un módulo: `php antonella module:check --path=<ruta-del-modulo>`.
- Generar box/widget: `php antonella make:box Nombre --path=<ruta-del-modulo> --permission=objeto.accion`.
- Generar cronjob: `php antonella make:cron Nombre --path=<ruta-del-modulo> --frequency=1 --unitfrequency=86400`.
- Generar endpoint AJAX: `php antonella make:ajax Nombre --path=<ruta-del-modulo> --method=POST --permission=objeto.accion`.
- Smoke test de seguridad actual: `php build/security-test/smoke.php` (los artefactos de `build/` son temporales e ignorados)

## Convenciones importantes

- La clave del módulo debe coincidir con `strtolower()` de la clase del módulo sin el prefijo `mod` (`CustomerPortal` -> `customerportal`). Dolibarr deriva de ahí `isModEnabled()`, la carpeta de hooks y la entrada en `$conf->modules`.
- Las rutas del front controller deniegan por defecto: configura `permission` o usa explícitamente `'public' => true` / `'permission' => false`.
- Los métodos distintos de GET/HEAD/OPTIONS validan token CSRF por defecto; usa `'csrf' => false` solo cuando sea imprescindible. Para GET sensibles se puede usar `'csrf' => true`.
- Las redirecciones externas están bloqueadas por defecto en `Response::redirect()`; requieren opt-in explícito.
- Los repositorios `path` de Composer deben usar `symlink=false`; no introducir symlinks/junctions en vendor ni en paquetes.
- Los paquetes runtime deben llamarse `module_<clave>-<version>.zip` (con guion antes de la versión), por ejemplo `module_chfestivos-1.0.4.zip`, para cumplir las reglas de subida de Dolibarr.
- Las claves de traducción específicas del módulo deben prefijarse con la clase del módulo (`ChfestivosTitle`) o, para constantes de configuración, con la clave en mayúsculas (`CHFESTIVOS_COUNTRY`). No definir claves genéricas como `Message`, `Home` o `Save` porque colisionan con el core por la regla first-loaded-wins de Dolibarr.
- `Application::boot()` carga automáticamente los dominios configurados en `langfiles`/`lang.domains`; los entrypoints que usan la app no deben duplicar `loadLangs()` salvo necesidad específica. Las boxes generadas cargan el dominio Dolibarr en el constructor porque Dolibarr las instancia fuera del front controller.
- Los módulos generados incluyen una página estándar `admin/about.php` renderizada por `Antonella\Dolibarr\Admin\AboutPage`. Personaliza autor, enlaces, funcionalidades y soporte en `config/about.php`; las pestañas de administración se configuran en `config/admin.php`.
- La página `admin/setup.php` de módulos nuevos es declarativa: edita `config/settings.php` y deja que `Antonella\Dolibarr\Admin\SettingsPage` gestione CSRF, validación y guardado de constantes.
- Las migraciones se declaran en `config/migrations.php` y deben implementar `Antonella\Dolibarr\Migration\MigrationInterface`; los IDs aplicados se guardan en `<MODULO>_MIGRATIONS`. Hazlas idempotentes y usa IDs de versión o IDs numerados estables.
- `config/install.php` puede definir constantes iniciales en `constants`; solo se crean si no existen. `config/uninstall.php` no las elimina salvo que `remove_constants` sea `true`.
- Los endpoints AJAX deben usar `AjaxEndpoint::run()`; al igual que las rutas, requieren permiso salvo `'public' => true` explícito y validan CSRF en métodos mutadores por defecto.
- La documentación de estas convenciones está en `docs/module-standardization.md`.
