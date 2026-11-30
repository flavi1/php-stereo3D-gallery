<?php

declare(strict_types=1);

// Chargeur PSR-4 minimal : permet d'utiliser la bibliothèque sans Composer.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Stereo3DGallery\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
