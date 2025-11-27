<?php
/**
 * Telegram Bot Configuration
 * Ganti dengan token bot Telegram Anda
 */

// Token Bot dari BotFather
define('TELEGRAM_BOT_TOKEN', 'MASUKKAN_TOKEN_BOT_ANDA_DISINI');

// API URL
define('TELEGRAM_API_URL', 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN);

// Chat ID Admin (untuk notifikasi error atau info penting)
define('ADMIN_CHAT_ID', 'MASUKKAN_CHAT_ID_ADMIN');

// Timezone
date_default_timezone_set('Asia/Jakarta');
?>