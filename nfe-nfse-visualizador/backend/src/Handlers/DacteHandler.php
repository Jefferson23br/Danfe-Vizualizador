<?php

declare(strict_types=1);

namespace App\Handlers;

use NFePHP\DA\CTe\Dacte;
use NFePHP\DA\CTe\DacteOS;
use RuntimeException;
use Throwable;

/**
 * Gera DACTE (CT-e modelo 57) ou DACTE OS (CT-e OS modelo 67)
 * conforme Manual de Orientacao do Contribuinte / padrao nacional SEFAZ.
 */
final class DacteHandler
{
    public function handle(string $xml, bool $isOs = false): string
    {
        $looksLikeCte = stripos($xml, 'infCte') !== false
            || stripos($xml, '<CTe') !== false
            || stripos($xml, 'cteProc') !== false
            || stripos($xml, 'cteOSProc') !== false
            || stripos($xml, '<CTeOS') !== false;

        if (!$looksLikeCte) {
            throw new RuntimeException('XML nao parece ser CT-e.');
        }

        try {
            $renderer = $isOs ? new DacteOS($xml) : new Dacte($xml);
            $pdf = $renderer->render();

            if (!is_string($pdf) || $pdf === '') {
                throw new RuntimeException('Biblioteca retornou PDF vazio.');
            }

            return $pdf;
        } catch (Throwable $e) {
            $label = $isOs ? 'DACTE-OS' : 'DACTE';
            throw new RuntimeException('Falha ao gerar ' . $label . ': ' . $e->getMessage());
        }
    }
}
