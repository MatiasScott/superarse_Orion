<?php
declare(strict_types=1);
namespace App\Services;

final class InstitutionalDocument
{
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function logoPath(): string
    {
        return dirname(__DIR__, 2).'/public/assets/img/logo/ists/logo-gris.png';
    }

    public static function logoPng(): string
    {
        $image = imagecreatefrompng(self::logoPath());
        if ($image === false) throw new \RuntimeException('Logo institucional no disponible.');
        // Crop only the in-memory copy; preserve original artwork.
        $cropped = imagecropauto($image, IMG_CROP_TRANSPARENT);
        $visible = $cropped === false ? $image : $cropped;
        ob_start();
        try {
            imagesavealpha($visible, true);
            if (!imagepng($visible)) throw new \RuntimeException('No se pudo preparar logo.');
            return (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    // Body must be trusted application HTML; escape all external data.
    public static function render(string $title, string $body, array $metadata = [], array $signers = [], bool $landscape = false): string
    {
        $e = self::escape(...);
        $logo = base64_encode(self::logoPng());
        $orientation = $landscape ? 'landscape' : 'portrait';
        $heading = $e($title);
        $details = '';
        foreach ($metadata as $label => $value) {
            $details .= '<tr><td class="label">'.$e((string)$label).'</td><td>'.$e((string)$value).'</td></tr>';
        }
        $signatures = '';
        foreach ($signers as $role => $name) {
            $signatures .= '<td><div class="signature">'.$e((string)$name).'<br>'.$e((string)$role).'</div></td>';
        }
        $signatureTable = $signatures === '' ? '' : '<table class="signatures"><tr>'.$signatures.'</tr></table>';
        return '<!doctype html><html lang="es"><head><meta charset="UTF-8"><title>'.$heading.'</title><style>
@page { size: A4 '.$orientation.'; margin: 34mm 15mm 23mm; }
body { font: 10pt DejaVu Sans, sans-serif; color: #222; margin: 0; }
header { position: fixed; top: -26mm; left: 0; right: 0; height: 23mm; }
footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 8pt; color: #555; }
table { width: 100%; border-collapse: collapse; font-size: 9pt; }
th, td { border: 1px solid #b8c3cb; padding: 5px; word-wrap: break-word; }
th { background: #eaf1f5; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }
.layout td, .brand td, .signatures td { border: 0; padding: 0; }
.layout td { vertical-align: middle; }
.logo { width: 46mm; max-height: 17mm; }
.slogan { text-align: right; font-style: italic; color: #555; }
.brand { table-layout: fixed; margin-top: 2mm; }
.brand td { height: 1.3mm; font-size: 1pt; }
h1 { text-align: center; font-size: 15pt; margin: 3mm 0 5mm; }
.institution { text-align: center; font-size: 9pt; font-weight: bold; }
.meta { margin-bottom: 5mm; }
.meta td { background: #f4f6f8; border-color: #dce3e8; }
.label { width: 25%; font-weight: bold; }
.signatures { margin-top: 14mm; page-break-inside: avoid; table-layout: fixed; }
.signature { border-top: 1px solid #444; width: 75%; margin: auto; text-align: center; padding-top: 2mm; }
</style></head><body><header><table class="layout"><tr><td><img class="logo" alt="Superarse Tecnológico" src="data:image/png;base64,'.$logo.'"></td><td class="slogan">Siempre es tiempo de Superarse.</td></tr></table><table class="brand"><tr><td style="background:#1882b9">&nbsp;</td><td style="background:#95c437">&nbsp;</td><td style="background:#ffbd29">&nbsp;</td><td style="background:#f47b15">&nbsp;</td></tr></table></header><footer>Instituto Superior Tecnológico Superarse<table class="brand"><tr><td style="background:#1882b9;width:60%">&nbsp;</td><td style="background:#95c437">&nbsp;</td></tr></table></footer><div class="institution">INSTITUTO SUPERIOR TECNOLÓGICO SUPERARSE</div><h1>'.$heading.'</h1>'.($details === '' ? '' : '<table class="meta">'.$details.'</table>').'<main>'.$body.'</main>'.$signatureTable.'</body></html>';
    }
}
