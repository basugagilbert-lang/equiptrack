<?php
require_once __DIR__ . '/config.php';

function equipment_mail($recipient, $subject, $html, $text, $devLink = null) {
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $subject)) {
        throw new InvalidArgumentException('Invalid email message recipient or subject.');
    }

    if (MAIL_DEV_MODE) {
        $logDirectory = __DIR__ . '/../logs';
        if (!is_dir($logDirectory) && !mkdir($logDirectory, 0700, true) && !is_dir($logDirectory)) {
            throw new RuntimeException('Development mail log directory could not be created.');
        }
        $entry = '[' . date('Y-m-d H:i:s') . "] To: {$recipient}\nSubject: {$subject}\n";
        if ($devLink !== null) $entry .= "DEV RESET LINK: {$devLink}\n";
        $entry .= rtrim($text) . "\n\n";
        if (file_put_contents($logDirectory . '/mail.log', $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Development email could not be recorded.');
        }
        return true;
    }

    equipment_smtp_send($recipient, $subject, $html, $text);
    return true;
}

function equipment_smtp_send($recipient, $subject, $html, $text) {
    if (MAIL_SMTP_HOST === '' || !filter_var(MAIL_FROM_ADDRESS, FILTER_VALIDATE_EMAIL)
        || !in_array(MAIL_SMTP_ENCRYPTION, ['', 'tls', 'ssl'], true)) {
        throw new RuntimeException('SMTP configuration is incomplete.');
    }
    if (preg_match('/[\r\n]/', MAIL_SMTP_HOST . MAIL_FROM_NAME . equipment_smtp_address_placeholder())) {
        throw new RuntimeException('SMTP configuration contains invalid header data.');
    }

    $transport = MAIL_SMTP_ENCRYPTION === 'ssl' ? 'ssl://' : 'tcp://';
    $context = stream_context_create([
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
    ]);
    $socket = stream_socket_client(
        $transport . MAIL_SMTP_HOST . ':' . MAIL_SMTP_PORT,
        $errorNumber,
        $errorMessage,
        15,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!$socket) throw new RuntimeException('SMTP connection failed (' . $errorNumber . ').');
    stream_set_timeout($socket, 15);

    try {
        equipment_smtp_expect($socket, [220]);
        equipment_smtp_command($socket, 'EHLO equiptrack.local', [250]);
        if (MAIL_SMTP_ENCRYPTION === 'tls') {
            equipment_smtp_command($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP TLS negotiation failed.');
            }
            equipment_smtp_command($socket, 'EHLO equiptrack.local', [250]);
        }
        if (MAIL_SMTP_USERNAME !== '') {
            equipment_smtp_command($socket, 'AUTH LOGIN', [334]);
            equipment_smtp_command($socket, base64_encode(MAIL_SMTP_USERNAME), [334]);
            equipment_smtp_command($socket, base64_encode(MAIL_SMTP_PASSWORD), [235]);
        }

        equipment_smtp_command($socket, 'MAIL FROM:<' . MAIL_FROM_ADDRESS . '>', [250]);
        equipment_smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        equipment_smtp_command($socket, 'DATA', [354]);

        $boundary = '=_EquipTrack_' . bin2hex(random_bytes(12));
        $fromName = equipment_mime_header_value(MAIL_FROM_NAME);
        $headers = [
            'From: ' . $fromName . ' <' . MAIL_FROM_ADDRESS . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . equipment_mime_header_value($subject),
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($text) . "\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($html) . "\r\n"
            . '--' . $boundary . "--\r\n";
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $message = preg_replace('/(?m)^\./', '..', $message);
        if (fwrite($socket, $message . "\r\n.\r\n") === false) {
            throw new RuntimeException('SMTP message transmission failed.');
        }
        equipment_smtp_expect($socket, [250]);
        equipment_smtp_command($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}

function equipment_mime_header_value($value) {
    $value = (string)$value;
    if (function_exists('mb_encode_mimeheader')) return mb_encode_mimeheader($value, 'UTF-8', 'B');
    return preg_match('/[^\x20-\x7e]/', $value)
        ? '=?UTF-8?B?' . base64_encode($value) . '?='
        : $value;
}

function equipment_smtp_address_placeholder() {
    return MAIL_FROM_ADDRESS;
}

function equipment_smtp_command($socket, $command, $expectedCodes) {
    if (preg_match('/[\r\n]/', $command) || fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('SMTP command transmission failed.');
    }
    equipment_smtp_expect($socket, $expectedCodes);
}

function equipment_smtp_expect($socket, $expectedCodes) {
    $response = '';
    do {
        $line = fgets($socket, 515);
        if ($line === false) throw new RuntimeException('SMTP server closed the connection.');
        $response = $line;
        if (preg_match('/^(\d{3})-/', $line)) {
            $code = (int)substr($line, 0, 3);
            do {
                $line = fgets($socket, 515);
                if ($line === false) throw new RuntimeException('SMTP server closed the connection.');
                $response .= $line;
            } while (preg_match('/^' . $code . '-/', $line));
        }
    } while (false);

    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('SMTP server rejected a mail operation with code ' . $code . '.');
    }
}
