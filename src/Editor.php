<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Connexion rudimentaire de l'éditeur (créer, modifier, supprimer des diaporamas) : un mot de passe
 * unique, vérifié avec password_verify, et une session PHP. À réserver à un usage simple ; pour un CMS
 * (Grav, WordPress…), passez plutôt à l'option « editor » de App un booléen ou une fonction qui
 * répond « l'utilisateur est-il connecté et autorisé ? ».
 *
 *   php -r 'echo password_hash("mon mot de passe", PASSWORD_DEFAULT), "\n";'
 */
final class Editor
{
    private const SESSION_NAME = 's3d_editor';
    private const FLAG = 's3d_is_editor';

    public function __construct(private readonly string $passwordHash)
    {
    }

    public function check(string $password): bool
    {
        return $this->passwordHash !== '' && password_verify($password, $this->passwordHash);
    }

    public function isEditor(): bool
    {
        if (!$this->open(true)) {
            return false;
        }
        $ok = ($_SESSION[self::FLAG] ?? false) === true;
        session_write_close();
        return $ok;
    }

    /** Vérifie le mot de passe et, s'il est bon, ouvre la session éditeur. */
    public function login(string $password): bool
    {
        if (!$this->check($password)) {
            usleep(700000); // freine les essais répétés
            return false;
        }
        if (!$this->open(false)) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION[self::FLAG] = true;
        session_write_close();
        return true;
    }

    public function logout(): void
    {
        if ($this->open(false)) {
            $_SESSION = [];
            session_destroy();
        }
    }

    private function open(bool $readOnly): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return false;
        }
        if (!isset($_COOKIE[self::SESSION_NAME]) && $readOnly) {
            return false; // visiteur sans session : rien à lire, aucun cookie à créer
        }
        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return @session_start();
    }
}
