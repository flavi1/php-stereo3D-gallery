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
            header('Content-Length: ' . $length);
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
}
