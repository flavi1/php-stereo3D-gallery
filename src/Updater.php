<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Met à jour la bibliothèque elle-même (dépôt git) : « git pull --ff-only », lancé depuis la galerie par l'éditeur. */
final class Updater
{
    public const TIMEOUT = 60;

    /** La mise à jour est-elle possible ici ? (dépôt git présent, proc_open autorisé) */
    public static function available(string $lib): bool
    {
        return $lib !== '' && file_exists($lib . '/.git') && function_exists('proc_open')
            && !in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
    }

    /** @return array{ok: bool, output: string} */
    public static function run(string $lib, string $git = 'git'): array
    {
        if (!self::available($lib)) {
            return ['ok' => false, 'output' => "Mise à jour impossible : $lib n'est pas un dépôt git, ou proc_open est désactivé."];
        }
        $env = ['GIT_TERMINAL_PROMPT' => '0', 'LC_ALL' => 'C', 'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'HOME' => (string) (getenv('HOME') ?: sys_get_temp_dir())];
        $process = @proc_open([$git, '-C', $lib, 'pull', '--ff-only'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($process)) {
            return ['ok' => false, 'output' => "Impossible de lancer « $git »."];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = microtime(true) + self::TIMEOUT;
        while (true) {
            $output .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process);
                $output .= "\nDélai dépassé (" . self::TIMEOUT . " s).";
                $status['exitcode'] = 124;
                break;
            }
            usleep(100000);
        }
        $output .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $code = $code === -1 ? (int) ($status['exitcode'] ?? 1) : $code;
        return ['ok' => $code === 0, 'output' => trim($output) === '' ? '(aucune sortie)' : trim($output)];
    }
}
