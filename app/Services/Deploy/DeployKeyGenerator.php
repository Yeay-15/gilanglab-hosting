<?php

namespace App\Services\Deploy;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Pasangan kunci SSH ed25519 per project (PRD bag. 6.2, Fase 2A).
 * PHP OpenSSL di image tidak punya konstanta ED25519, jadi memakai
 * ssh-keygen (tersedia di portal & dev container) lewat Process array args.
 * File sementara dibersihkan di finally; yang disimpan hanya string
 * public key (plaintext) dan private key (cast encrypted di Project).
 */
class DeployKeyGenerator
{
    /**
     * @return array{public: string, private: string}
     */
    public function generate(string $comment): array
    {
        $dir = sys_get_temp_dir().'/gilanglab-keys-'.bin2hex(random_bytes(8));
        if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Gagal membuat direktori temp deploy key.');
        }

        $keyPath = $dir.'/id_ed25519';

        try {
            $process = new Process([
                'ssh-keygen', '-t', 'ed25519', '-C', $comment,
                '-N', '', '-f', $keyPath,
            ], null, null, null, 60);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('ssh-keygen gagal: '.trim($process->getErrorOutput()));
            }

            $public = trim((string) file_get_contents($keyPath.'.pub'));
            $private = (string) file_get_contents($keyPath);

            if ($public === '' || $private === '') {
                throw new RuntimeException('Hasil ssh-keygen kosong.');
            }

            return ['public' => $public, 'private' => $private];
        } finally {
            foreach ([$keyPath, $keyPath.'.pub'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }
}
