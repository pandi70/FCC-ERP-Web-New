<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns a printable HTML page into a PDF with a headless Chromium browser (Edge or Chrome), so the PDF looks
 * exactly like the browser print. Browser: config('fcc.pdf_browser') (PDF_BROWSER in .env), else the usual install paths.
 */
class PdfRenderer
{
    private const KNOWN_BROWSERS = [
        'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
        'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
        'C:\Program Files\Google\Chrome\Application\chrome.exe',
        'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
        '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/microsoft-edge',
    ];

    public function browser(): ?string
    {
        $configured = config('fcc.pdf_browser');
        if ($configured) {
            return $configured;
        }
        foreach (self::KNOWN_BROWSERS as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** PDF bytes of the HTML page (A4 size and margins come from the page's own @page CSS). */
    public function fromHtml(string $html): string
    {
        $browser = $this->browser() ?? throw new RuntimeException('No browser found to make the PDF. Set PDF_BROWSER in .env to the Edge or Chrome program.');
        $dir = storage_path('app/pdf/'.Str::random(16));
        File::ensureDirectoryExists($dir);
        $page = "{$dir}/page.html";
        $pdf = "{$dir}/page.pdf";
        File::put($page, $html);

        try {
            $result = Process::timeout(90)->run([
                $browser, '--headless=new', '--disable-gpu', '--no-sandbox', '--no-first-run', '--no-pdf-header-footer',
                '--user-data-dir='.$dir.'/profile', '--virtual-time-budget=3000', '--print-to-pdf='.$pdf,
                'file:///'.ltrim(str_replace('\\', '/', $page), '/'),
            ]);
            if (! is_file($pdf) || filesize($pdf) === 0) {
                throw new RuntimeException('The PDF could not be made: '.trim($result->errorOutput() ?: $result->output()));
            }

            return File::get($pdf);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
