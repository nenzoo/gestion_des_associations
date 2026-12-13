<?php

namespace App\Services;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlContentSanitizer
{
    /**
     * Balises HTML strictement autorisées pour les Articles détaillés.
     *
     * @var list<string>
     */
    public const ALLOWED_TAGS = [
        'p',
        'h2',
        'h3',
        'strong',
        'b',
        'em',
        'i',
        'ul',
        'ol',
        'li',
        'a',
        'br',
    ];

    /**
     * Balises dangereuses à supprimer intégralement avec leur contenu interne.
     *
     * @var list<string>
     */
    private const DROP_CONTENT_TAGS = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'applet',
        'svg',
        'math',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'noscript',
        'template',
        'meta',
        'link',
        'base',
    ];

    /**
     * Détecte si une chaîne contient du balisage HTML ou des vecteurs XSS dangereux
     * (scripts, gestionnaires d'événements on*, URLs javascript:/vbscript:/data:text/html, iframes, etc.).
     */
    public static function containsDangerousMarkup(string $input): bool
    {
        if ($input === '') {
            return false;
        }

        // 1. Détection directe par motifs (y compris formes malformées ou non fermées)
        if (preg_match('/<\s*(script|iframe|object|embed|applet|svg|math|style|form|meta|base)\b/i', $input) === 1) {
            return true;
        }

        if (preg_match('/\bon[a-z]{2,}\s*=/i', $input) === 1) {
            return true;
        }

        $decoded = html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/[\x00-\x20]+/', '', $decoded) ?? $decoded;
        if (preg_match('/(javascript|vbscript):|data:text\/html/i', $collapsed) === 1) {
            return true;
        }

        // 2. Inspection DOM complémentaire sur les attributs décodés
        $dom = self::loadFragment($input);
        if ($dom === null) {
            return false;
        }

        $root = $dom->getElementById('elite-sanitizer-root');
        if ($root === null) {
            return false;
        }

        return self::nodeHasDangerousMarkup($root);
    }

    /**
     * Nettoie strictement le HTML selon la liste blanche d'éléments et d'attributs autorisés.
     */
    public static function sanitize(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $dom = self::loadFragment($trimmed);
        if ($dom === null) {
            return '';
        }

        $root = $dom->getElementById('elite-sanitizer-root');
        if ($root === null) {
            return '';
        }

        self::sanitizeChildren($root, $dom);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Calcule la longueur du texte visible (hors balises HTML).
     */
    public static function plainTextLength(string $html): int
    {
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');

        return mb_strlen($normalized);
    }

    /**
     * Vérifie qu'une URL d'attribut href utilise un schéma sûr (http, https ou mailto).
     */
    public static function isSafeHref(string $rawHref): bool
    {
        $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $rawHref) ?? '');
        if ($clean === '') {
            return false;
        }

        $lower = mb_strtolower($clean);
        if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://')) {
            return filter_var($clean, FILTER_VALIDATE_URL) !== false;
        }

        if (str_starts_with($lower, 'mailto:')) {
            $email = substr($clean, 7);

            return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        }

        return false;
    }

    private static function loadFragment(string $html): ?DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrorHandling = libxml_use_internal_errors(true);

        try {
            $wrapped = '<?xml encoding="utf-8" ?><div id="elite-sanitizer-root">'.$html.'</div>';
            $loaded = $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
            libxml_clear_errors();

            return $loaded ? $dom : null;
        } finally {
            libxml_use_internal_errors($previousErrorHandling);
        }
    }

    private static function nodeHasDangerousMarkup(DOMNode $parent): bool
    {
        foreach ($parent->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                return true;
            }

            if ($child->hasAttributes()) {
                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->name);
                    if (str_starts_with($attrName, 'on')) {
                        return true;
                    }

                    $attrVal = preg_replace('/[\x00-\x20]+/', '', (string) $attr->value) ?? '';
                    if (preg_match('/^(javascript|vbscript):|^data:text\/html/i', $attrVal) === 1) {
                        return true;
                    }
                }
            }

            if (self::nodeHasDangerousMarkup($child)) {
                return true;
            }
        }

        return false;
    }

    private static function sanitizeChildren(DOMNode $parent, DOMDocument $dom): void
    {
        // Parcourir sur une copie figée car on supprime/remplace des nœuds pendant la boucle
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $parent->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            // 1. Balise dangereuse -> suppression complète avec enfants
            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            // Assainir récursivement les enfants avant toute décision d'unwrap
            self::sanitizeChildren($child, $dom);

            // 2. Balise non autorisée -> déballage sécurisé des enfants texte/valides
            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrapNode($child, $parent);

                continue;
            }

            // 3. Filtrage strict des attributs
            if ($tag === 'a') {
                $rawHref = $child->hasAttribute('href') ? trim((string) $child->getAttribute('href')) : '';
                self::removeAllAttributes($child);

                if (! self::isSafeHref($rawHref)) {
                    self::unwrapNode($child, $parent);

                    continue;
                }

                $child->setAttribute('href', $rawHref);
                if (! str_starts_with(mb_strtolower($rawHref), 'mailto:')) {
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            } else {
                self::removeAllAttributes($child);
            }
        }
    }

    private static function removeAllAttributes(DOMElement $element): void
    {
        if (! $element->hasAttributes()) {
            return;
        }

        $attrNames = [];
        foreach ($element->attributes as $attr) {
            $attrNames[] = $attr->name;
        }

        foreach ($attrNames as $name) {
            $element->removeAttribute($name);
        }
    }

    private static function unwrapNode(DOMElement $node, DOMNode $parent): void
    {
        while ($node->firstChild !== null) {
            $parent->insertBefore($node->firstChild, $node);
        }
        $parent->removeChild($node);
    }
}
