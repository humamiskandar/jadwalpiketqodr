<?php
require_once 'telegram_config.php';

/**
 * Kirim pesan ke Telegram
 */
function sendTelegramMessage($chat_id, $message, $parse_mode = 'HTML') {
    $url = TELEGRAM_API_URL . '/sendMessage';
    
    $data = [
        'chat_id' => $chat_id,
        'text' => $message,
        'parse_mode' => $parse_mode,
        'disable_web_page_preview' => true
    ];
    
    $options = [
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query($data)
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    return json_decode($result, true);
}

/**
 * Format pesan jadwal untuk Telegram
 */
function formatJadwalMessage($nama, $jadwal_data, $tanggal) {
    $hari_indo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $day = $hari_indo[date('w', strtotime($tanggal))];
    
    $message = "🔔 <b>JADWAL PIKET HARI INI</b>\n\n";
    $message .= "📅 {$day}, " . date('d/m/Y', strtotime($tanggal)) . "\n";
    $message .= "👤 <b>{$nama}</b>\n";
    $message .= str_repeat("─", 30) . "\n\n";
    
    $has_schedule = false;
    
    // Kebersihan
    if (!empty($jadwal_data['kebersihan'])) {
        $message .= "🧹 <b>KEBERSIHAN</b>\n";
        foreach ($jadwal_data['kebersihan'] as $item) {
            $message .= "  • {$item['nama_bagian']}\n";
        }
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Laundry
    if (!empty($jadwal_data['laundry'])) {
        $message .= "👕 <b>LAUNDRY</b>\n";
        $message .= "  • Kelompok {$jadwal_data['laundry']['hari']}\n";
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Masak
    if (!empty($jadwal_data['masak'])) {
        $message .= "🍳 <b>MASAK</b>\n";
        $message .= "  • Kelompok {$jadwal_data['masak']['kelompok']}\n";
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Belanja
    if (!empty($jadwal_data['belanja'])) {
        $message .= "🛒 <b>BELANJA (3 HARI)</b>\n";
        $message .= "  • Kelompok {$jadwal_data['belanja']['kelompok']}\n";
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Adzan
    if (!empty($jadwal_data['adzan'])) {
        $message .= "🕌 <b>ADZAN</b>\n";
        foreach ($jadwal_data['adzan'] as $item) {
            $message .= "  • " . ucfirst($item['waktu_sholat']) . "\n";
        }
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Imam
    if (!empty($jadwal_data['imam'])) {
        $message .= "🤲 <b>IMAM</b>\n";
        foreach ($jadwal_data['imam'] as $item) {
            $message .= "  • " . ucfirst($item['waktu_sholat']) . "\n";
        }
        $message .= "\n";
        $has_schedule = true;
    }
    
    // Khutbah
    if (!empty($jadwal_data['khutbah'])) {
        $message .= "📖 <b>KHUTBAH JUMAT</b>\n";
        $message .= "  • Khatib\n";
        $message .= "\n";
        $has_schedule = true;
    }
    
    if (!$has_schedule) {
        $message .= "✨ Tidak ada jadwal piket hari ini\n\n";
    }
    
    $message .= str_repeat("─", 30) . "\n";
    $message .= "💪 <i>Semangat menjalankan tugas!</i>";
    
    return $message;
}

/**
 * Kirim notifikasi ke admin
 */
function notifyAdmin($message) {
    if (defined('ADMIN_CHAT_ID') && !empty(ADMIN_CHAT_ID)) {
        return sendTelegramMessage(ADMIN_CHAT_ID, "🔔 ADMIN NOTIFICATION\n\n" . $message);
    }
    return false;
}

/**
 * Test koneksi bot
 */
function testBotConnection() {
    $url = TELEGRAM_API_URL . '/getMe';
    $result = @file_get_contents($url);
    return json_decode($result, true);
}
?>