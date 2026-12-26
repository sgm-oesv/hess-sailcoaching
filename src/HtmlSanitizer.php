<?php

declare(strict_types=1);

namespace HessSailcoaching;

use DOMAttr;
use DOMCdataSection;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;

final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'h2', 'h3', 'h4', 'h5', 'strong', 'b', 'em', 'i', 'u', 's',
        'ul', 'ol', 'li', 'a', 'img', 'blockquote', 'table', 'thead', 'tbody',
        'tfoot', 'tr', 'th', 'td', 'hr', 'div', 'span', 'section', 'article',
        'figure', 'figcaption',
    ];

    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math',
    ];

    public function sanitize(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div id="sanitizer-root">' . $html . '</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('sanitizer-root');
        if (!$root instanceof DOMElement) {
            return '';
        }

        $this->cleanChildren($root);
        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private function cleanChildren(DOMNode $parent): void
    {
        for ($child = $parent->firstChild; $child !== null;) {
            $next = $child->nextSibling;
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction || $child instanceof DOMCdataSection) {
                $parent->removeChild($child);
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $parent->removeChild($child);
                } else {
                    $this->cleanChildren($child);
                    if (in_array($tag, self::ALLOWED_TAGS, true)) {
                        $this->cleanAttributes($child, $tag);
                    } else {
                        while ($child->firstChild !== null) {
                            $parent->insertBefore($child->firstChild, $child);
                        }
                        $parent->removeChild($child);
                    }
                }
            }
            $child = $next;
        }
    }

    private function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = ['title'];
        if ($tag === 'a') {
            $allowed = array_merge($allowed, ['href', 'target', 'rel']);
        } elseif ($tag === 'img') {
            $allowed = array_merge($allowed, ['src', 'alt', 'width', 'height', 'loading']);
        } elseif (in_array($tag, ['th', 'td'], true)) {
            $allowed = array_merge($allowed, ['colspan', 'rowspan']);
        } elseif (in_array($tag, ['div', 'span', 'p', 'section', 'article'], true)) {
            $allowed[] = 'class';
        }

        foreach (iterator_to_array($element->attributes) as $attribute) {
            if (!$attribute instanceof DOMAttr) {
                continue;
            }
            $name = strtolower($attribute->nodeName);
            if (!in_array($name, $allowed, true) || str_starts_with($name, 'on')) {
                $element->removeAttribute($attribute->nodeName);
                continue;
            }
            if ($name === 'href' && !$this->validUrl($attribute->nodeValue, true)) {
                $element->removeAttribute($attribute->nodeName);
            }
            if ($name === 'src' && !$this->validUrl($attribute->nodeValue, false)) {
                $element->removeAttribute($attribute->nodeName);
            }
        }

        if ($tag === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
        if ($tag === 'img' && !$element->hasAttribute('alt')) {
            $element->setAttribute('alt', '');
        }
        if ($tag === 'img' && !$element->hasAttribute('loading')) {
            $element->setAttribute('loading', 'lazy');
        }
    }

    private function validUrl(string $url, bool $link): bool
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '//') || preg_match('/[\x00-\x20]/', $url)) {
            return false;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme === null || $scheme === false || $scheme === '') {
            return true;
        }
        $scheme = strtolower($scheme);
        if (in_array($scheme, ['http', 'https'], true)) {
            return true;
        }

        return $link && in_array($scheme, ['mailto', 'tel'], true);
    }
}
