<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Neo Feeder mengirim "05-09-2026" atau waktu UTC "2026-07-31T17:00:00.000Z" yang berarti 1 Agustus WIB. */
class TanggalFeeder
{
    public static function ubah(?string $tanggal): ?string
    {
        $tanggal = trim((string) $tanggal);
        if ($tanggal === '') {
            return null;
        }
        if (preg_match('/^\d{2}-\d{2}-\d{4}$/D', $tanggal)) {
            return CarbonImmutable::createFromFormat('!d-m-Y', $tanggal)->toDateString();
        }

        return CarbonImmutable::parse($tanggal, 'Asia/Jakarta')->setTimezone('Asia/Jakarta')->toDateString();
    }
}
