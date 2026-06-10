<?php
// ============================================================
// BuildingOps — QR Code Generator
// Uses phpqrcode library (include in /assets/lib/phpqrcode/)
// Download: https://sourceforge.net/projects/phpqrcode/
// ============================================================

/**
 * Generate a QR code PNG and save it to the uploads folder.
 * Returns the public URL of the saved QR image.
 */
function generateQRCode(string $data, string $filename): string {
    $libPath = __DIR__ . '/../assets/lib/phpqrcode/qrlib.php';

    if (!file_exists($libPath)) {
        // Fallback: use Google Charts QR API (no library needed)
        return generateQRCodeFallback($data);
    }

    require_once $libPath;

    $savePath = __DIR__ . '/../uploads/visitor_attachments/qr_' . $filename . '.png';
    $publicUrl = APP_URL . '/uploads/visitor_attachments/qr_' . $filename . '.png';

    // Generate QR: $data, $filename, error correction, pixel size, margin
    QRcode::png($data, $savePath, QR_ECLEVEL_M, 8, 2);

    return $publicUrl;
}

/**
 * Fallback: use a free QR API if phpqrcode is not installed.
 * This returns an img src URL, no file saved.
 */
function generateQRCodeFallback(string $data): string {
    $encoded = urlencode($data);
    return "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data={$encoded}&margin=10";
}

/**
 * Render a QR code <img> tag directly.
 */
function renderQRCode(string $qrToken, int $size = 200): string {
    $data    = APP_URL . '/api/visitor_verify.php?token=' . urlencode($qrToken);
    $encoded = urlencode($data);
    $src     = "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data={$encoded}&margin=10&color=4c1d95";
    return "<img src='{$src}' alt='Visitor QR Code' width='{$size}' height='{$size}' style='border-radius:8px;'>";
}

/**
 * Generate unique visitor pass approval code (6 chars, alphanumeric).
 */
function generateApprovalCode(): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no I, O, 0, 1 to avoid confusion
    $code  = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

/**
 * Generate unique QR token (64-char hex).
 */
function generateQRToken(): string {
    return bin2hex(random_bytes(32));
}

/**
 * Ensure a unique approval code (check DB).
 */
function uniqueApprovalCode(PDO $db): string {
    do {
        $code = generateApprovalCode();
        $stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE approval_code = ?");
        $stmt->execute([$code]);
    } while ($stmt->fetchColumn() > 0);
    return $code;
}
