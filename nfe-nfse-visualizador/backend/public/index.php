<?php

declare(strict_types=1);

use App\Handlers\DacteHandler;
use App\Handlers\DanfeHandler;
use App\Handlers\DanfseHandler;
use App\Handlers\VisualizarHandler;
use App\Services\DocumentTypeDetector;

require_once __DIR__ . '/../vendor/autoload.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Expose-Headers: X-Document-Type, X-Document-Label, Content-Disposition');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondText(405, 'Metodo nao permitido. Use POST com o arquivo XML.');
}

$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

try {
    $xml = extractXmlFromRequest();

    // Endpoint unificado: identifica NF-e / NFS-e / CT-e automaticamente
    if ($path === '/v1/visualizar' || $path === '/v1/documento') {
        $result = (new VisualizarHandler())->handle($xml);
        respondPdf($result['pdf'], $result['filename'], $result['type'], $result['label']);
    }

    if ($path === '/v1/danfe') {
        $pdf = (new DanfeHandler())->handle($xml);
        respondPdf($pdf, 'danfe.pdf', DocumentTypeDetector::TYPE_NFE, 'DANFE');
    }

    if ($path === '/v1/danfse') {
        $pdf = (new DanfseHandler())->handle($xml);
        respondPdf($pdf, 'danfse.pdf', DocumentTypeDetector::TYPE_NFSE, 'DANFS-e');
    }

    if ($path === '/v1/dacte') {
        $detector = new DocumentTypeDetector();
        $meta = $detector->detect($xml);
        $isOs = $meta['type'] === DocumentTypeDetector::TYPE_CTE_OS;
        $pdf = (new DacteHandler())->handle($xml, $isOs);
        respondPdf($pdf, $meta['filename'], $meta['type'], $meta['label']);
    }

    respondText(404, 'Rota nao encontrada. Use POST /v1/visualizar');
} catch (Throwable $exception) {
    respondText(400, $exception->getMessage());
}

function extractXmlFromRequest(): string
{
    if (!isset($_FILES['xml']) || ($_FILES['xml']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Arquivo XML nao enviado. Envie o campo "xml" via multipart/form-data.');
    }

    $tmp = $_FILES['xml']['tmp_name'] ?? '';
    if ($tmp === '' || !file_exists($tmp) || !is_readable($tmp)) {
        throw new RuntimeException('Upload invalido.');
    }

    $xml = file_get_contents($tmp);
    if ($xml === false || trim($xml) === '') {
        throw new RuntimeException('Nao foi possivel ler o XML.');
    }

    return $xml;
}

function respondPdf(string $pdfBinary, string $filename, string $type = '', string $label = ''): void
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    if ($type !== '') {
        header('X-Document-Type: ' . $type);
    }
    if ($label !== '') {
        header('X-Document-Label: ' . $label);
    }
    echo $pdfBinary;
    exit;
}

function respondText(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}
