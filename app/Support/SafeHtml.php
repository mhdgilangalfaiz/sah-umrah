<?php

namespace App\Support;

/**
 * Pembersih HTML konten admin (artikel blog, halaman statis) yang ditampilkan apa adanya di situs publik.
 *
 * strip_tags() hanya membuang TAG, atributnya tetap: <img src=x onerror="..."> atau <a href="javascript:...">
 * lolos dan menjalankan skrip di browser pengunjung. Di sini setiap atribut diperiksa: hanya atribut yang
 * diizinkan per tag yang disimpan, dan tautan/gambar hanya boleh http(s), mailto, tel, atau alamat relatif.
 */
class SafeHtml
{
    private const ATTRIBUTES = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    private const URL_ATTRIBUTES = ['href', 'src'];

    /** @param  string  $allowedTags  format strip_tags, mis. '<p><a><img>' */
    public static function clean(?string $html, string $allowedTags): string
    {
        $html = strip_tags((string) $html, $allowedTags);
        if (trim($html) === '' || ! str_contains($html, '<')) {
            return $html;
        }

        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // pembungkus + deklarasi UTF-8 agar huruf non-ASCII tidak rusak
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__safe">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__safe') ?? $doc->documentElement;
        foreach (iterator_to_array($root->getElementsByTagName('*')) as $el) {
            $allowed = self::ATTRIBUTES[strtolower($el->nodeName)] ?? [];
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                if (! in_array($name, $allowed, true) || (in_array($name, self::URL_ATTRIBUTES, true) && ! self::safeUrl($attr->nodeValue))) {
                    $el->removeAttribute($attr->nodeName);
                }
            }
            if (strtolower($el->nodeName) === 'a' && $el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function safeUrl(?string $url): bool
    {
        // buang spasi & karakter kontrol yang dipakai untuk menyamarkan "java\tscript:"
        $url = preg_replace('/[\x00-\x20]+/', '', html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '') return false;
        if (preg_match('#^(/(?!/)|\#|\?|\./|\.\./)#', $url)) return true; // alamat relatif di situs sendiri

        return (bool) preg_match('#^(https?:|mailto:|tel:)#i', $url);
    }
}
