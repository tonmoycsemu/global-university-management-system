<?php

class NxPdf
{
    const W = 210.0;
    const H = 297.0;
    private const K = 72 / 25.4;   // points per mm

    private const WIDTHS = [
        'Helvetica' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,500,222,556,333,1000,556,556,333,1000,667,333,1000,500,611,500,500,222,222,333,333,350,556,1000,333,1000,500,333,944,500,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500],
        'Helvetica-Bold' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,500,278,556,500,1000,556,556,333,1000,667,333,1000,500,611,500,500,278,278,500,500,350,556,1000,333,1000,556,333,944,500,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556],
        'Helvetica-Oblique' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,500,222,556,333,1000,556,556,333,1000,667,333,1000,500,611,500,500,222,222,333,333,350,556,1000,333,1000,500,333,944,500,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500],
        'Times-Roman' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,250,333,408,500,500,833,778,180,333,333,500,564,250,333,250,278,500,500,500,500,500,500,500,500,500,500,278,278,564,564,564,444,921,722,667,667,722,611,556,722,722,333,389,722,611,889,722,722,556,722,667,556,611,722,722,944,722,722,611,333,278,333,469,500,333,444,500,444,500,444,333,500,500,278,278,500,278,778,500,500,500,500,333,389,278,500,500,722,500,500,444,480,200,480,541,761,500,500,333,500,444,1000,500,500,333,1000,556,333,889,500,611,500,500,333,333,444,444,350,500,1000,333,980,389,333,722,500,444,722,250,333,500,500,500,500,200,500,333,760,276,500,564,333,760,333,400,564,300,300,333,500,453,250,333,300,310,500,750,750,750,444,722,722,722,722,722,722,889,667,611,611,611,611,333,333,333,333,722,722,722,722,722,722,722,564,722,722,722,722,722,722,556,500,444,444,444,444,444,444,667,444,444,444,444,444,278,278,278,278,500,500,500,500,500,500,500,564,500,500,500,500,500,500,500,500],
        'Times-Bold' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,250,333,555,500,500,1000,833,278,333,333,500,570,250,333,250,278,500,500,500,500,500,500,500,500,500,500,333,333,570,570,570,500,930,722,667,722,722,667,611,778,778,389,500,778,667,944,722,778,611,778,722,556,667,722,722,1000,722,722,667,333,278,333,581,500,333,500,556,444,556,444,333,500,556,278,333,556,278,833,556,500,556,556,444,389,333,556,500,722,500,500,444,394,220,394,520,761,500,500,333,500,500,1000,500,500,333,1000,556,333,1000,500,667,500,500,333,333,500,500,350,500,1000,333,1000,389,333,722,500,444,722,250,333,500,500,500,500,220,500,333,747,300,500,570,333,747,333,400,570,300,300,333,556,540,250,333,300,330,500,750,750,750,500,722,722,722,722,722,722,1000,722,667,667,667,667,389,389,389,389,722,722,778,778,778,778,778,570,778,722,722,722,722,722,611,556,500,500,500,500,500,500,722,444,444,444,444,444,278,278,278,278,500,556,500,500,500,500,500,570,500,556,556,556,556,500,556,500],
        'Times-Italic' => [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,250,333,420,500,500,833,778,214,333,333,500,675,250,333,250,278,500,500,500,500,500,500,500,500,500,500,333,333,675,675,675,500,920,611,611,667,722,611,611,722,722,333,444,667,556,833,667,722,611,722,611,500,556,722,611,833,611,556,556,389,278,389,422,500,333,500,500,444,500,444,278,500,500,278,278,444,278,722,500,500,500,500,389,389,278,500,444,667,444,444,389,400,275,400,541,761,500,500,333,500,556,889,500,500,333,1000,500,333,944,500,556,500,500,333,333,556,556,350,500,889,333,980,389,333,667,500,389,556,250,389,500,500,500,500,275,500,333,760,276,500,675,333,760,333,400,675,300,300,333,500,523,250,333,300,310,500,750,750,750,500,611,611,611,611,611,611,889,667,611,611,611,611,333,333,333,333,722,667,722,722,722,722,722,675,722,722,722,722,722,556,611,500,500,500,500,500,500,500,667,444,444,444,444,444,278,278,278,278,500,500,500,500,500,500,500,675,500,500,500,500,500,444,500,444],
    ];
    private const FONTS = [
        'helvetica' => 'Helvetica', 'helveticaB' => 'Helvetica-Bold', 'helveticaI' => 'Helvetica-Oblique',
        'times' => 'Times-Roman', 'timesB' => 'Times-Bold', 'timesI' => 'Times-Italic',
    ];

    private $pages = [];
    private $cur = -1;
    private $font = 'Helvetica';
    private $size = 12;
    private $usedFonts = [];
    private $images = [];
    private $textColor = '0 g';
    private $title = '';

    public function setTitle($t) { $this->title = (string)$t; }

    public function addPage()
    {
        $this->pages[] = '';
        $this->cur = count($this->pages) - 1;
        $this->out('0.2 w');
        return $this;
    }

    private function out($s) { $this->pages[$this->cur] .= $s . "\n"; }
    private static function n($v) { return rtrim(rtrim(sprintf('%.3F', $v), '0'), '.'); }
    private static function enc($s)
    {
        $s = (string)$s;
        $r = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s) : false;
        if ($r === false && function_exists('mb_convert_encoding')) $r = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return $r === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $r;
    }
    private static function esc($s) { return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $s); }

    public function setFont($family = 'helvetica', $style = '', $size = 12)
    {
        $key = strtolower($family) . strtoupper($style);
        $this->font = self::FONTS[$key] ?? 'Helvetica';
        $this->size = (float)$size;
        $this->usedFonts[$this->font] = true;
        return $this;
    }

    private static function rgb($r, $g, $b) { return self::n($r / 255) . ' ' . self::n($g / 255) . ' ' . self::n($b / 255); }
    public function setTextColor($r, $g = null, $b = null) { $this->textColor = self::rgb($r, $g ?? $r, $b ?? $r) . ' rg'; return $this; }
    public function setFillColor($r, $g = null, $b = null) { $this->out(self::rgb($r, $g ?? $r, $b ?? $r) . ' rg'); return $this; }
    public function setDrawColor($r, $g = null, $b = null) { $this->out(self::rgb($r, $g ?? $r, $b ?? $r) . ' RG'); return $this; }
    public function setLineWidth($mm) { $this->out(self::n($mm * self::K) . ' w'); return $this; }

    /* width of a string in mm with the current font */
    public function width($s)
    {
        $s = self::enc($s);
        $w = 0;
        $tab = self::WIDTHS[$this->font];
        for ($i = 0, $l = strlen($s); $i < $l; $i++) $w += $tab[ord($s[$i])];
        return $w * $this->size / 1000 / self::K;
    }

    /* text with its baseline at y */
    public function text($x, $y, $s)
    {
        $this->usedFonts[$this->font] = true;
        $this->out('q ' . $this->textColor . ' BT /F' . $this->fontIndex($this->font) . ' ' . self::n($this->size) . ' Tf '
            . self::n($x * self::K) . ' ' . self::n((self::H - $y) * self::K) . ' Td (' . self::esc(self::enc($s)) . ') Tj ET Q');
        return $this;
    }
    public function textCenter($y, $s, $x0 = 0, $w = self::W) { return $this->text($x0 + ($w - $this->width($s)) / 2, $y, $s); }
    public function textRight($xRight, $y, $s) { return $this->text($xRight - $this->width($s), $y, $s); }

    /* word-wrapped paragraph; returns the y after the last line */
    public function paragraph($x, $y, $w, $lineH, $s, $align = 'L')
    {
        foreach (preg_split('/\r?\n/', (string)$s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->width($try) > $w) {
                    $align === 'C' ? $this->textCenter($y, $line, $x, $w) : $this->text($x, $y, $line);
                    $y += $lineH;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            if ($line !== '') {
                $align === 'C' ? $this->textCenter($y, $line, $x, $w) : $this->text($x, $y, $line);
            }
            $y += $lineH;
        }
        return $y;
    }

    public function rect($x, $y, $w, $h, $style = 'S')
    {
        $op = ['S' => 'S', 'F' => 'f', 'FD' => 'B', 'DF' => 'B'][strtoupper($style)] ?? 'S';
        $this->out(self::n($x * self::K) . ' ' . self::n((self::H - $y - $h) * self::K) . ' ' . self::n($w * self::K) . ' ' . self::n($h * self::K) . ' re ' . $op);
        return $this;
    }

    public function line($x1, $y1, $x2, $y2)
    {
        $this->out(self::n($x1 * self::K) . ' ' . self::n((self::H - $y1) * self::K) . ' m ' . self::n($x2 * self::K) . ' ' . self::n((self::H - $y2) * self::K) . ' l S');
        return $this;
    }

    /* JPEG or PNG file -> image at x,y (top-left) with width w (height keeps the ratio when h = 0).
       PNG transparency is kept. Other formats (WebP, SVG, GIF) are skipped. */
    public function image($file, $x, $y, $w, $h = 0)
    {
        $info = @getimagesize($file);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) return $this;
        $key = realpath($file);
        if (!isset($this->images[$key])) {
            if ($info[2] === IMAGETYPE_JPEG) {
                $cs = ($info['channels'] ?? 3) == 1 ? '/DeviceGray' : (($info['channels'] ?? 3) == 4 ? '/DeviceCMYK' : '/DeviceRGB');
                $im = ['w' => $info[0], 'h' => $info[1], 'cs' => $cs, 'bpc' => 8, 'filter' => '/DCTDecode', 'parms' => '', 'data' => file_get_contents($file), 'smask' => null];
            } else {
                $im = self::loadPng($file);
                if (!$im) return $this;
            }
            $im['i'] = count($this->images) + 1;
            $this->images[$key] = $im;
        }
        $im = $this->images[$key];
        if ($h <= 0) $h = $w * $im['h'] / $im['w'];
        $this->out('q ' . self::n($w * self::K) . ' 0 0 ' . self::n($h * self::K) . ' ' . self::n($x * self::K) . ' ' . self::n((self::H - $y - $h) * self::K) . ' cm /I' . $im['i'] . ' Do Q');
        return $this;
    }

    /* QR matrix (from NxQr::matrix) as a square of side $size mm */
    public function qr($matrix, $x, $y, $size)
    {
        $n = count($matrix);
        if (!$n) return $this;
        $m = $size / $n;
        $this->out('q 0 g');
        foreach ($matrix as $r => $row) {
            $c = 0;
            while ($c < $n) {
                if (!$row[$c]) { $c++; continue; }
                $start = $c;
                while ($c < $n && $row[$c]) $c++;
                $this->out(self::n(($x + $start * $m) * self::K) . ' ' . self::n((self::H - $y - ($r + 1) * $m) * self::K) . ' '
                    . self::n(($c - $start) * $m * self::K + 0.05) . ' ' . self::n($m * self::K + 0.05) . ' re f');
            }
        }
        $this->out('Q');
        return $this;
    }

    /* size of an image file in pixels: [w, h], or null */
    public static function imageSize($file)
    {
        $info = @getimagesize($file);
        return $info ? [(int)$info[0], (int)$info[1]] : null;
    }

    /* ---------- PNG reader (needs only zlib, no GD) ---------- */
    private static function loadPng($file)
    {
        $f = @file_get_contents($file);
        if ($f === false || substr($f, 0, 8) !== "\x89PNG\r\n\x1a\n") return null;
        $pos = 8;
        $len = strlen($f);
        $ihdr = null; $plte = ''; $trns = ''; $idat = '';
        while ($pos + 8 <= $len) {
            $n = unpack('N', substr($f, $pos, 4))[1];
            $type = substr($f, $pos + 4, 4);
            $data = substr($f, $pos + 8, $n);
            $pos += 12 + $n;
            if ($type === 'IHDR') $ihdr = unpack('Nw/Nh/Cbpc/Cct/Ccomp/Cfilter/Cinter', $data);
            elseif ($type === 'PLTE') $plte = $data;
            elseif ($type === 'tRNS') $trns = $data;
            elseif ($type === 'IDAT') $idat .= $data;
            elseif ($type === 'IEND') break;
        }
        if (!$ihdr || $idat === '' || $ihdr['inter'] !== 0 || $ihdr['comp'] !== 0) return null;
        $w = $ihdr['w']; $h = $ihdr['h']; $bpc = $ihdr['bpc']; $ct = $ihdr['ct'];
        if ($bpc > 8) return null;
        $colors = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$ct] ?? 0;
        if (!$colors) return null;

        /* no transparency: the PNG data can be used as it is */
        if ($ct === 0 || $ct === 2 || ($ct === 3 && $trns === '')) {
            if ($ct === 3) {
                if ($plte === '') return null;
                $cs = '[/Indexed /DeviceRGB ' . (strlen($plte) / 3 - 1) . ' <' . bin2hex($plte) . '>]';
            } else {
                $cs = $ct === 0 ? '/DeviceGray' : '/DeviceRGB';
            }
            return ['w' => $w, 'h' => $h, 'cs' => $cs, 'bpc' => $bpc, 'filter' => '/FlateDecode',
                    'parms' => '/DecodeParms << /Predictor 15 /Colors ' . $colors . ' /BitsPerComponent ' . $bpc . ' /Columns ' . $w . ' >>',
                    'data' => $idat, 'smask' => null];
        }

        /* with transparency: split colour and alpha (8 bits per channel only) */
        if ($bpc !== 8 || !function_exists('gzuncompress')) return null;
        $raw = @gzuncompress($idat);
        if ($raw === false) return null;
        $bpp = $colors;
        $stride = $w * $bpp;
        if (strlen($raw) < $h * ($stride + 1)) return null;
        $color = ''; $alpha = '';
        $prev = str_repeat("\0", $stride);
        for ($r = 0; $r < $h; $r++) {
            $ft = ord($raw[$r * ($stride + 1)]);
            $line = substr($raw, $r * ($stride + 1) + 1, $stride);
            if ($ft !== 0) {
                $out = '';
                for ($i = 0; $i < $stride; $i++) {
                    $a = $i >= $bpp ? ord($out[$i - $bpp]) : 0;
                    $b = ord($prev[$i]);
                    $c = $i >= $bpp ? ord($prev[$i - $bpp]) : 0;
                    $x = ord($line[$i]);
                    if ($ft === 1) $v = $x + $a;
                    elseif ($ft === 2) $v = $x + $b;
                    elseif ($ft === 3) $v = $x + (($a + $b) >> 1);
                    else {
                        $p = $a + $b - $c; $pa = abs($p - $a); $pb = abs($p - $b); $pc = abs($p - $c);
                        $v = $x + (($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c));
                    }
                    $out .= chr($v & 0xFF);
                }
                $line = $out;
            }
            $prev = $line;
            if ($ct === 6) {
                for ($i = 0; $i < $stride; $i += 4) { $color .= substr($line, $i, 3); $alpha .= $line[$i + 3]; }
            } elseif ($ct === 4) {
                for ($i = 0; $i < $stride; $i += 2) { $color .= $line[$i]; $alpha .= $line[$i + 1]; }
            } else {   /* palette with tRNS */
                for ($i = 0; $i < $stride; $i++) {
                    $k = ord($line[$i]);
                    $color .= substr($plte, $k * 3, 3);
                    $alpha .= $k < strlen($trns) ? $trns[$k] : "\xFF";
                }
            }
        }
        $cs = $ct === 4 ? '/DeviceGray' : '/DeviceRGB';
        return ['w' => $w, 'h' => $h, 'cs' => $cs, 'bpc' => 8, 'filter' => '/FlateDecode', 'parms' => '',
                'data' => gzcompress($color), 'smask' => gzcompress($alpha)];
    }

    private function fontIndex($name) { return array_search($name, array_values(self::FONTS), true) + 1; }

    /* the finished PDF as a string */
    public function output()
    {
        $objs = [];
        $add = function ($body) use (&$objs) { $objs[] = $body; return count($objs); };
        $catalog = $add(null);
        $pagesId = $add(null);
        $fontRefs = '';
        foreach (array_values(self::FONTS) as $i => $name) {
            if (empty($this->usedFonts[$name])) continue;
            $id = $add('<< /Type /Font /Subtype /Type1 /BaseFont /' . $name . ' /Encoding /WinAnsiEncoding >>');
            $fontRefs .= '/F' . ($i + 1) . ' ' . $id . ' 0 R ';
        }
        $imgRefs = '';
        foreach ($this->images as $im) {
            $smask = '';
            if ($im['smask'] !== null) {
                $sid = $add(['<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h']
                    . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($im['smask']) . ' >>', $im['smask']]);
                $smask = ' /SMask ' . $sid . ' 0 R';
            }
            $id = $add(['<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace ' . $im['cs']
                . ' /BitsPerComponent ' . $im['bpc'] . ' /Filter ' . $im['filter'] . ($im['parms'] !== '' ? ' ' . $im['parms'] : '') . $smask
                . ' /Length ' . strlen($im['data']) . ' >>', $im['data']]);
            $imgRefs .= '/I' . $im['i'] . ' ' . $id . ' 0 R ';
        }
        $res = '<< /Font << ' . $fontRefs . '>> /XObject << ' . $imgRefs . '>> >>';
        $kids = [];
        foreach ($this->pages as $content) {
            $filter = '';
            if (function_exists('gzcompress')) { $content = gzcompress($content); $filter = ' /Filter /FlateDecode'; }
            $cid = $add(['<< /Length ' . strlen($content) . $filter . ' >>', $content]);
            $kids[] = $add('<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 ' . self::n(self::W * self::K) . ' ' . self::n(self::H * self::K) . '] /Resources ' . $res . ' /Contents ' . $cid . ' 0 R >>');
        }
        $objs[$catalog - 1] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
        $objs[$pagesId - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(function ($k) { return $k . ' 0 R'; }, $kids)) . '] /Count ' . count($kids) . ' >>';
        $info = $add('<< /Producer (Nexora) /Title (' . self::esc(self::enc($this->title)) . ') /CreationDate (D:' . date('YmdHis') . ') >>');

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . (is_array($o) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o) . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root " . $catalog . " 0 R /Info " . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }
}
