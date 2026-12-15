<?php

namespace App\Rates;

/**
 * Streams the first worksheet of an .xlsx file without external libraries.
 */
final class XlsxReader
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @return \Generator<int, array<string, string>> rows as column letter => cell text
     */
    public function rows(string $path): \Generator
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('PHP extension zip is required to read .xlsx files.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Cannot open '.$path.' as .xlsx.');
        }

        try {
            $strings = $this->sharedStrings($zip);
            $sheet = $zip->getFromName($this->firstSheetPath($zip));
            if ($sheet === false) {
                throw new \RuntimeException('The workbook has no worksheet.');
            }

            $reader = new \XMLReader();
            $reader->XML($sheet, null, LIBXML_NONET | LIBXML_COMPACT);
            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }
                $row = simplexml_load_string($reader->readOuterXml());
                if ($row === false) {
                    continue;
                }
                $cells = [];
                foreach ($row->children(self::MAIN_NS)->c as $cell) {
                    $column = preg_replace('/\d+/', '', (string) $cell->attributes()['r']);
                    $cells[$column] = $this->cellText($cell, $strings);
                }
                yield $cells;
            }
            $reader->close();
        } finally {
            $zip->close();
        }
    }

    /**
     * @param list<string> $strings
     */
    private function cellText(\SimpleXMLElement $cell, array $strings): string
    {
        $type = (string) $cell->attributes()['t'];
        $children = $cell->children(self::MAIN_NS);

        if ($type === 'inlineStr') {
            return trim($this->richText($children->is));
        }

        $value = (string) $children->v;
        if ($type === 's') {
            return trim($strings[(int) $value] ?? '');
        }

        return trim($value);
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $strings = [];
        $root = simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_COMPACT);
        foreach ($root->children(self::MAIN_NS)->si as $item) {
            $strings[] = $this->richText($item);
        }

        return $strings;
    }

    private function richText(\SimpleXMLElement $node): string
    {
        $text = '';
        foreach ($node->xpath('.//*[local-name()="t"]') ?: [] as $part) {
            $text .= (string) $part;
        }

        return $text;
    }

    private function firstSheetPath(\ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbook === false || $rels === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $sheets = simplexml_load_string($workbook)->children(self::MAIN_NS)->sheets->sheet;
        $relationId = (string) $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

        foreach (simplexml_load_string($rels)->children() as $relation) {
            $attributes = $relation->attributes();
            if ((string) $attributes['Id'] === $relationId) {
                $target = ltrim((string) $attributes['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }
}
