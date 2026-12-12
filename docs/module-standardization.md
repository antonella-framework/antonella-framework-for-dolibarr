# Estandarización de módulos Antonella

Esta fase añade tres capacidades comunes para módulos generados con Antonella Framework for Dolibarr:

- página de configuración declarativa;
- migraciones de instalación/actualización;
- auditoría con `module:check`.

## Configuración declarativa

Los módulos nuevos incluyen `config/settings.php`. La página `admin/setup.php` usa `Antonella\Dolibarr\Admin\SettingsPage` para renderizar y guardar los campos automáticamente.

Ejemplo:

```php
return [
    'info' => true,
    'sections' => [
        'general' => [
            'title' => 'MymoduleSettingsGeneral',
            'fields' => [
                [
                    'constant' => 'MYMODULE_ENABLED',
                    'type' => 'yesno',
                    'label' => 'MymoduleEnabled',
                    'help' => 'MymoduleEnabledHelp',
                    'default' => '1',
                ],
                [
                    'constant' => 'MYMODULE_API_ENDPOINT',
                    'type' => 'url',
                    'label' => 'MymoduleApiEndpoint',
                    'help' => 'MymoduleApiEndpointHelp',
                    'required' => false,
                ],
            ],
        ],
    ],
];
```

Tipos soportados:

- `text`
- `textarea`
- `number`
- `yesno`
- `select`
- `password`
- `email`
- `url`

El componente añade token CSRF, valida el formato de las constantes, aplica validaciones por tipo y guarda los valores como constantes Dolibarr. Los campos `password` no reimprimen el secreto guardado; si se envían vacíos y ya existe un valor, conservan el valor actual. Los campos de texto admiten `uppercase => true` y atributos HTML habituales como `maxlength`, `size`, `placeholder` o `list`. Los textos `title`, `label`, `help` y las etiquetas de opciones `select` pueden ser claves de traducción. `lang:check` valida las claves declaradas en la configuración.

Las constantes iniciales pueden declararse en `config/install.php`:

```php
return [
    'load_tables' => true,
    'sql' => [],
    'constants' => [
        'MYMODULE_ENABLED' => '1',
    ],
];
```

Estas constantes solo se crean si no existen, para no sobrescribir cambios del administrador al reactivar el módulo.

En `config/uninstall.php` se puede optar por eliminarlas:

```php
return [
    'sql' => [],
    'remove_constants' => true,
    'constants' => [
        'MYMODULE_ENABLED',
    ],
];
```

Por defecto `remove_constants` es `false`: desinstalar el módulo no borra la configuración del usuario.

## Migraciones

Las migraciones se declaran en `config/migrations.php`:

```php
use AntonellaModules\Mymodule\Migrations\MigrateLegacyPermissions;

return [
    '1.0.0' => MigrateLegacyPermissions::class,
];
```

Una migración implementa `Antonella\Dolibarr\Migration\MigrationInterface`:

```php
namespace AntonellaModules\Mymodule\Migrations;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Migration\MigrationInterface;

final class MigrateLegacyPermissions implements MigrationInterface
{
    public function up(mixed $db, Application $app): void
    {
        // Crear columnas, copiar permisos legacy o transformar datos.
    }
}
```

El descriptor ejecuta las migraciones pendientes después de la activación estándar de Dolibarr. Los identificadores aplicados se guardan en la constante `<MODULO>_MIGRATIONS` en formato JSON, por ejemplo `MYMODULE_MIGRATIONS`. Cada migración se ejecuta una sola vez.

Reglas recomendadas:

- usa identificadores de versión (`1.0.0`, `1.1.0`) o identificadores numerados estables;
- haz las migraciones idempotentes;
- no borres datos legacy hasta confirmar que la migración funciona;
- encapsula cambios multi-tabla en transacciones cuando sea posible.

## Auditoría del módulo

Ejecuta:

```bash
php antonella module:check --path=.
```

El comando agrupa validaciones de estructura, configuración, seguridad e idiomas. Entre otras cosas revisa:

- coherencia entre `key`, clase del módulo y descriptor;
- número y versión del módulo;
- existencia de `composer.json`, autoload PSR-4 y `vendor/autoload.php`;
- permisos duplicados o mal formados;
- rutas sin permiso, duplicadas, con CSRF desactivado o cuya clase controladora no existe;
- hooks declarados sin contextos o sin proxy generado;
- boxes configuradas sin archivo;
- campos de configuración duplicados, inválidos o selects sin opciones;
- clases de migración ausentes;
- constantes de instalación/desinstalación inválidas;
- includes de paquete peligrosos;
- uso de `eval()`, superglobales directas, SQL concatenado o comandos shell;
- validaciones existentes de `lang:check`, incluidas claves del About y del setup declarativo.

El comando devuelve código `1` si hay errores y `0` si no hay errores, aunque existan avisos.

Flujo recomendado antes de publicar:

```bash
php antonella lint --path=.
php antonella lang:check --path=.
php antonella module:check --path=.
php antonella build --path=.
php antonella makeup --path=.
```
