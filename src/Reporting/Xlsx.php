<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use BusinessReporting\ReportingValues;
use DateTimeImmutable;
use DateTimeZone;
use Phar;
use PharData;
use RuntimeException;
use XMLWriter;

final class Xlsx
{
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const OFFICE_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const TYPES_NS = 'http://schemas.openxmlformats.org/package/2006/content-types';
    private const CONTENT_PREFIX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    public static function amount(int $cents): array
    {
        return ['style' => '2', 'value' => ReportingValues::decimal($cents)];
    }

    public static function date(string $date): array
    {
        $utc = new DateTimeZone('UTC');
        $serial = (new DateTimeImmutable('1899-12-30', $utc))->diff(new DateTimeImmutable($date, $utc))->days;
        return ['style' => '1', 'value' => (string) $serial];
    }

    public static function build(array $sheets): string
    {
        $directory = sys_get_temp_dir() . '/reporting-xlsx-' . bin2hex(random_bytes(12));
        if (!@mkdir($directory, 0700)) {
            throw new RuntimeException('Could not create a private workbook directory.');
        }

        $path = $directory . '/workbook.zip';
        try {
            $zip = new PharData($path, format: Phar::ZIP);
            foreach (self::packageParts($sheets) as $name => $part) {
                $zip->addFromString($name, $part);
            }
            unset($zip);

            $content = @file_get_contents($path);
            if ($content === false || $content === '') {
                throw new RuntimeException('Could not read the completed workbook.');
            }
            return $content;
        } finally {
            unset($zip);
            if (is_file($path)) {
                unlink($path);
            }
            rmdir($directory);
        }
    }

    /** @return iterable<string, string> */
    private static function packageParts(array $sheets): iterable
    {
        $book = self::start('workbook', self::SHEET_NS);
        $book->writeAttribute('xmlns:r', self::OFFICE_REL);
        $book->startElement('sheets');
        $types = self::start('Types', self::TYPES_NS);
        self::element($types, 'Default', ['Extension' => 'rels', 'ContentType' => 'application/vnd.openxmlformats-package.relationships+xml']);
        self::element($types, 'Default', ['Extension' => 'xml', 'ContentType' => 'application/xml']);
        self::override($types, 'xl/workbook.xml', 'sheet.main');
        self::override($types, 'xl/styles.xml', 'styles');
        $relationships = self::start('Relationships', self::PACKAGE_REL);
        self::relationship($relationships, 'styles', 'styles', 'styles.xml');

        $index = 0;
        foreach ($sheets as $name => $rows) {
            $index++;
            $file = 'worksheets/sheet' . $index . '.xml';
            $id = 'sheet' . $index;
            self::element($book, 'sheet', ['name' => $name, 'sheetId' => (string) $index, 'r:id' => $id]);
            self::relationship($relationships, $id, 'worksheet', $file);
            self::override($types, 'xl/' . $file, 'worksheet');
            yield 'xl/' . $file => self::worksheet($rows);
        }

        $root = self::start('Relationships', self::PACKAGE_REL);
        self::relationship($root, 'book', 'officeDocument', 'xl/workbook.xml');
        yield '_rels/.rels' => self::finish($root);
        yield 'xl/_rels/workbook.xml.rels' => self::finish($relationships);
        yield 'xl/workbook.xml' => self::finish($book);
        yield '[Content_Types].xml' => self::finish($types);
        yield 'xl/styles.xml' => self::styles();
    }

    private static function worksheet(array $rows): string
    {
        $writer = self::start('worksheet', self::SHEET_NS);
        $writer->startElement('sheetData');
        foreach ($rows as $index => $cells) {
            $row = $index + 1;
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $row);
            foreach ($cells as $column => $cell) {
                if ($cell !== null) {
                    self::cell($writer, chr(65 + $column) . $row, $cell);
                }
            }
            $writer->endElement();
        }
        return self::finish($writer);
    }

    private static function cell(XMLWriter $writer, string $coordinate, array|string|int $cell): void
    {
        $writer->startElement('c');
        $writer->writeAttribute('r', $coordinate);
        if (is_string($cell)) {
            $writer->writeAttribute('t', 'inlineStr');
            $writer->startElement('is');
            $writer->startElement('t');
            $writer->writeAttribute('xml:space', 'preserve');
            $writer->text($cell);
            $writer->endElement();
            $writer->endElement();
        } else {
            if (is_array($cell)) {
                $writer->writeAttribute('s', $cell['style']);
            }
            $writer->writeElement('v', is_array($cell) ? $cell['value'] : (string) $cell);
        }
        $writer->endElement();
    }

    private static function start(string $element, string $namespace): XMLWriter
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElementNS(null, $element, $namespace);
        return $writer;
    }

    private static function finish(XMLWriter $writer): string
    {
        $writer->endDocument();
        return $writer->outputMemory();
    }

    private static function element(XMLWriter $writer, string $name, array $attributes): void
    {
        $writer->startElement($name);
        foreach ($attributes as $key => $value) {
            $writer->writeAttribute($key, $value);
        }
        $writer->endElement();
    }

    private static function relationship(XMLWriter $writer, string $id, string $kind, string $target): void
    {
        self::element($writer, 'Relationship', ['Id' => $id, 'Type' => self::OFFICE_REL . '/' . $kind, 'Target' => $target]);
    }

    private static function override(XMLWriter $writer, string $path, string $type): void
    {
        self::element($writer, 'Override', ['PartName' => '/' . $path, 'ContentType' => self::CONTENT_PREFIX . $type . '+xml']);
    }

    private static function styles(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts>
  <fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>
  <fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="3">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
  </cellXfs>
  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;
    }
}
