<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Réponse HTTP minimale, testable sans serveur. */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status = 200,
        public array $headers = [],
        public ?string $body = null,
        public ?string $file = null,
        public int $offset = 0,        // début de la partie envoyée (réponse 206)
        public ?int $length = null,    // longueur de la partie envoyée
    ) {
    }

    public function send(bool $headOnly = false): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($this->status === 304 || $headOnly) {
            return;
        }
        if ($this->file !== null) {
            $length = $this->length ?? ((int) filesize($this->file) - $this->offset);
            if ($this->declaresLength()) {
                header('Content-Length: ' . $length);
            }
            $in = fopen($this->file, 'rb');
            if ($in === false) {
                return;
            }
            fseek($in, $this->offset);
            while ($length > 0 && !feof($in)) {
                $chunk = fread($in, min(262144, $length));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $length -= strlen($chunk);
            }
            fclose($in);
            return;
        }
        echo $this->body ?? '';
    }

    /**
     * Faut-il annoncer la taille du fichier ? Pas pour les textes (JS, CSS, HTML, JSON, SVG) ni quand PHP compresse
     * lui-même : une compression faite après coup (mod_deflate, hébergeur mutualisé, proxy, zlib.output_compression)
     * raccourcit le corps sans corriger notre Content-Length, et Firefox signale alors NS_ERROR_NET_PARTIAL_TRANSFER.
     * Sans Content-Length, le serveur répond en flux (chunked) et tout reste cohérent. Les médias (images, vidéos,
     * plages 206) gardent leur taille : le navigateur en a besoin pour la barre de lecture et les reprises.
     */
    private function declaresLength(): bool
    {
        if ($this->status === 206) {
            return true;
        }
        if (filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN) || in_array('ob_gzhandler', ob_list_handlers(), true)) {
            return false;
        }
        $type = strtolower($this->headers['Content-Type'] ?? '');
        return preg_match('#^(text/|application/(javascript|json|xml)|image/svg)#', $type) !== 1;
    }
}
