<?php

declare(strict_types=1);

namespace App\Component\CatalogTransfer;

use App\Component\Shop\Input;
use SimpleXMLElement;
use ZipArchive;

use function array_fill;
use function array_map;
use function array_unshift;
use function base64_decode;
use function base64_encode;
use function chr;
use function count;
use function defined;
use function fclose;
use function fgetcsv;
use function file_get_contents;
use function fopen;
use function fputcsv;
use function fwrite;
use function htmlspecialchars;
use function ksort;
use function mb_check_encoding;
use function ord;
use function preg_match;
use function preg_replace;
use function rewind;
use function simplexml_load_string;
use function str_contains;
use function stream_get_contents;
use function stream_get_meta_data;
use function stripos;
use function strlen;
use function tmpfile;

final class Sheet
{
    public const HEADER = ['sku','name','categoryId','price','currency','stock','unit'];
    public const LIMIT = 500;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function read(string $format, string $content): array
    {
        if (strlen($content) > 750000 || !($bytes = base64_decode($content, true))) {
            Input::reject('file');
        }

        if ($format === 'xlsx') {
            return $this->excel($bytes);
        }

        if ($format !== 'csv' || !mb_check_encoding($bytes, 'UTF-8')) {
            Input::reject('file');
        }
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $bytes));
        rewind($stream);
        $rows = [];

        while (($row = fgetcsv($stream, escape:'')) !== false) {
            if (count($rows) > self::LIMIT) {
                Input::reject('rows');
            }
            $rows[] = array_map(static fn ($cell) => preg_replace("/^'(?=['=+@-])/u", '', (string)$cell), $row);
        }
        fclose($stream);
        return $rows;
    }

    private function xml(ZipArchive $zip, string $path): SimpleXMLElement
    {
        $stat = $zip->statName($path);

        if (!$stat || $stat['size'] > 1500000) {
            Input::reject('file');
        }
        $xml = $zip->getFromName($path, 1500001);

        if (!$xml || str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false) {
            Input::reject('file');
        }
        $sheet = simplexml_load_string($xml, options:LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | (defined("LIBXML_NO_XXE") ? LIBXML_NO_XXE : 0));

        if ($sheet === false) {
            Input::reject('file');
        }
        return $sheet->children(self::NS);
    }

    private function excel(string $bytes): array
    {
        $tmp = tmpfile();
        fwrite($tmp, $bytes);
        $zip = new ZipArchive();

        if ($zip->open(stream_get_meta_data($tmp)['uri'], ZipArchive::RDONLY) !== true) {
            Input::reject('file');
        }

        try {
            $strings = [];

            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($zip, 'xl/sharedStrings.xml')->si as $entry) {
                    if (isset($entry->r)) {
                        Input::reject('file');
                    }
                    $strings[] = (string)$entry->t;
                }
            }
            $rows = [];

            foreach ($this->xml($zip, 'xl/worksheets/sheet1.xml')->sheetData->row as $row) {
                $number = (int)$row->attributes()->r;

                if ($number < 1 || $number > self::LIMIT + 1 || isset($rows[$number - 1])) {
                    Input::reject('rows');
                }
                $cells = array_fill(0, count(self::HEADER), '');

                foreach ($row->c as $cell) {
                    $ref = (string)$cell->attributes()->r;

                    if (!preg_match('/^([A-G])'.$number.'$/D', $ref, $match)) {
                        Input::reject('columns');
                    }
                    $value = (string)$cell->v;
                    $cells[ord($match[1]) - 65] = isset($cell->f) ? null : match ((string)$cell->attributes()->t) {
                        'inlineStr' => (string)$cell->is->t,
                        's' => $strings[$value] ?? null,
                        'n','' => $value,
                        default => null,
                    };
                }
                $rows[$number - 1] = $cells;
            }
            ksort($rows);
            return $rows;
        } finally {
            $zip->close();
            fclose($tmp);
        }
    }

    public function write(string $format, array $items): string
    {
        array_unshift($items, self::HEADER);
        $tmp = tmpfile();

        if ($format === 'csv') {
            fwrite($tmp, "\xEF\xBB\xBF");

            foreach ($items as $row) {
                $safe = array_map(static fn ($cell) => preg_match("/^(?:'|[\\s\\p{Z}]*[=+@-]|[\\t\\r\\n])/u", (string)$cell) ? "'".$cell : $cell, $row);
                fputcsv($tmp, $safe, escape:'', eol:"\r\n");
            }
        } elseif ($format === 'xlsx') {
            $zip = new ZipArchive();
            $zip->open(stream_get_meta_data($tmp)['uri'], ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $rels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');

            foreach (['_rels/.rels' => ['officeDocument','xl/workbook.xml'],'xl/_rels/workbook.xml.rels' => ['worksheet','worksheets/sheet1.xml']] as $path => [$type,$target]) {
                $zip->addFromString($path, '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rels.'/'.$type.'" Target="'.$target.'"/></Relationships>');
            }
            $zip->addFromString('xl/workbook.xml', '<workbook xmlns="'.self::NS.'" xmlns:r="'.$rels.'"><sheets><sheet name="Products" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $xml = '<worksheet xmlns="'.self::NS.'"><sheetData>';

            foreach ($items as $i => $row) {
                $n = $i + 1;
                $xml .= '<row r="'.$n.'">';

                foreach ($row as $j => $cell) {
                    $xml .= '<c r="'.chr(65 + $j).$n.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string)$cell, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml.'</sheetData></worksheet>');
            $zip->close();
            // libzip replaces the path on close.
            return base64_encode(file_get_contents(stream_get_meta_data($tmp)['uri']));
        } else {
            Input::reject('format');
        }
        rewind($tmp);
        return base64_encode(stream_get_contents($tmp));
    }
}
