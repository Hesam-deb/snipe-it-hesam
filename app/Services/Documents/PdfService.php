<?php

namespace App\Services\Documents;

use App\Helpers\Helper;
use App\Models\Document;
use TCPDF;

class PdfService
{
    public function generate(Document $document): string
    {
        $layout = app(DocumentLayout::class);
        $snapshot = $document->templateVersion->snapshot;
        $header = $layout->headerConfig($document);
        $footer = $layout->footerConfig($document);
        $pdf = new class($snapshot['orientation'] ?? 'P', 'mm', $snapshot['page_size'] ?? 'A4', true, 'UTF-8', false) extends TCPDF
        {
            public string $headerHtml = '';

            public string $footerHtml = '';

            public string $documentFont = 'dejavusans';

            public array $headerOptions = [];

            public array $footerOptions = [];

            public function Header(): void
            {
                $this->SetY(8);
                $this->SetFont($this->documentFont, '', $this->headerOptions['header_size']);
                $this->writeHTML($this->headerHtml, true, false, true, false, '');
            }

            /** @var \Closure(int, int): string */
            public \Closure $pageLabel;

            /** Runs after the body, when the real page count is known. */
            public function writeFooters(): void
            {
                $total = $this->getNumPages();
                for ($page = 1; $page <= $total; $page++) {
                    $this->setPage($page);
                    $this->SetAutoPageBreak(false); // setPage() turns it back on
                    $this->SetY(-($this->headerOptions['margin_bottom'] - 3));
                    $this->SetFont($this->documentFont, '', $this->footerOptions['font_size']);
                    $this->writeHTML($this->footerHtml, true, false, true, false, strtoupper(substr($this->footerOptions['alignment'], 0, 1)));
                    if ($this->footerOptions['show_pages']) {
                        $this->Cell(0, 5, ($this->pageLabel)($page, $total), 0, 0, $this->getRTL() ? 'L' : 'R');
                    }
                }
            }
        };
        $pdf->SetCreator('Snipe-IT Document Engine');
        $pdf->SetTitle($document->number);
        $pdf->documentFont = app(DocumentFonts::class)->register($pdf, $header);
        $pdf->headerOptions = $header;
        $pdf->footerOptions = $footer;
        $pdf->headerHtml = $this->keepLatinOrder($layout->header($document, true));
        $pdf->footerHtml = $this->keepLatinOrder($layout->text($footer['text'], $document));
        $pdf->setPrintHeader((bool) $header['show_header']);
        $pdf->setPrintFooter(false);
        $pdf->pageLabel = fn (int $page, int $total): string => trans('documents.custom.page', [], $layout->locale($document)).' '.$layout->localizeNumbers((string) $page, $document).trans('documents.custom.page_separator', [], $layout->locale($document)).$layout->localizeNumbers((string) $total, $document);
        $pdf->SetFont($pdf->documentFont, '', $header['font_size'], '', true);
        $pdf->setCellHeightRatio((float) $header['line_height']);
        $pdf->SetMargins($header['margin_left'], $header['margin_top'], $header['margin_right']);
        $pdf->SetAutoPageBreak(true, $header['margin_bottom']);
        $pdf->setRTL($layout->isRtl($document));
        $pdf->AddPage();
        $alignment = $header['alignment'] === 'start' ? '' : strtoupper(substr($header['alignment'], 0, 1));
        $pdf->writeHTML($this->keepLatinOrder($layout->body($document, true)), true, false, true, false, $alignment);
        if ($footer['show_footer']) {
            $pdf->writeFooters();
        }

        return $pdf->Output($document->number.'.pdf', 'S');
    }

    /**
     * TCPDF's bidi pass never joins spaces and punctuation to the Latin text around them, so
     * "Jane Doe" inside Persian prints as "Doe Jane". Force those characters left-to-right.
     */
    private function keepLatinOrder(string $html): string
    {
        if (! Helper::hasRtl($html)) {
            return $html;
        }

        return preg_replace_callback(
            '~<[^>]*+>(*SKIP)(*F)|&[#\w]+;(*SKIP)(*F)|[A-Za-z0-9]++(?:[ \-/.,:_@+]*\([A-Za-z0-9 \-]+\)|[ \-/.,:_@+]+[A-Za-z0-9]++)+~',
            fn (array $run) => preg_match('/[A-Za-z]/', $run[0])
                ? preg_replace('~[^A-Za-z0-9]+~', "\u{202D}$0\u{202C}", $run[0])
                : $run[0],
            $html
        );
    }
}
