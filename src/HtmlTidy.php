<?php

declare(strict_types=1);

namespace HessSailcoaching;

use DOMDocument;
use DOMElement;

final class HtmlTidy
{
    public function tidy(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (function_exists('tidy_repair_string')) {
            $result = @tidy_repair_string($html, [
                'indent' => true,
                'indent-spaces' => 2,
                'wrap' => 0,
                'output-xhtml' => true,
                'show-body-only' => true,
                'char-encoding' => 'utf8',
                'quote-ampersand' => true,
                'drop-empty-paras' => false,
                'merge-divs' => false,
                'merge-spans' => false,
            ], 'utf8');
            if (is_string($result) && trim($result) !== '') {
                return trim($result);
            }
        }

        return $this->tidyWithDom($html);
    }

    private function tidyWithDom(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div id="tidy-root">' . $html . '</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('tidy-root');
        if (!$root instanceof DOMElement) {
            return $html;
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }
}
