<?php
require_once 'config.php';
require_once 'telegram_helper.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Get user data
$query = "SELECT * FROM users WHERE id = '$user_id'";
$result = mysqli_query($conn, $query);
$user = mysqli_fetch_assoc($result);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['save_chat_id'])) {
        $chat_id = trim($_POST['telegram_chat_id']);
        
        if (empty($chat_id)) {
            $error = "Chat ID tidak boleh kosong";
        } else {
            // Update chat ID
            $query_update = "UPDATE users SET telegram_chat_id = '$chat_id' WHERE id = '$user_id'";
            if (mysqli_query($conn, $query_update)) {
                $success = "Chat ID berhasil disimpan!";
                $user['telegram_chat_id'] = $chat_id;
            } else {
                $error = "Gagal menyimpan Chat ID";
            }
        }
    }
    
    if (isset($_POST['test_notification'])) {
        $chat_id = $user['telegram_chat_id'];
        
        if (empty($chat_id)) {
            $error = "Silakan simpan Chat ID terlebih dahulu";
        } else {
            $test_message = "✅ <b>TEST NOTIFIKASI BERHASIL!</b>\n\n";
            $test_message .= "Halo <b>{$user['nama']}</b>! 👋\n\n";
            $test_message .= "Bot Telegram Jadwal Piket sudah terhubung dengan akun Anda.\n\n";
            $test_message .= "Anda akan menerima notifikasi jadwal piket setiap hari jam 06:00 pagi.\n\n";
            $test_message .= "💪 <i>Semangat!</i>";
            
            $result = sendTelegramMessage($chat_id, $test_message);
            
            if ($result && isset($result['ok']) && $result['ok']) {
                $success = "Notifikasi test berhasil dikirim! Cek Telegram Anda.";
            } else {
                $error = "Gagal mengirim notifikasi. Pastikan Chat ID benar dan bot sudah di-start.";
            }
        }
    }
    
    if (isset($_POST['remove_chat_id'])) {
        $query_update = "UPDATE users SET telegram_chat_id = NULL WHERE id = '$user_id'";
        if (mysqli_query($conn, $query_update)) {
            $success = "Chat ID berhasil dihapus. Notifikasi Telegram dinonaktifkan.";
            $user['telegram_chat_id'] = null;
        } else {
            $error = "Gagal menghapus Chat ID";
        }
    }
}

// Test bot connection
$bot_info = testBotConnection();
$bot_active = ($bot_info && isset($bot_info['ok']) && $bot_info['ok']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setting Telegram - Jadwal Piket</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Inter', sans-serif; }
        .gradient-bg { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Navigation -->
    <nav class="bg-white sticky top-0 z-50 shadow-lg">
        <div class="container mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <a href="index.php" class="text-gray-600 hover:text-purple-600">← Kembali</a>
                    <h1 class="text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
                        Setting Telegram
                    </h1>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold text-gray-800"><?php echo $user['nama']; ?></p>
                </div>
            </div>
        </div>
    </nav>

    <div class="container mx-auto px-6 py-8 max-w-4xl">
        <?php if ($success): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-lg mb-6">
            <p class="font-semibold">✓ <?php echo $success; ?></p>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-lg mb-6">
            <p class="font-semibold">✗ <?php echo $error; ?></p>
        </div>
        <?php endif; ?>

        <!-- Bot Status -->
        <div class="bg-white rounded-2xl shadow-lg p-6 mb-6">
            <h2 class="text-xl font-bold mb-4 flex items-center">
                <span class="text-3xl mr-3">🤖</span>
                Status Bot
            </h2>
            <div class="flex items-center space-x-3">
                <?php if ($bot_active): ?>
                    <span class="px-4 py-2 bg-green-100 text-green-700 rounded-full font-semibold">✓ Bot Aktif</span>
                    <span class="text-sm text-gray-600">@<?php echo $bot_info['result']['username']; ?></span>
                <?php else: ?>
                    <span class="px-4 py-2 bg-red-100 text-red-700 rounded-full font-semibold">✗ Bot Tidak Aktif</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tutorial -->
        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-2xl shadow-lg p-8 mb-6 border-2 border-blue-200">
            <h2 class="text-2xl font-bold mb-6 flex items-center text-gray-800">
                <span class="text-3xl mr-3">📖</span>
                Cara Mendapatkan Chat ID
            </h2>
            
            <div class="space-y-6">
                <div class="flex items-start space-x-4">
                    <div class="w-10 h-10 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold flex-shrink-0">1</div>
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">Buka Bot Telegram</h3>
                        <p class="text-gray-700">Cari bot <strong>@<?php echo $bot_active ? $bot_info['result']['username'] : 'jadwalpiket_bot'; ?></strong> di Telegram</p>
                    </div>
                </div>

                <div class="flex items-start space-x-4">
                    <div class="w-10 h-10 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold flex-shrink-0">2</div>
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">Klik Start</h3>
                        <p class="text-gray-700">Klik tombol <strong>Start</strong> atau kirim pesan <code class="bg-gray-200 px-2 py-1 rounded">/start</code></p>
                    </div>
                </div>

                <div class="flex items-start space-x-4">
                    <div class="w-10 h-10 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold flex-shrink-0">3</div>
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">Kirim Pesan untuk Mendapatkan Chat ID</h3>
                        <p class="text-gray-700 mb-2">Kirim pesan apa saja, lalu buka link berikut di browser:</p>
                        <div class="bg-white p-3 rounded-lg border-2 border-blue-300">
                            <code class="text-xs text-blue-600 break-all">https://api.telegram.org/bot<?php echo TELEGRAM_BOT_TOKEN; ?>/getUpdates</code>
                        </div>
                    </div>
                </div>

                <div class="flex items-start space-x-4">
                    <div class="w-10 h-10 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold flex-shrink-0">4</div>
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">Salin Chat ID</h3>
                        <p class="text-gray-700">Cari bagian <code class="bg-gray-200 px-2 py-1 rounded">"chat":{"id":</code> dan salin angka setelahnya</p>
                        <p class="text-sm text-gray-600 mt-2">Contoh: <code class="bg-gray-200 px-2 py-1 rounded">123456789</code> atau <code class="bg-gray-200 px-2 py-1 rounded">-987654321</code></p>
                    </div>
                </div>

                <div class="flex items-start space-x-4">
                    <div class="w-10 h-10 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold flex-shrink-0">5</div>
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">Masukkan ke Form</h3>
                        <p class="text-gray-700">Masukkan Chat ID ke form di bawah dan klik <strong>Simpan</strong></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Setting -->
        <div class="bg-white rounded-2xl shadow-lg p-8">
            <h2 class="text-2xl font-bold mb-6 flex items-center text-gray-800">
                <span class="text-3xl mr-3">⚙️</span>
                Setting Notifikasi Telegram
            </h2>

            <form method="POST" class="space-y-6">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Telegram Chat ID
                    </label>
                    <input 
                        type="text" 
                        name="telegram_chat_id" 
                        value="<?php echo htmlspecialchars($user['telegram_chat_id'] ?? ''); ?>"
                        placeholder="Contoh: 123456789 atau -987654321"
                        class="w-full px-4 py-3 border-2 border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                    >
                    <p class="text-xs text-gray-500 mt-2">Masukkan Chat ID Telegram Anda untuk menerima notifikasi jadwal piket</p>
                </div>

                <div class="flex space-x-3">
                    <button 
                        type="submit" 
                        name="save_chat_id"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 text-white font-semibold rounded-xl transition shadow-lg hover:shadow-xl">
                        💾 Simpan Chat ID
                    </button>
                    
                    <?php if (!empty($user['telegram_chat_id'])): ?>
                    <button 
                        type="submit" 
                        name="test_notification"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-green-600 to-emerald-600 hover:from-green-700 hover:to-emerald-700 text-white font-semibold rounded-xl transition shadow-lg hover:shadow-xl">
                        📤 Test Notifikasi
                    </button>
                    
                    <button 
                        type="submit" 
                        name="remove_chat_id"
                        onclick="return confirm('Yakin ingin menghapus Chat ID dan menonaktifkan notifikasi?')"
                        class="px-6 py-3 bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 text-white font-semibold rounded-xl transition shadow-lg hover:shadow-xl">
                        🗑️ Hapus
                    </button>
                    <?php endif; ?>
                </div>
            </form>

            <?php if (!empty($user['telegram_chat_id'])): ?>
            <div class="mt-6 p-4 bg-green-50 border-2 border-green-200 rounded-xl">
                <p class="text-sm text-green-700 font-semibold">
                    ✓ Notifikasi Telegram Aktif
                </p>
                <p class="text-xs text-green-600 mt-1">
                    Anda akan menerima notifikasi jadwal piket setiap hari jam 06:00 pagi
                </p>
            </div>
            <?php else: ?>
            <div class="mt-6 p-4 bg-yellow-50 border-2 border-yellow-200 rounded-xl">
                <p class="text-sm text-yellow-700 font-semibold">
                    ⚠️ Notifikasi Telegram Belum Aktif
                </p>
                <p class="text-xs text-yellow-600 mt-1">
                    Masukkan Chat ID untuk mengaktifkan notifikasi
                </p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Info -->
        <div class="bg-gradient-to-br from-purple-50 to-pink-50 rounded-2xl shadow-lg p-6 mt-6">
            <h3 class="font-bold text-gray-800 mb-3 flex items-center">
                <span class="text-2xl mr-2">💡</span>
                Informasi Penting
            </h3>
            <ul class="space-y-2 text-sm text-gray-700">
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    <span>Notifikasi akan dikirim setiap hari jam <strong>06:00 pagi</strong></span>
                </li>
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    <span>Pastikan Anda sudah <strong>menekan tombol Start</strong> pada bot Telegram</span>
                </li>
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    <span>Notifikasi hanya berisi jadwal piket yang <strong>terkait dengan Anda</strong></span>
                </li>
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    <span>Chat ID bersifat unik dan tidak boleh dibagikan ke orang lain</span>
                </li>
            </ul>
        </div>
    </div>
</body>
</html>