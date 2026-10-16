<?php

declare(strict_types=1);

namespace App\Handlers;

use App\Services\DocumentTypeDetector;
use RuntimeException;

/**
 * Ponto unico: identifica o XML e gera o documento auxiliar correspondente.
 */
final class VisualizarHandler
{
    public function __construct(
        private readonly DocumentTypeDetector $detector = new DocumentTypeDetector(),
        private readonly DanfeHandler $danfe = new DanfeHandler(),
        private readonly DanfseHandler $danfse = new DanfseHandler(),
        private readonly DacteHandler $dacte = new DacteHandler(),
    ) {
    }

    /**
     * @return array{pdf: string, type: string, label: string, filename: string}
     */
    public function handle(string $xml): array
    {
        $meta = $this->detector->detect($xml);

        $pdf = match ($meta['type']) {
            DocumentTypeDetector::TYPE_NFE => $this->danfe->handle($xml),
            DocumentTypeDetector::TYPE_NFSE => $this->danfse->handle($xml),
            DocumentTypeDetector::TYPE_CTE => $this->dacte->handle($xml, false),
            DocumentTypeDetector::TYPE_CTE_OS => $this->dacte->handle($xml, true),
            default => throw new RuntimeException('Tipo de documento nao suportado.'),
        };

        return [
            'pdf' => $pdf,
            'type' => $meta['type'],
            'label' => $meta['label'],
            'filename' => $meta['filename'],
        ];
    }
}
