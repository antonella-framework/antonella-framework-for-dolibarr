{
    "name": "__VENDOR__/__MODULEKEY__",
    "description": "__MODULECLASS__ module for Dolibarr built with Antonella Framework.",
    "type": "dolibarr-module",
    "license": "MIT",
    "require": {
        "php": ">=8.0",
        "cehojac/antonella-framework-for-dolibarr": "^0.1"
    },
    "autoload": {
        "psr-4": {
            "__NAMESPACE_ESCAPED__\\": "src/"
        }
    }
}
