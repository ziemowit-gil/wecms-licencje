<?php

namespace App\Hub\Ksef;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Szyfrowanie wymagane przez KSeF: RSA-OAEP z SHA-256 (i MGF1-SHA-256) dla tokena i klucza sesji,
 * AES-256-CBC z PKCS#7 dla faktur. PHP 8.4 nie ma OAEP z SHA-256 w openssl_public_encrypt,
 * więc kodowanie OAEP (RFC 8017, 7.1.1) robimy tutaj, a RSA bez dopełnienia robi OpenSSL.
 */
final class Crypto
{
    public static function publicKeyFromDer(string $base64Der): OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($base64Der, 64, "\n")."-----END CERTIFICATE-----\n";
        $key = openssl_pkey_get_public($pem);
        if (! $key) {
            throw new RuntimeException('Nie można odczytać klucza publicznego KSeF.');
        }

        return $key;
    }

    public static function rsaOaepSha256(string $message, OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        $k = intdiv($details['bits'] + 7, 8);
        $hLen = 32;
        if (strlen($message) > $k - 2 * $hLen - 2) {
            throw new RuntimeException('Dane za długie do szyfrowania RSA-OAEP.');
        }
        $lHash = hash('sha256', '', true);
        $db = $lHash.str_repeat("\0", $k - strlen($message) - 2 * $hLen - 2)."\x01".$message;
        $seed = random_bytes($hLen);
        $maskedDb = $db ^ self::mgf1($seed, $k - $hLen - 1);
        $maskedSeed = $seed ^ self::mgf1($maskedDb, $hLen);
        $em = "\0".$maskedSeed.$maskedDb;

        if (! openssl_public_encrypt($em, $out, $key, OPENSSL_NO_PADDING)) {
            throw new RuntimeException('Szyfrowanie RSA nie powiodło się.');
        }

        return $out;
    }

    private static function mgf1(string $seed, int $length): string
    {
        $out = '';
        for ($i = 0; strlen($out) < $length; $i++) {
            $out .= hash('sha256', $seed.pack('N', $i), true);
        }

        return substr($out, 0, $length);
    }

    public static function aesEncrypt(string $data, string $key, string $iv): string
    {
        $out = openssl_encrypt($data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($out === false) {
            throw new RuntimeException('Szyfrowanie AES nie powiodło się.');
        }

        return $out;
    }

    public static function base64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
