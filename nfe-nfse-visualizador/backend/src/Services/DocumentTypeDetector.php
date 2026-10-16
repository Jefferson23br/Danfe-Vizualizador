<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;

/**
 * Identifica o tipo de documento fiscal pelo XML (padrão nacional SEFAZ/SPED).
 *
 * Tipos suportados:
 * - nfe     → DANFE   (NF-e modelo 55 / NFC-e 65 via mesma estrutura)
 * - nfse    → DANFS-e (NFS-e nacional / ABRASF)
 * - cte     → DACTE   (CT-e modelo 57)
 * - cte_os  → DACTE OS (CT-e OS modelo 67)
 */
final class DocumentTypeDetector
{
    public const TYPE_NFE = 'nfe';
    public const TYPE_NFSE = 'nfse';
    public const TYPE_CTE = 'cte';
    public const TYPE_CTE_OS = 'cte_os';

    /** @return array{type: string, label: string, filename: string} */
    public function detect(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '') {
            throw new RuntimeException('XML vazio.');
        }

        $doc = new DOMDocument();
        if (!@$doc->loadXML($xml)) {
            throw new RuntimeException('XML invalido ou mal formatado.');
        }

        $xp = new DOMXPath($doc);

        if ($this->hasLocal($xp, 'infCte') || $this->hasLocal($xp, 'CTe') || $this->hasLocal($xp, 'cteProc') || $this->hasLocal($xp, 'cteOSProc')) {
            $mod = $this->text($xp, '//*[local-name()="ide"]/*[local-name()="mod"]');
            if ($mod === '67' || $this->hasLocal($xp, 'cteOSProc') || $this->hasLocal($xp, 'CTeOS')) {
                return $this->meta(self::TYPE_CTE_OS);
            }
            return $this->meta(self::TYPE_CTE);
        }

        if ($this->hasLocal($xp, 'infNFe') || $this->hasLocal($xp, 'NFe') || $this->hasLocal($xp, 'nfeProc')) {
            return $this->meta(self::TYPE_NFE);
        }

        if (
            $this->hasLocal($xp, 'InfNfse')
            || $this->hasLocal($xp, 'infNFSe')
            || $this->hasLocal($xp, 'CompNfse')
            || $this->hasLocal($xp, 'NFSe')
            || $this->hasLocal($xp, 'Nfse')
        ) {
            return $this->meta(self::TYPE_NFSE);
        }

        // Fallback por marcadores brutos (XML com namespaces atipicos)
        $lower = strtolower($xml);
        if (str_contains($lower, 'cteosp') || str_contains($lower, '<cteos')) {
            return $this->meta(self::TYPE_CTE_OS);
        }
        if (str_contains($lower, '<infcte') || str_contains($lower, 'cteproc') || preg_match('/<\s*cte[\s>]/i', $xml) === 1) {
            return $this->meta(self::TYPE_CTE);
        }
        if (str_contains($lower, '<infnfe') || str_contains($lower, 'nfeproc') || preg_match('/<\s*nfe[\s>]/i', $xml) === 1) {
            return $this->meta(self::TYPE_NFE);
        }
        if (str_contains($lower, 'nfse') || str_contains($lower, 'infnfse')) {
            return $this->meta(self::TYPE_NFSE);
        }

        throw new RuntimeException('Tipo de XML nao reconhecido. Envie NF-e, NFS-e ou CT-e (modelos 57/67).');
    }

    /** @return array{type: string, label: string, filename: string} */
    private function meta(string $type): array
    {
        return match ($type) {
            self::TYPE_NFE => [
                'type' => self::TYPE_NFE,
                'label' => 'DANFE',
                'filename' => 'danfe.pdf',
            ],
            self::TYPE_NFSE => [
                'type' => self::TYPE_NFSE,
                'label' => 'DANFS-e',
                'filename' => 'danfse.pdf',
            ],
            self::TYPE_CTE => [
                'type' => self::TYPE_CTE,
                'label' => 'DACTE',
                'filename' => 'dacte.pdf',
            ],
            self::TYPE_CTE_OS => [
                'type' => self::TYPE_CTE_OS,
                'label' => 'DACTE-OS',
                'filename' => 'dacte-os.pdf',
            ],
            default => throw new RuntimeException('Tipo interno desconhecido.'),
        };
    }

    private function hasLocal(DOMXPath $xp, string $localName): bool
    {
        $nodes = $xp->query('//*[local-name()="' . $localName . '"]');
        return $nodes !== false && $nodes->length > 0;
    }

    private function text(DOMXPath $xp, string $query): string
    {
        return trim((string) $xp->evaluate('string(' . $query . ')'));
    }
}
