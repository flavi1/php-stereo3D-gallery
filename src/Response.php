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
            header('Content-Length: ' . (string) filesize($this->file));
            readfile($this->file);
            return;
        }
        echo $this->body ?? '';
    }
}
