<?php
declare(strict_types=1);

/**
 * Layanan Pengiriman Email Bukti Persetujuan Donasi via SMTP Gmail.
 *
 * Aturan bisnis:
 * - Email HANYA dikirim ketika Admin menyetujui pengajuan (status === 'disetujui').
 * - Tidak dikirim saat donatur baru mengajukan (status 'menunggu') atau saat 'ditolak'.
 * - Kredensial SMTP wajib disimpan di file .env (SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS).
 */
class EmailNotificationService
{
    /**
     * Mengirim email bukti persetujuan donasi ke alamat email donatur.
     *
     * @param array<string, mixed> $donasi Data donasi hasil query getDonasiById()
     * @return array{sent: bool, recipient: string, reason: string}
     */
    public static function sendApprovalEmail(array $donasi): array
    {
        $status = strtolower(trim((string)($donasi['status'] ?? '')));
        $recipient = trim((string)($donasi['email'] ?? ''));

        // Guard keras: hanya kirim jika status benar-benar 'disetujui'
        if ($status !== 'disetujui') {
            return [
                'sent'      => false,
                'recipient' => $recipient,
                'reason'    => 'Email hanya dikirim untuk donasi berstatus disetujui.'
            ];
        }

        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return [
                'sent'      => false,
                'recipient' => $recipient,
                'reason'    => 'Alamat email donatur tidak valid atau kosong.'
            ];
        }

        $host     = trim((string)($_ENV['SMTP_HOST'] ?? getenv('SMTP_HOST') ?: 'smtp.gmail.com'));
        $port     = (int)($_ENV['SMTP_PORT'] ?? getenv('SMTP_PORT') ?: 587);
        $username = trim((string)($_ENV['SMTP_USER'] ?? getenv('SMTP_USER') ?: ''));
        $password = str_replace(' ', '', trim((string)($_ENV['SMTP_PASS'] ?? getenv('SMTP_PASS') ?: '')));
        $fromName = trim((string)($_ENV['SMTP_FROM_NAME'] ?? getenv('SMTP_FROM_NAME') ?: 'Platform Donasi & Peduli Tarakan'));

        if ($username === '' || $password === '' || !filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return [
                'sent'      => false,
                'recipient' => $recipient,
                'reason'    => 'Konfigurasi SMTP Gmail (SMTP_USER / SMTP_PASS) belum diisi di file .env.'
            ];
        }

        // Cegah CRLF header injection
        $safeRecipient = str_replace(["\r", "\n"], '', $recipient);
        $safeFromName  = str_replace(["\r", "\n", '"'], '', $fromName);

        $idDonasi    = (int)($donasi['id'] ?? 0);
        $kodeResi    = 'DON-' . str_pad((string)$idDonasi, 5, '0', STR_PAD_LEFT);
        $namaDonatur = htmlspecialchars((string)($donasi['nama_pengirim'] ?? 'Donatur'), ENT_QUOTES, 'UTF-8');
        $kategori    = htmlspecialchars((string)($donasi['kategori_barang'] ?? $donasi['jenis_barang'] ?? 'Barang Bantuan'), ENT_QUOTES, 'UTF-8');
        $jumlah      = htmlspecialchars((string)($donasi['jumlah_barang'] ?? $donasi['jumlah'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $posko       = htmlspecialchars((string)($donasi['posko_tujuan'] ?? $donasi['tujuan_bencana'] ?? 'Posko Resmi Kota Tarakan'), ENT_QUOTES, 'UTF-8');
        $catatan     = trim((string)($donasi['catatan_admin'] ?? ''));
        $catatanHtml = $catatan !== ''
            ? htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8')
            : 'Pengajuan donasi telah diverifikasi dan disetujui oleh Administrator Posko.';
        $adminName   = htmlspecialchars((string)($donasi['dipantau_oleh'] ?? 'Administrator Posko'), ENT_QUOTES, 'UTF-8');
        $waktuSetuju = date('d M Y, H:i') . ' WITA';

        $subject = "[Disetujui] Bukti Persetujuan Donasi {$kodeResi} - Donasi & Peduli";

        $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:14px;border:1px solid #cbd5e1;overflow:hidden;">
    <tr>
      <td style="background:#047857;padding:22px 28px;color:#ffffff;">
        <h1 style="margin:0;font-size:20px;line-height:1.3;">Donasi Anda Telah Disetujui</h1>
        <p style="margin:6px 0 0;font-size:13px;opacity:0.92;">Bukti Resmi Persetujuan Pengajuan Bantuan &mdash; {$kodeResi}</p>
      </td>
    </tr>
    <tr>
      <td style="padding:24px 28px;font-size:14px;line-height:1.6;">
        <p style="margin:0 0 12px;">Halo <strong>{$namaDonatur}</strong>,</p>
        <p style="margin:0 0 16px;">Terima kasih telah berdonasi. Pengajuan bantuan barang Anda telah diverifikasi dan <strong>DISETUJUI</strong> oleh Administrator Posko.</p>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:16px;">
          <tr><td style="color:#475569;width:38%;"><strong>Nomor Resi</strong></td><td><strong>{$kodeResi}</strong></td></tr>
          <tr><td style="color:#475569;"><strong>Status</strong></td><td style="color:#047857;"><strong>Disetujui</strong></td></tr>
          <tr><td style="color:#475569;"><strong>Barang / Kategori</strong></td><td>{$kategori} ({$jumlah})</td></tr>
          <tr><td style="color:#475569;"><strong>Tujuan Posko</strong></td><td>{$posko}</td></tr>
          <tr><td style="color:#475569;"><strong>Diverifikasi Oleh</strong></td><td>{$adminName}</td></tr>
          <tr><td style="color:#475569;"><strong>Waktu Persetujuan</strong></td><td>{$waktuSetuju}</td></tr>
          <tr><td style="color:#475569;"><strong>Catatan Admin</strong></td><td>{$catatanHtml}</td></tr>
        </table>
        <p style="margin:0;font-size:12px;color:#64748b;">Simpan email ini sebagai bukti persetujuan resmi pengajuan donasi Anda.</p>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        try {
            self::sendViaSmtp($host, $port, $username, $password, $safeFromName, $safeRecipient, $subject, $htmlBody);
            return [
                'sent'      => true,
                'recipient' => $safeRecipient,
                'reason'    => 'Email bukti persetujuan berhasil dikirim ke ' . $safeRecipient
            ];
        } catch (\Throwable $e) {
            error_log('[EmailNotificationService] Gagal mengirim email persetujuan: ' . $e->getMessage());
            return [
                'sent'      => false,
                'recipient' => $safeRecipient,
                'reason'    => 'Gagal mengirim email SMTP: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Pengirim SMTP minimal dengan dukungan STARTTLS (port 587) dan SSL (port 465).
     */
    private static function sendViaSmtp(
        string $host,
        int $port,
        string $username,
        string $password,
        string $fromName,
        string $to,
        string $subject,
        string $htmlBody
    ): void {
        $scheme = ($port === 465) ? 'ssl://' : 'tcp://';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false
            ]
        ]);

        $socket = @stream_socket_client($scheme . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new \RuntimeException("Koneksi SMTP gagal ({$errno}): {$errstr}");
        }

        stream_set_timeout($socket, 12);

        try {
            self::expectCode($socket, [220]);
            self::sendCmd($socket, "EHLO localhost", [250]);

            if ($port !== 465) {
                self::sendCmd($socket, "STARTTLS", [220]);
                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($cryptoOk !== true) {
                    throw new \RuntimeException('Gagal mengaktifkan enkripsi TLS pada koneksi SMTP.');
                }
                self::sendCmd($socket, "EHLO localhost", [250]);
            }

            self::sendCmd($socket, "AUTH LOGIN", [334]);
            self::sendCmd($socket, base64_encode($username), [334]);
            self::sendCmd($socket, base64_encode($password), [235]);

            self::sendCmd($socket, "MAIL FROM:<{$username}>", [250]);
            self::sendCmd($socket, "RCPT TO:<{$to}>", [250, 251]);
            self::sendCmd($socket, "DATA", [354]);

            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $headers = [
                "Date: " . date('r'),
                "From: \"{$fromName}\" <{$username}>",
                "To: <{$to}>",
                "Subject: {$encodedSubject}",
                "MIME-Version: 1.0",
                "Content-Type: text/html; charset=UTF-8",
                "Content-Transfer-Encoding: base64"
            ];

            $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
            self::sendCmd($socket, $payload, [250]);
            self::sendCmd($socket, "QUIT", [221]);
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param resource $socket
     * @param int[] $expectedCodes
     */
    private static function sendCmd($socket, string $command, array $expectedCodes): void
    {
        fwrite($socket, $command . "\r\n");
        self::expectCode($socket, $expectedCodes);
    }

    /**
     * @param resource $socket
     * @param int[] $expectedCodes
     */
    private static function expectCode($socket, array $expectedCodes): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new \RuntimeException('Respon SMTP tidak sesuai: ' . trim($response));
        }
    }
}
