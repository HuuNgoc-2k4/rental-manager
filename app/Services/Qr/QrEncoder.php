<?php

namespace App\Services\Qr;

use App\Exceptions\BusinessException;

/**
 * Bộ mã hóa QR tối giản, tự viết để không thêm package: chế độ byte, mức sửa lỗi M, phiên bản 1-10 (tối đa 213 byte).
 * Đủ cho chuỗi VietQR (~140 byte). Cần nhiều hơn thì thay bằng thư viện QR đầy đủ.
 */
class QrEncoder
{
    /** Mặt nạ thử lần lượt, chọn mặt nạ ít điểm phạt nhất. */
    private const MASK_COUNT = 8;

    /** Đa thức sinh GF(256) và đa thức BCH của thông tin định dạng / phiên bản. */
    private const GF_POLYNOMIAL = 0x11D;

    private const FORMAT_POLYNOMIAL = 0x537;

    private const FORMAT_XOR = 0x5412;

    private const VERSION_POLYNOMIAL = 0x1F25;

    /** Mức sửa lỗi M có mã định dạng 00. */
    private const ECC_M_BITS = 0;

    /** Byte đệm xen kẽ theo chuẩn khi thiếu dữ liệu. */
    private const PAD_BYTES = [0xEC, 0x11];

    /** Phiên bản => [số byte sửa lỗi mỗi khối, [[số khối, số byte dữ liệu mỗi khối], ...]] (mức M). */
    private const BLOCKS = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]]
    ];

    /** Tọa độ tâm mẫu căn chỉnh theo phiên bản. */
    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]
    ];

    /**
     * Ma trận module (1 = tối) của chuỗi, chưa gồm viền trắng.
     *
     * @param string $data
     * @return array<int, array<int, int>>
     *
     * @throws BusinessException khi chuỗi dài quá phiên bản hỗ trợ
     */
    public static function matrix(string $data): array
    {
        $version = self::pickVersion(strlen($data));
        $codewords = self::interleave(self::dataCodewords($data, $version), $version);
        $size = 17 + 4 * $version;

        [$modules, $isFunction] = self::baseMatrix($version, $size);
        self::placeData($modules, $isFunction, $codewords, $size);

        $best = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < self::MASK_COUNT; $mask++) {
            $candidate = self::applyMask($modules, $isFunction, $mask, $size);
            self::drawFormat($candidate, $mask, $size);
            $penalty = self::penalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Ảnh PNG (data URI) của mã QR: viền trắng 4 module, mỗi module `$scale` điểm ảnh.
     *
     * @param string $data
     * @param int $scale
     * @return string
     */
    public static function pngDataUri(string $data, int $scale = 8): string
    {
        $matrix = self::matrix($data);
        $quiet = 4;
        $pixels = (count($matrix) + 2 * $quiet) * $scale;

        $image = imagecreate($pixels, $pixels);
        imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        foreach ($matrix as $row => $line) {
            foreach ($line as $col => $dark) {
                if ($dark) {
                    $x = ($col + $quiet) * $scale;
                    $y = ($row + $quiet) * $scale;
                    imagefilledrectangle($image, $x, $y, $x + $scale - 1, $y + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * @param int $length số byte dữ liệu
     * @return int
     *
     * @throws BusinessException
     */
    private static function pickVersion(int $length): int
    {
        foreach (self::BLOCKS as $version => $_) {
            // 4 bit chế độ + 8 hoặc 16 bit độ dài + dữ liệu phải vừa số byte dữ liệu của phiên bản
            $lengthBits = $version <= 9 ? 8 : 16;
            if (4 + $lengthBits + 8 * $length <= 8 * self::dataCapacity($version)) {
                return $version;
            }
        }

        throw new BusinessException('Nội dung mã QR quá dài.', 'qr_too_long');
    }

    /**
     * @param int $version
     * @return int tổng số byte dữ liệu (chưa tính sửa lỗi)
     */
    private static function dataCapacity(int $version): int
    {
        return array_sum(array_map(fn (array $group) => $group[0] * $group[1], self::BLOCKS[$version][1]));
    }

    /**
     * Chuỗi bit dữ liệu đã đệm thành các byte đủ dung lượng.
     *
     * @param string $data
     * @param int $version
     * @return array<int, int>
     */
    private static function dataCodewords(string $data, int $version): array
    {
        $bits = '0100'.str_pad(decbin(strlen($data)), $version <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $capacityBits = 8 * self::dataCapacity($version);
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $codewords = array_map('bindec', str_split($bits, 8));
        for ($i = 0; count($codewords) < self::dataCapacity($version); $i++) {
            $codewords[] = self::PAD_BYTES[$i % 2];
        }

        return $codewords;
    }

    /**
     * Chia khối, tính byte sửa lỗi Reed-Solomon rồi xen kẽ theo chuẩn.
     *
     * @param array<int, int> $codewords
     * @param int $version
     * @return array<int, int>
     */
    private static function interleave(array $codewords, int $version): array
    {
        [$ecPerBlock, $groups] = self::BLOCKS[$version];
        $blocks = [];
        $offset = 0;
        foreach ($groups as [$count, $perBlock]) {
            for ($i = 0; $i < $count; $i++) {
                $blocks[] = array_slice($codewords, $offset, $perBlock);
                $offset += $perBlock;
            }
        }

        $divisor = self::reedSolomonDivisor($ecPerBlock);
        $ecBlocks = array_map(fn (array $block) => self::reedSolomonRemainder($block, $divisor), $blocks);

        $result = [];
        for ($i = 0; $i < max(array_map('count', $blocks)); $i++) {
            foreach ($blocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $block) {
                $result[] = $block[$i];
            }
        }

        return $result;
    }

    /**
     * @param int $degree
     * @return array<int, int> hệ số đa thức sinh (bỏ hệ số bậc cao nhất = 1)
     */
    private static function reedSolomonDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 2);
        }

        return $result;
    }

    /**
     * @param array<int, int> $data
     * @param array<int, int> $divisor
     * @return array<int, int>
     */
    private static function reedSolomonRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }

        return $result;
    }

    /**
     * Nhân trong GF(256) (Russian peasant).
     *
     * @param int $x
     * @param int $y
     * @return int
     */
    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * self::GF_POLYNOMIAL);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    /**
     * Ma trận chỉ có mẫu chức năng (định vị, căn chỉnh, đồng bộ, vùng dành cho định dạng / phiên bản).
     *
     * @param int $version
     * @param int $size
     * @return array{0: array<int, array<int, int>>, 1: array<int, array<int, bool>>} [module, đánh dấu module chức năng]
     */
    private static function baseMatrix(int $version, int $size): array
    {
        $modules = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));
        $set = function (int $row, int $col, int $value) use (&$modules, &$isFunction) {
            $modules[$row][$col] = $value;
            $isFunction[$row][$col] = true;
        };

        for ($i = 8; $i < $size - 8; $i++) {
            $set(6, $i, $i % 2 === 0 ? 1 : 0);
            $set($i, 6, $i % 2 === 0 ? 1 : 0);
        }

        foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$top, $left]) {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $row = $top + $dr;
                    $col = $left + $dc;
                    if ($row < 0 || $col < 0 || $row >= $size || $col >= $size) {
                        continue;
                    }
                    $inside = $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6;
                    $dark = $inside && ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4));
                    $set($row, $col, $dark ? 1 : 0);
                }
            }
        }

        $centers = self::ALIGNMENT[$version];
        $last = count($centers) - 1;
        foreach ($centers as $i => $centerRow) {
            foreach ($centers as $j => $centerCol) {
                // Ba góc trùng mẫu định vị thì bỏ
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $set($centerRow + $dr, $centerCol + $dc, max(abs($dr), abs($dc)) !== 1 ? 1 : 0);
                    }
                }
            }
        }

        // Vùng định dạng (ghi thật ở drawFormat) + module tối cố định
        for ($i = 0; $i < 9; $i++) {
            $isFunction[8][$i] = true;
            $isFunction[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunction[8][$size - 1 - $i] = true;
            $isFunction[$size - 1 - $i][8] = true;
        }
        $set($size - 8, 8, 1);

        if ($version >= 7) {
            $remainder = $version;
            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * self::VERSION_POLYNOMIAL);
            }
            $bits = ($version << 12) | $remainder;
            for ($i = 0; $i < 18; $i++) {
                $bit = ($bits >> $i) & 1;
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $set($b, $a, $bit);
                $set($a, $b, $bit);
            }
        }

        return [$modules, $isFunction];
    }

    /**
     * Rải bit dữ liệu theo đường zigzag từ góc dưới phải.
     *
     * @param array<int, array<int, int>> $modules
     * @param array<int, array<int, bool>> $isFunction
     * @param array<int, int> $codewords
     * @param int $size
     * @return void
     */
    private static function placeData(array &$modules, array $isFunction, array $codewords, int $size): void
    {
        $totalBits = count($codewords) * 8;
        $bitIndex = 0;
        $upward = true;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($i = 0; $i < $size; $i++) {
                $row = $upward ? $size - 1 - $i : $i;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if ($isFunction[$row][$c]) {
                        continue;
                    }
                    $modules[$row][$c] = $bitIndex < $totalBits ? ($codewords[$bitIndex >> 3] >> (7 - ($bitIndex & 7))) & 1 : 0;
                    $bitIndex++;
                }
            }
            $upward = !$upward;
        }
    }

    /**
     * @param array<int, array<int, int>> $modules
     * @param array<int, array<int, bool>> $isFunction
     * @param int $mask
     * @param int $size
     * @return array<int, array<int, int>>
     */
    private static function applyMask(array $modules, array $isFunction, int $mask, int $size): array
    {
        for ($row = 0; $row < $size; $row++) {
            for ($col = 0; $col < $size; $col++) {
                if (!$isFunction[$row][$col] && self::maskApplies($mask, $row, $col)) {
                    $modules[$row][$col] ^= 1;
                }
            }
        }

        return $modules;
    }

    /**
     * @param int $mask
     * @param int $row
     * @param int $col
     * @return bool
     */
    private static function maskApplies(int $mask, int $row, int $col): bool
    {
        return match ($mask) {
            0 => ($row + $col) % 2 === 0,
            1 => $row % 2 === 0,
            2 => $col % 3 === 0,
            3 => ($row + $col) % 3 === 0,
            4 => (intdiv($row, 2) + intdiv($col, 3)) % 2 === 0,
            5 => $row * $col % 2 + $row * $col % 3 === 0,
            6 => ($row * $col % 2 + $row * $col % 3) % 2 === 0,
            default => (($row + $col) % 2 + $row * $col % 3) % 2 === 0
        };
    }

    /**
     * Ghi 15 bit thông tin định dạng (mức sửa lỗi + mặt nạ) vào hai vị trí.
     *
     * @param array<int, array<int, int>> $modules
     * @param int $mask
     * @param int $size
     * @return void
     */
    private static function drawFormat(array &$modules, int $mask, int $size): void
    {
        $data = (self::ECC_M_BITS << 3) | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * self::FORMAT_POLYNOMIAL);
        }
        $bits = (($data << 10) | $remainder) ^ self::FORMAT_XOR;
        $bit = fn (int $i) => ($bits >> $i) & 1;

        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = $bit($i);
        }
        $modules[7][8] = $bit(6);
        $modules[8][8] = $bit(7);
        $modules[8][7] = $bit(8);
        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = $bit($i);
        }
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = $bit($i);
        }
        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = $bit($i);
        }
    }

    /**
     * Điểm phạt theo 4 quy tắc của chuẩn QR (dải cùng màu, khối 2x2, mẫu giống định vị, tỷ lệ tối).
     *
     * @param array<int, array<int, int>> $modules
     * @param int $size
     * @return int
     */
    private static function penalty(array $modules, int $size): int
    {
        $score = 0;
        $dark = 0;
        $columns = [];
        foreach ($modules as $row) {
            $score += self::linePenalty($row);
            $dark += array_sum($row);
        }
        for ($col = 0; $col < $size; $col++) {
            $columns = array_column($modules, $col);
            $score += self::linePenalty($columns);
        }

        for ($row = 0; $row < $size - 1; $row++) {
            for ($col = 0; $col < $size - 1; $col++) {
                $value = $modules[$row][$col];
                if ($value === $modules[$row][$col + 1] && $value === $modules[$row + 1][$col] && $value === $modules[$row + 1][$col + 1]) {
                    $score += 3;
                }
            }
        }

        $total = $size * $size;
        $score += (int) (ceil(abs($dark * 20 - $total * 10) / $total) - 1) * 10;

        return $score;
    }

    /**
     * Điểm phạt dải cùng màu (≥5) và mẫu 1:1:3:1:1 trong một hàng / cột.
     *
     * @param array<int, int> $line
     * @return int
     */
    private static function linePenalty(array $line): int
    {
        $score = 0;
        $run = 1;
        $count = count($line);
        for ($i = 1; $i < $count; $i++) {
            if ($line[$i] === $line[$i - 1]) {
                $run++;

                continue;
            }
            $score += $run >= 5 ? 3 + $run - 5 : 0;
            $run = 1;
        }
        $score += $run >= 5 ? 3 + $run - 5 : 0;

        $text = implode('', $line);
        foreach (['10111010000', '00001011101'] as $pattern) {
            $offset = 0;
            while (($found = strpos($text, $pattern, $offset)) !== false) {
                $score += 40;
                $offset = $found + 1;
            }
        }

        return $score;
    }
}
