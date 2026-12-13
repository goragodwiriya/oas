<?php
namespace Kotchasan;

/**
 * Kotchasan Xlsx Class
 *
 * Writes and reads real Office Open XML workbooks (.xlsx) with ZipArchive.
 * One worksheet, no shared strings on write (text is stored inline), a bold
 * header row, column widths from the content. Numbers (int/float) become
 * number cells that a spreadsheet can sum; strings stay text, so a code such as
 * "00123" keeps its zeros. Text is never a formula, so no CSV-style escaping.
 *
 * @package Kotchasan
 */
class Xlsx
{
    /**
     * Largest XML part read() accepts after decompression (bytes)
     */
    const MAX_PART_SIZE = 104857600;

    /**
     * Sends a workbook as a download and ends the script.
     *
     * @param string             $file   File name without extension
     * @param array              $header Header cells, or ['rows' => [[...], [...]]] for several header rows
     * @param array|\Traversable $datas  Data rows (arrays or objects)
     * @param string             $sheet  Worksheet name
     *
     * @throws \RuntimeException When headers were already sent or ZipArchive is missing
     *
     * @return void
     */
    public static function send($file, $header, $datas, $sheet = 'Sheet1')
    {
        $content = self::create($header, $datas, $sheet);
        while (ob_get_level()) {
            ob_end_clean();
        }
        if (headers_sent($filename, $line)) {
            throw new \RuntimeException('Headers already sent in '.basename((string) $filename).' on line '.$line);
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: '.\Kotchasan\Http\Response::contentDisposition($file.'.xlsx'));
        header('Content-Length: '.strlen($content));
        header('Cache-Control: max-age=0');
        header('Pragma: public');
        echo $content;
        exit;
    }

    /**
     * Builds a workbook and returns its bytes.
     *
     * @param array              $header Header cells, or ['rows' => [[...], [...]]]
     * @param array|\Traversable $datas  Data rows (arrays or objects)
     * @param string             $sheet  Worksheet name (31 characters at most, no []:*?/\)
     *
     * @throws \RuntimeException When ZipArchive is missing or the file cannot be written
     *
     * @return string
     */
    public static function create($header, $datas, $sheet = 'Sheet1')
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Kotchasan\Xlsx needs the zip extension (ZipArchive)');
        }
        if (!is_array($datas) && !($datas instanceof \Traversable)) {
            throw new \InvalidArgumentException('Data must be an array or traversable');
        }
        $headerRows = isset($header['rows']) && is_array($header['rows']) ? array_values($header['rows']) : (empty($header) ? [] : [array_values((array) $header)]);
        $widths = [];
        $xml = '';
        $r = 0;
        foreach ($headerRows as $row) {
            $xml .= self::row(++$r, (array) $row, 1, $widths);
        }
        foreach ($datas as $row) {
            $xml .= self::row(++$r, array_values((array) $row), 0, $widths);
        }
        $cols = '';
        foreach ($widths as $index => $width) {
            $cols .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.min(60, max(8, $width + 2)).'" customWidth="1"/>';
        }
        $name = trim(mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', (string) $sheet), 0, 31));
        $name = $name === '' ? 'Sheet1' : $name;

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .(count($headerRows) > 0 ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.count($headerRows).'" topLeftCell="A'.(count($headerRows) + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '')
            .($cols === '' ? '' : '<cols>'.$cols.'</cols>')
            .'<sheetData>'.$xml.'</sheetData></worksheet>';
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="'.self::escape($name).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                .'</styleSheet>',
            'xl/worksheets/sheet1.xml' => $worksheet
        ];
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        if ($path === false || $zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create the workbook file');
        }
        foreach ($parts as $part => $content) {
            $zip->addFromString($part, $content);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /**
     * Reads the rows of one worksheet.
     *
     * Each row is a list of values from column A; empty cells in between are ''.
     * Number cells come back as int or float, text as string, TRUE/FALSE as bool.
     * A date in Excel is a number of days: turn it into Y-m-d with toDate().
     *
     * @param string $path  Path of the .xlsx file
     * @param int    $sheet Worksheet position, 0 = first
     *
     * @throws \RuntimeException When the file is not a workbook or the sheet does not exist
     *
     * @return array
     */
    public static function read($path, $sheet = 0)
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Kotchasan\Xlsx needs the zip extension (ZipArchive)');
        }
        $zip = new \ZipArchive();
        if (!is_file($path) || $zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('The file is not an Excel workbook (.xlsx)');
        }
        try {
            $workbook = self::xml($zip, 'xl/workbook.xml');
            $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');
            if (!$workbook || !$rels) {
                throw new \RuntimeException('The file is not an Excel workbook (.xlsx)');
            }
            $targets = [];
            foreach ($rels->Relationship as $rel) {
                $targets[(string) $rel['Id']] = (string) $rel['Target'];
            }
            $sheets = [];
            foreach ($workbook->sheets->sheet as $item) {
                $id = (string) $item->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $sheets[] = $targets[$id] ?? '';
            }
            if (empty($sheets[$sheet])) {
                throw new \RuntimeException('The workbook has no worksheet '.($sheet + 1));
            }
            $target = ltrim($sheets[$sheet], '/');
            $target = strpos($target, 'xl/') === 0 ? $target : 'xl/'.$target;
            $strings = [];
            $shared = self::xml($zip, 'xl/sharedStrings.xml');
            if ($shared) {
                foreach ($shared->si as $si) {
                    $strings[] = self::text($si);
                }
            }
            $data = self::xml($zip, $target);
            if (!$data) {
                throw new \RuntimeException('The workbook has no worksheet '.($sheet + 1));
            }
            $rows = [];
            foreach ($data->sheetData->row as $row) {
                $values = [];
                $next = 0;
                foreach ($row->c as $cell) {
                    $ref = (string) $cell['r'];
                    $index = $ref === '' ? $next : self::columnIndex($ref);
                    for ($i = count($values); $i < $index; $i++) {
                        $values[] = '';
                    }
                    $values[$index] = self::value($cell, $strings);
                    $next = $index + 1;
                }
                $number = (int) $row['r'];
                for ($i = count($rows) + 1; $number > 0 && $i < $number; $i++) {
                    // keep row positions: a blank row in the sheet is an empty array here
                    $rows[] = [];
                }
                $rows[] = $values;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Excel date number (days since 1899-12-30) to Y-m-d
     *
     * @param mixed $value
     *
     * @return string|null null when the value is not a number
     */
    public static function toDate($value)
    {
        if (!is_numeric($value)) {
            return null;
        }

        return gmdate('Y-m-d', (int) round(((float) $value - 25569) * 86400));
    }

    /**
     * Column position of a cell reference (A1 = 0, B7 = 1, AA3 = 26)
     *
     * @param string $ref
     *
     * @return int
     */
    public static function columnIndex($ref)
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $index = 0;
        for ($i = 0, $n = strlen($letters); $i < $n; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * Column letters of a position (0 = A, 26 = AA)
     *
     * @param int $index
     *
     * @return string
     */
    public static function columnName($index)
    {
        $name = '';
        for ($n = (int) $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /**
     * One <row> of the worksheet
     *
     * @param int   $r
     * @param array $cells
     * @param int   $style  0 = normal, 1 = bold
     * @param array $widths column widths seen so far (updated)
     *
     * @return string
     */
    private static function row($r, array $cells, $style, array &$widths)
    {
        $xml = '<row r="'.$r.'">';
        foreach (array_values($cells) as $index => $value) {
            if (is_array($value)) {
                $value = $value['value'] ?? '';
            }
            $ref = self::columnName($index).$r;
            $s = $style ? ' s="'.$style.'"' : '';
            if ($value === null || $value === '') {
                $length = 0;
            } elseif (is_bool($value)) {
                $xml .= '<c r="'.$ref.'" t="b"'.$s.'><v>'.($value ? 1 : 0).'</v></c>';
                $length = 5;
            } elseif ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                $text = is_float($value) ? rtrim(rtrim(sprintf('%.15F', $value), '0'), '.') : (string) $value;
                $xml .= '<c r="'.$ref.'"'.$s.'><v>'.$text.'</v></c>';
                $length = strlen($text) + 2;
            } else {
                $text = (string) $value;
                $xml .= '<c r="'.$ref.'" t="inlineStr"'.$s.'><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>';
                $length = mb_strlen($text);
            }
            $widths[$index] = max($widths[$index] ?? 0, $length);
        }

        return $xml.'</row>';
    }

    /**
     * Text for XML: escaped, without the control characters XML 1.0 forbids
     *
     * @param string $text
     *
     * @return string
     */
    private static function escape($text)
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $text);

        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * One XML part of the package, parsed without network or entity expansion
     *
     * @param \ZipArchive $zip
     * @param string      $name
     *
     * @return \SimpleXMLElement|null
     */
    private static function xml($zip, $name)
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_PART_SIZE) {
            throw new \RuntimeException('The workbook is too large to read');
        }
        $content = $zip->getFromName($name);
        if ($content === false || stripos($content, '<!DOCTYPE') !== false) {
            return null;
        }
        $xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);

        return $xml === false ? null : $xml;
    }

    /**
     * Text of a shared string or an inline string (plain or rich text runs)
     *
     * @param \SimpleXMLElement $node
     *
     * @return string
     */
    private static function text($node)
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * Value of a <c> cell
     *
     * @param \SimpleXMLElement $cell
     * @param array             $strings shared strings
     *
     * @return mixed
     */
    private static function value($cell, array $strings)
    {
        $type = (string) $cell['t'];
        if ($type === 'inlineStr') {
            return isset($cell->is) ? self::text($cell->is) : '';
        }
        $v = isset($cell->v) ? (string) $cell->v : '';
        switch ($type) {
            case 's':
                return $strings[(int) $v] ?? '';
            case 'b':
                return $v === '1';
            case 'str':
            case 'e':
                return $v;
        }
        if ($v === '' || !is_numeric($v)) {
            return $v;
        }

        return preg_match('/^-?\d+$/', $v) && abs((float) $v) < PHP_INT_MAX ? (int) $v : (float) $v;
    }
}
