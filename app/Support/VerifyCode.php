<?php

namespace App\Support;

/**
 * رمز التحقق من الفاتورة: 12 رقماً. يُشتق من client_uuid حتى يطابق الباركود المطبوع من الجهاز
 * بدون إنترنت ما يُحفظ لاحقاً على الخادم (الخوارزمية نفسها في resources/js/lib/verifyCode.js).
 */
final class VerifyCode
{
    public static function fromUuid(string $uuid): string
    {
        $rest = 0;
        foreach (str_split(str_replace('-', '', strtolower($uuid))) as $hex) {
            $rest = ($rest * 16 + hexdec($hex)) % 1_000_000_000_000;
        }

        return str_pad((string) $rest, 12, '0', STR_PAD_LEFT);
    }

    public static function random(): string
    {
        return str_pad((string) random_int(0, 999_999_999_999), 12, '0', STR_PAD_LEFT);
    }
}
