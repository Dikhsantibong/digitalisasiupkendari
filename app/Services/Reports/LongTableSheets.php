<?php

namespace App\Services\Reports;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Prints a long table as several sheets, each its own section of the PDF.
 *
 * dompdf lays the rest of a table out again on every page it fills, so a month
 * of rows in one section takes far longer than its rows added up, and the whole
 * report waits for that one section ("Bagian 40 dari 41", user 2026-12-31):
 * 350 rows of Kondisi Abnormal took 21 s where 40 rows take 1 s. As sheets the
 * rows render side by side, and a changed row renders its own sheet only.
 *
 * Only the PDF is split: the document, its Excel and the saved HTML stay whole.
 * The header repeats on every sheet as it does on every page; what stands above
 * the table prints on the first sheet, what stands below it on the last.
 */
final class LongTableSheets
{
    /**
     * @return list<string> the section as it is when its longest table fits one sheet or cannot be cut
     */
    public static function split(string $html, int $rowsPerSheet): array
    {
        // Cheap way out for the ordinary month.
        if ($rowsPerSheet < 1 || substr_count($html, '<tr') <= $rowsPerSheet) {
            return [$html];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>', LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $section = $document->getElementsByTagName('body')->item(0)?->firstElementChild;
        $body = $section === null ? null : self::longestBody($section);
        if ($section === null || $body === null) {
            return [$html];
        }

        $rows = self::rows($body);
        $sheets = self::sheets($rows, $rowsPerSheet);
        if (count($sheets) < 2 || self::hasMergedRows($rows)) {
            return [$html];
        }

        // The section without its rows is the mould of every sheet.
        foreach ($rows as $row) {
            $body->removeChild($row);
        }

        $printed = [];
        $last = count($sheets) - 1;
        foreach ($sheets as $number => $sheetRows) {
            $sheet = $section->cloneNode(true);
            $sheetBody = self::nodeAt($sheet, self::pathTo($body, $section));

            foreach ($sheetRows as $row) {
                $sheetBody->appendChild($row);
            }

            $table = $sheetBody->parentNode;
            if ($number > 0) {
                self::removeBeside($table, $sheet, 'previousSibling');
                self::removeIds($sheet);
            }
            if ($number < $last) {
                self::removeBeside($table, $sheet, 'nextSibling');
            }

            $printed[] = (string) $document->saveHTML($sheet);
        }

        return $printed;
    }

    /** The tbody holding the most rows of its own. */
    private static function longestBody(DOMElement $section): ?DOMElement
    {
        $longest = null;
        $most = 0;
        foreach ($section->getElementsByTagName('tbody') as $body) {
            $count = count(self::rows($body));
            if ($count > $most) {
                [$longest, $most] = [$body, $count];
            }
        }

        return $longest;
    }

    /**
     * @return list<DOMElement>
     */
    private static function rows(DOMElement $body): array
    {
        return array_values(array_filter(
            iterator_to_array($body->childNodes),
            fn (DOMNode $node): bool => $node instanceof DOMElement && $node->nodeName === 'tr',
        ));
    }

    /**
     * @param  list<DOMElement>  $rows
     * @return list<list<DOMElement>>
     */
    private static function sheets(array $rows, int $rowsPerSheet): array
    {
        $sheets = [];
        while ($rows !== []) {
            // The last few rows join the sheet before them instead of taking a page of their own.
            $size = count($rows) <= $rowsPerSheet * 1.25 ? count($rows) : $rowsPerSheet;

            // A heading row ("B. MATERIAL") goes along with the rows below it.
            while ($size > 1 && $size < count($rows) && $rows[$size - 1]->childElementCount === 1) {
                $size--;
            }

            $sheets[] = array_splice($rows, 0, $size);
        }

        return $sheets;
    }

    /**
     * A cell running over several rows cannot be cut between two of them.
     *
     * @param  list<DOMElement>  $rows
     */
    private static function hasMergedRows(array $rows): bool
    {
        foreach ($rows as $row) {
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && (int) $cell->getAttribute('rowspan') > 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<int> child positions from `$root` down to `$node`
     */
    private static function pathTo(DOMNode $node, DOMNode $root): array
    {
        $path = [];
        while ($node !== $root) {
            $position = 0;
            for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
                $position++;
            }
            array_unshift($path, $position);
            $node = $node->parentNode;
        }

        return $path;
    }

    /**
     * @param  list<int>  $path
     */
    private static function nodeAt(DOMNode $root, array $path): DOMNode
    {
        foreach ($path as $position) {
            $root = $root->childNodes->item($position);
        }

        return $root;
    }

    /** Removes everything on one side of the table, up to the section itself. */
    private static function removeBeside(DOMNode $node, DOMNode $section, string $side): void
    {
        for (; $node !== $section; $node = $node->parentNode) {
            while ($node->{$side} !== null) {
                $node->parentNode->removeChild($node->{$side});
            }
        }
    }

    /** The Daftar Isi points at the first sheet: an id stands in a document once. */
    private static function removeIds(DOMElement $section): void
    {
        $section->removeAttribute('id');
        foreach ($section->getElementsByTagName('*') as $element) {
            $element->removeAttribute('id');
        }
    }
}
