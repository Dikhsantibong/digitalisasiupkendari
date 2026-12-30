<?php

namespace App\Support;

use Dompdf\Cpdf;

/**
 * dompdf's PDF writer for documents printed in large numbers (the sections of a
 * report): the same page, without repeating per document what is the same every
 * time. Fonts come from PdfFonts, and the metrics of a font are read from disk
 * once per process.
 */
class PdfWriter extends Cpdf
{
    /** @var array<string, array<string, mixed>> font => its metrics as dompdf reads them */
    private static array $metrics = [];

    /**
     * @param  string  $fontName
     * @param  string|array<string, mixed>  $encoding
     * @param  bool  $set
     * @param  bool  $isSubsetting
     */
    public function selectFont($fontName, $encoding = '', $set = true, $isSubsetting = true): int
    {
        $name = preg_replace('/\.[au]fm$/', '', (string) $fontName);

        if ($encoding === '' && ! isset($this->fonts[$name]) && isset(self::$metrics[$name])) {
            // What the parent does with a font it has just opened, without opening it again.
            $this->fonts[$name] = self::$metrics[$name];
            $this->numObj++;
            $this->numFonts++;
            $this->o_font($this->numObj, 'new', ['name' => basename($name), 'fontFileName' => $name, 'isSubsetting' => $isSubsetting]);
            $this->fonts[$name]['fontNum'] = $this->numFonts;
            $this->fonts[$name]['isSubsetting'] = $isSubsetting && $this->fonts[$name]['isUnicode'] && strtolower($this->fonts[$name]['fileSuffix']) === 'ttf';
        }

        $number = parent::selectFont($fontName, $encoding, $set, $isSubsetting);

        if ($encoding === '' && isset($this->fonts[$name])) {
            self::$metrics[$name] ??= $this->fonts[$name];
        }

        return $number;
    }

    /**
     * @param  int  $id
     * @param  string  $action
     * @param  string|array<string, mixed>  $options
     */
    protected function o_font($id, $action, $options = ''): ?string
    {
        if ($action === 'add') {
            $this->embedSharedFont($id);
        }

        return parent::o_font($id, $action, $options);
    }

    /** Points a font object at the ready-made copy, so the parent embeds that file instead of cutting the font down. */
    private function embedSharedFont(int $id): void
    {
        $name = $this->objects[$id]['info']['fontFileName'];
        $font = $this->fonts[$name] ?? [];
        if (! ($font['isSubsetting'] ?? false)) {
            return;
        }

        $used = array_values(array_unique([32, ...($this->stringSubsets[$name] ?? [])]));
        $shared = PdfFonts::shared($name.'.'.$font['fileSuffix'], $used);
        if ($shared === null) {
            return;
        }

        $this->fonts[$shared['file']] = [
            ...$font,
            'isSubsetting' => false,
            'fileSuffix' => 'ttf',
            'PostScriptName' => 'KITSIP+'.($font['PostScriptName'] ?? $font['FontName']),
            'C' => array_intersect_key($shared['widths'], array_flip($used)),
            'CIDtoGID' => $shared['cid_to_gid'],
            'CIDtoGID_Compressed' => true,
        ];

        $cidFont = $this->objects[$id]['info']['cidFont'];
        foreach ([$id, $cidFont, $this->objects[$cidFont]['info']['cidToGidMap']] as $object) {
            $this->objects[$object]['info']['fontFileName'] = $shared['file'];
        }
    }
}
