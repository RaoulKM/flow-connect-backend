<?php

namespace App\Services\Auth;

use App\Support\Api;
use Illuminate\Support\Facades\Crypt;

class MfaService
{
    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generate(): string
    {
        $b = random_bytes(20);
        $bits = '';
        foreach (str_split($b) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }$s = '';
        foreach (str_split($bits, 5) as $part) {
            $s .= self::ALPHABET[bindec($part)];
        }

        return $s;
    }

    private function binary(string $s): string
    {
        $bits = '';
        foreach (str_split($s) as $char) {
            $i = strpos(self::ALPHABET, $char);
            if ($i === false) {
                Api::fail('mfa_invalid', 401);
            }$bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($x) => chr(bindec($x)), str_split($bits, 8)));
    }

    public function verify(string $secret, ?string $otp): bool
    {
        if (! $otp || ! preg_match('/^[0-9]{6}$/', $otp)) {
            return false;
        }
        for ($offset = -1; $offset <= 1; $offset++) {
            $counter = intdiv(time(), 30) + $offset;
            $hash = hash_hmac('sha1', pack('N2', 0, $counter), $this->binary($secret), true);
            $pos = ord($hash[19]) & 15;
            $n = unpack('N', substr($hash, $pos, 4))[1] & 0x7FFFFFFF;
            if (hash_equals(str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT), $otp)) {
                return true;
            }
        }

        return false;
    }

    public function require(object $actor, ?string $otp): void
    {
        if ($actor->mfa_enabled && ! $this->verify(Crypt::decryptString($actor->mfa_secret), $otp)) {
            Api::fail('mfa_required', 401);
        }
    }
}
