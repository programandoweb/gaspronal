<?php

namespace App\Services\ContentSync;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\ResponseInterface;

class RemoteSource
{
    public function normalize(string $url): string
    {
        $parts = parse_url($url);
        abort_unless($parts && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'], $parts['pass']) && ! isset($parts['query']) && ! isset($parts['fragment'])
            && (! isset($parts['port']) || $parts['port'] === 443)
            && preg_match('/^[a-z0-9.-]+$/i', $parts['host'] ?? ''), 422,
            'Indique una URL HTTPS del backend antiguo, sin credenciales ni parámetros.');
        abort_if(isset($parts['user']) || isset($parts['pass']), 422);

        return rtrim($url, '/');
    }

    public function download(string $base, string $token, string $endpoint, string $target, int $limit): void
    {
        $base = $this->normalize($base);
        $host = parse_url($base, PHP_URL_HOST);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);
        abort_unless($addresses, 422, 'No se pudo resolver el servidor antiguo.');
        foreach ($addresses as $address) {
            abort_unless(filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE),
                422, 'El origen debe resolver a una dirección pública.');
        }
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$addresses[0]], CURLOPT_PROXY => ''],
                    'sink' => $target,
                    'on_headers' => function (ResponseInterface $response) use ($limit): void {
                        if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                            throw new \RuntimeException('Response too large');
                        }
                    },
                    'progress' => function ($total, $downloaded) use ($limit): void {
                        if ($downloaded > $limit) {
                            throw new \RuntimeException('Response too large');
                        }
                    },
                ])->get($base.'/content-sync/export/'.$endpoint);
            if (! $response->successful() || $response->status() !== 200 || filesize($target) > $limit) {
                throw new \RuntimeException('Invalid export response');
            }
        } catch (\Throwable) {
            @unlink($target);
            // Never include the request, token or remote error body in logs/validation output.
            throw ValidationException::withMessages(['source' => 'No se pudo descargar la exportación. Verifique URL, clave, vigencia y HTTPS del origen.']);
        }
    }
}
