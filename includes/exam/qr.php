<?php

class NxQr
{
    private const ECC_PER_BLOCK = [
        'L' => [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];
    private const NUM_BLOCKS = [
        'L' => [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];
    private const FORMAT_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    private $ver;
    private $size;
    private $ecl;
    private $mod = [];
    private $fn = [];

    /** @return bool[][] */
    public static function matrix($text, $ecl = 'M', $forceMask = -1)
    {
        $ecl = strtoupper($ecl);
        if (!isset(self::FORMAT_BITS[$ecl])) $ecl = 'M';
        $bytes = array_values(unpack('C*', (string)$text) ?: []);
        for ($v = 1; $v <= 40; $v++) {
            $capBits = self::numDataCodewords($v, $ecl) * 8;
            $need = 4 + ($v <= 9 ? 8 : 16) + count($bytes) * 8;
            if ($need <= $capBits) {
                $q = new self($v, $ecl);
                return $q->build($bytes, $forceMask);
            }
        }
        throw new InvalidArgumentException('QR: text too long');
    }

    private function __construct($ver, $ecl)
    {
        $this->ver = $ver;
        $this->ecl = $ecl;
        $this->size = $ver * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->mod = array_fill(0, $this->size, $row);
        $this->fn = array_fill(0, $this->size, $row);
    }

    private function build($bytes, $forceMask)
    {
        /* data bits */
        $bits = [];
        $put = function ($val, $len) use (&$bits) {
            for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1;
        };
        $put(4, 4);
        $put(count($bytes), $this->ver <= 9 ? 8 : 16);
        foreach ($bytes as $b) $put($b, 8);
        $cap = self::numDataCodewords($this->ver, $this->ecl) * 8;
        $put(0, min(4, $cap - count($bits)));
        $put(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) $put($pad, 8);
        $data = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $c = 0;
            for ($j = 0; $j < 8; $j++) $c = ($c << 1) | $bits[$i + $j];
            $data[] = $c;
        }

        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($data));

        if ($forceMask < 0) {
            $best = 0;
            $min = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $this->applyMask($m);
                $this->drawFormatBits($m);
                $p = $this->penalty();
                if ($p < $min) { $min = $p; $best = $m; }
                $this->applyMask($m);   // undo (xor)
            }
            $forceMask = $best;
        }
        $this->applyMask($forceMask);
        $this->drawFormatBits($forceMask);
        return $this->mod;
    }

    /* ---------- function patterns ---------- */
    private function setFn($x, $y, $dark)
    {
        $this->mod[$y][$x] = (bool)$dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns()
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFn(6, $i, $i % 2 == 0);
            $this->setFn($i, 6, $i % 2 == 0);
        }
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);
        $pos = $this->alignmentPositions();
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i == 0 && $j == 0) || ($i == 0 && $j == $n - 1) || ($i == $n - 1 && $j == 0)) continue;
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setFn($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) != 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);
        $this->drawVersion();
    }

    private function drawFinder($x, $y)
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size) {
                    $this->setFn($xx, $yy, $d != 2 && $d != 4);
                }
            }
        }
    }

    private function alignmentPositions()
    {
        if ($this->ver == 1) return [];
        $num = intdiv($this->ver, 7) + 2;
        $step = ($this->ver == 32) ? 26 : (int)ceil(($this->ver * 4 + 4) / ($num * 2 - 2)) * 2;
        $res = [6];
        for ($pos = $this->size - 7; count($res) < $num; $pos -= $step) array_splice($res, 1, 0, [$pos]);
        return $res;
    }

    private function drawFormatBits($mask)
    {
        $data = (self::FORMAT_BITS[$this->ecl] << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = function ($i) use ($bits) { return (($bits >> $i) & 1) != 0; };
        for ($i = 0; $i <= 5; $i++) $this->setFn(8, $i, $g($i));
        $this->setFn(8, 7, $g(6));
        $this->setFn(8, 8, $g(7));
        $this->setFn(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->setFn(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $this->setFn($this->size - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->setFn(8, $this->size - 15 + $i, $g($i));
        $this->setFn(8, $this->size - 8, true);
    }

    private function drawVersion()
    {
        if ($this->ver < 7) return;
        $rem = $this->ver;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $bits = ($this->ver << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) != 0;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFn($a, $b, $bit);
            $this->setFn($b, $a, $bit);
        }
    }

    /* ---------- codewords ---------- */
    private static function numRawDataModules($ver)
    {
        $r = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $n = intdiv($ver, 7) + 2;
            $r -= (25 * $n - 10) * $n - 55;
            if ($ver >= 7) $r -= 36;
        }
        return $r;
    }

    private static function numDataCodewords($ver, $ecl)
    {
        return intdiv(self::numRawDataModules($ver), 8) - self::ECC_PER_BLOCK[$ecl][$ver] * self::NUM_BLOCKS[$ecl][$ver];
    }

    private function addEccAndInterleave($data)
    {
        $numBlocks = self::NUM_BLOCKS[$this->ecl][$this->ver];
        $eccLen = self::ECC_PER_BLOCK[$this->ecl][$this->ver];
        $raw = intdiv(self::numRawDataModules($this->ver), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);
        $div = self::rsDivisor($eccLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $ecc = self::rsRemainder($dat, $div);
            if ($i < $numShort) $dat[] = 0;
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        $bl = count($blocks[0]);
        for ($i = 0; $i < $bl; $i++) {
            foreach ($blocks as $j => $b) {
                if ($i != $shortLen - $eccLen || $j >= $numShort) $out[] = $b[$i];
            }
        }
        return $out;
    }

    private static function gfMul($x, $y)
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function rsDivisor($deg)
    {
        $r = array_fill(0, $deg, 0);
        $r[$deg - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $deg; $i++) {
            for ($j = 0; $j < $deg; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $deg) $r[$j] ^= $r[$j + 1];
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }

    private static function rsRemainder($data, $div)
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $c) $r[$i] ^= self::gfMul($c, $f);
        }
        return $r;
    }

    private function drawCodewords($data)
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right == 6) $right = 5;
            for ($v = 0; $v < $this->size; $v++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $up = (($right + 1) & 2) == 0;
                    $y = $up ? $this->size - 1 - $v : $v;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) != 0;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask($m)
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                switch ($m) {
                    case 0: $inv = ($x + $y) % 2 == 0; break;
                    case 1: $inv = $y % 2 == 0; break;
                    case 2: $inv = $x % 3 == 0; break;
                    case 3: $inv = ($x + $y) % 3 == 0; break;
                    case 4: $inv = (intdiv($x, 3) + intdiv($y, 2)) % 2 == 0; break;
                    case 5: $inv = $x * $y % 2 + $x * $y % 3 == 0; break;
                    case 6: $inv = ($x * $y % 2 + $x * $y % 3) % 2 == 0; break;
                    default: $inv = (($x + $y) % 2 + $x * $y % 3) % 2 == 0;
                }
                if ($inv && !$this->fn[$y][$x]) $this->mod[$y][$x] = !$this->mod[$y][$x];
            }
        }
    }

    /* standard penalty score (lower is easier to scan) */
    private function penalty()
    {
        $s = $this->size;
        $m = $this->mod;
        $p = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) $lines[] = $m[$y];
        for ($x = 0; $x < $s; $x++) $lines[] = array_column($m, $x);
        foreach ($lines as $ln) {
            $run = 1;
            for ($i = 1; $i <= $s; $i++) {
                if ($i < $s && $ln[$i] === $ln[$i - 1]) { $run++; continue; }
                if ($run >= 5) $p += 3 + ($run - 5);
                $run = 1;
            }
            $str = '';
            foreach ($ln as $v) $str .= $v ? '1' : '0';
            $str = '0000' . $str . '0000';
            $p += 40 * (substr_count($str, '00001011101') + substr_count($str, '10111010000'));
        }
        for ($y = 0; $y < $s - 1; $y++) {
            for ($x = 0; $x < $s - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $p += 3;
            }
        }
        $dark = 0;
        foreach ($m as $row) foreach ($row as $v) if ($v) $dark++;
        $total = $s * $s;
        $k = (int)ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        return $p + max(0, $k) * 10;
    }
}
