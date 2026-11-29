<?php
require_once __DIR__ . '/config.php';

function totp_new_secret() {
    return totp_base32_encode(random_bytes(20));
}

function totp_base32_encode($bytes) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $length = strlen($bytes); $i < $length; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) $chunk = str_pad($chunk, 5, '0');
        $encoded .= $alphabet[bindec($chunk)];
    }
    return $encoded;
}

function totp_base32_decode($encoded) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $encoded = strtoupper(rtrim((string)$encoded, '='));
    $bits = '';
    for ($i = 0, $length = strlen($encoded); $i < $length; $i++) {
        $value = strpos($alphabet, $encoded[$i]);
        if ($value === false) throw new InvalidArgumentException('Invalid TOTP secret.');
        $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) $bytes .= chr(bindec($chunk));
    }
    return $bytes;
}

function totp_code($secret, $timestamp = null) {
    $timestamp = $timestamp === null ? time() : (int)$timestamp;
    $counter = (int)floor($timestamp / 30);
    $binaryCounter = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $binaryCounter, totp_base32_decode($secret), true);
    $offset = ord($hash[19]) & 0x0f;
    $value = ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff);
    return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify_code($secret, $code, $timestamp = null) {
    if (!preg_match('/^\d{6}$/', (string)$code)) return false;
    $timestamp = $timestamp === null ? time() : (int)$timestamp;
    $valid = false;
    for ($window = -1; $window <= 1; $window++) {
        $expected = totp_code($secret, $timestamp + ($window * 30));
        $valid = hash_equals($expected, (string)$code) || $valid;
    }
    return $valid;
}

function totp_encrypt_secret($secret) {
    $key = totp_encryption_key();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) throw new RuntimeException('The TOTP secret could not be encrypted.');
    return 'v1:' . base64_encode($iv . $tag . $ciphertext);
}

function totp_decrypt_secret($encrypted) {
    if (!is_string($encrypted) || strpos($encrypted, 'v1:') !== 0) {
        throw new RuntimeException('The stored TOTP secret has an unsupported format.');
    }
    $payload = base64_decode(substr($encrypted, 3), true);
    if ($payload === false || strlen($payload) < 29) throw new RuntimeException('The stored TOTP secret is invalid.');
    $secret = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', totp_encryption_key(), OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
    if ($secret === false) throw new RuntimeException('The stored TOTP secret could not be decrypted. Check the configured encryption key.');
    return $secret;
}

function totp_encryption_key() {
    if (preg_match('/^[a-f0-9]{64}$/i', TOTP_ENCRYPTION_KEY)) {
        $key = hex2bin(TOTP_ENCRYPTION_KEY);
    } elseif (strlen(TOTP_ENCRYPTION_KEY) >= 32) {
        $key = hash('sha256', TOTP_ENCRYPTION_KEY, true);
    } else {
        throw new RuntimeException('Set EQUIPTRACK_TOTP_ENCRYPTION_KEY to a secret of at least 32 characters before enabling 2FA.');
    }
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('The TOTP encryption key is invalid.');
    return $key;
}

function totp_provisioning_uri($secret) {
    return 'otpauth://totp/EquipTrack'
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode('EquipTrack');
}

function admin_backup_code_normalize($code) {
    $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$code));
    return preg_match('/^[A-F0-9]{12}$/', $normalized) ? $normalized : '';
}

function admin_backup_code_create() {
    $raw = strtoupper(bin2hex(random_bytes(6)));
    $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
    return ['code' => $formatted, 'hash' => hash('sha256', $raw)];
}

function totp_qr_data_uri($payload) {
    $bytes = (string)$payload;
    if (strlen($bytes) > 106) throw new InvalidArgumentException('The local QR payload is too long.');

    $dataBits = '0100' . str_pad(decbin(strlen($bytes)), 8, '0', STR_PAD_LEFT);
    for ($i = 0, $length = strlen($bytes); $i < $length; $i++) {
        $dataBits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $dataBits .= str_repeat('0', min(4, 864 - strlen($dataBits)));
    if (strlen($dataBits) % 8) $dataBits .= str_repeat('0', 8 - (strlen($dataBits) % 8));
    $data = [];
    foreach (str_split($dataBits, 8) as $chunk) $data[] = bindec($chunk);
    $padBytes = [0xec, 0x11];
    for ($i = 0; count($data) < 108; $i++) $data[] = $padBytes[$i % 2];
    $codewords = array_merge($data, totp_qr_ecc($data, 26));
    $bits = '';
    foreach ($codewords as $byte) $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);

    $size = 37;
    $matrix = array_fill(0, $size, array_fill(0, $size, false));
    $reserved = array_fill(0, $size, array_fill(0, $size, false));
    $set = function ($x, $y, $dark) use (&$matrix, &$reserved, $size) {
        if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
            $matrix[$y][$x] = (bool)$dark;
            $reserved[$y][$x] = true;
        }
    };

    foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as $origin) {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $inside = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                $dark = $inside && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                $set($origin[0] + $dx, $origin[1] + $dy, $dark);
            }
        }
    }
    for ($dy = -2; $dy <= 2; $dy++) {
        for ($dx = -2; $dx <= 2; $dx++) $set(30 + $dx, 30 + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    for ($i = 8; $i < $size - 8; $i++) {
        if (!$reserved[6][$i]) $set($i, 6, $i % 2 === 0);
        if (!$reserved[$i][6]) $set(6, $i, $i % 2 === 0);
    }

    $formatPositions = [];
    for ($i = 0; $i <= 5; $i++) $formatPositions[] = [8, $i];
    $formatPositions[] = [8, 7];
    $formatPositions[] = [8, 8];
    $formatPositions[] = [7, 8];
    for ($i = 9; $i < 15; $i++) $formatPositions[] = [14 - $i, 8];
    $formatPositions2 = [];
    for ($i = 0; $i < 8; $i++) $formatPositions2[] = [$size - 1 - $i, 8];
    for ($i = 8; $i < 15; $i++) $formatPositions2[] = [8, $size - 15 + $i];
    foreach (array_merge($formatPositions, $formatPositions2) as $position) $set($position[0], $position[1], false);
    $set(8, $size - 8, true);

    $bitIndex = 0;
    $upward = true;
    for ($right = $size - 1; $right > 0; $right -= 2) {
        if ($right === 6) $right--;
        for ($step = 0; $step < $size; $step++) {
            $y = $upward ? $size - 1 - $step : $step;
            for ($offset = 0; $offset < 2; $offset++) {
                $x = $right - $offset;
                if ($reserved[$y][$x]) continue;
                $dark = $bitIndex < strlen($bits) && $bits[$bitIndex] === '1';
                $bitIndex++;
                if (($x + $y) % 2 === 0) $dark = !$dark;
                $matrix[$y][$x] = $dark;
            }
        }
        $upward = !$upward;
    }

    $formatValue = (1 << 3);
    $remainder = $formatValue << 10;
    for ($i = 14; $i >= 10; $i--) {
        if (($remainder >> $i) & 1) $remainder ^= 0x537 << ($i - 10);
    }
    $format = (($formatValue << 10) | $remainder) ^ 0x5412;
    foreach ($formatPositions as $i => $position) $matrix[$position[1]][$position[0]] = (bool)(($format >> $i) & 1);
    foreach ($formatPositions2 as $i => $position) $matrix[$position[1]][$position[0]] = (bool)(($format >> $i) & 1);
    $matrix[$size - 8][8] = true;

    $quiet = 4;
    $extent = $size + 2 * $quiet;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $extent . ' ' . $extent . '" shape-rendering="crispEdges">'
        . '<rect width="100%" height="100%" fill="#fff"/><path fill="#14213d" d="';
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($matrix[$y][$x]) $svg .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h1v1h-1z';
        }
    }
    $svg .= '"/></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function totp_qr_ecc($data, $count) {
    $multiply = function ($x, $y) {
        $result = 0;
        while ($y > 0) {
            if ($y & 1) $result ^= $x;
            $x <<= 1;
            if ($x & 0x100) $x ^= 0x11d;
            $y >>= 1;
        }
        return $result;
    };
    $generator = [1];
    $root = 1;
    for ($i = 0; $i < $count; $i++) {
        $next = array_fill(0, count($generator) + 1, 0);
        foreach ($generator as $j => $coefficient) {
            $next[$j] ^= $coefficient;
            $next[$j + 1] ^= $multiply($coefficient, $root);
        }
        $generator = $next;
        $root = $multiply($root, 2);
    }
    $work = array_merge($data, array_fill(0, $count, 0));
    for ($i = 0; $i < count($data); $i++) {
        $factor = $work[$i];
        if ($factor === 0) continue;
        foreach ($generator as $j => $coefficient) $work[$i + $j] ^= $multiply($coefficient, $factor);
    }
    return array_slice($work, -$count);
}
