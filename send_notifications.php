<?php
/**
 * Script untuk mengirim notifikasi jadwal harian via Telegram
 * Jalankan via cron job setiap hari jam 06:00
 * Contoh cron: 0 6 * * * /usr/bin/php /path/to/send_notifications.php
 */

require_once 'config.php';
require_once 'telegram_helper.php';

$today = date('Y-m-d');
$day_of_week = date('w', strtotime($today));

// Get all users dengan telegram chat id
$query_users = "SELECT * FROM users WHERE role = 'publik' AND telegram_chat_id IS NOT NULL AND telegram_chat_id != ''";
$result_users = mysqli_query($conn, $query_users);

$sent_count = 0;
$failed_count = 0;

while ($user = mysqli_fetch_assoc($result_users)) {
    $user_id = $user['id'];
    $chat_id = $user['telegram_chat_id'];
    $nama = $user['nama'];
    
    $jadwal_data = [];
    
    // Get Kebersihan
    $query_kebersihan = "SELECT b.nama_bagian 
                        FROM jadwal_kebersihan jk 
                        JOIN bagian_kebersihan b ON jk.bagian_id = b.id 
                        WHERE jk.tanggal = '$today' AND jk.user_id = '$user_id'";
    $result_kebersihan = mysqli_query($conn, $query_kebersihan);
    $jadwal_data['kebersihan'] = mysqli_fetch_all($result_kebersihan, MYSQLI_ASSOC);
    
    // Get Laundry
    $hari_map = [0 => 'Ahad', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
    $nama_hari_ini = $hari_map[$day_of_week];
    
    if ($day_of_week != 5) {
        $query_laundry = "SELECT kl.nama_hari 
                         FROM kelompok_laundry kl
                         WHERE kl.nama_hari = '$nama_hari_ini' 
                         AND JSON_CONTAINS(kl.anggota, '$user_id')";
        $result_laundry = mysqli_query($conn, $query_laundry);
        $laundry = mysqli_fetch_assoc($result_laundry);
        if ($laundry) {
            $jadwal_data['laundry'] = ['hari' => $laundry['nama_hari']];
        }
    }
    
    // Get Masak
    $query_masak = "SELECT km.nama_kelompok, jm.kelompok_id
                   FROM jadwal_masak jm
                   JOIN kelompok_masak km ON jm.kelompok_id = km.id
                   WHERE jm.tanggal = '$today'
                   AND JSON_CONTAINS(km.anggota, '$user_id')";
    $result_masak = mysqli_query($conn, $query_masak);
    $masak = mysqli_fetch_assoc($result_masak);
    if ($masak) {
        $jadwal_data['masak'] = ['kelompok' => $masak['nama_kelompok']];
    }
    
    // Get Belanja
    $query_belanja = "SELECT km.nama_kelompok
                     FROM jadwal_masak jm
                     JOIN kelompok_masak km ON jm.kelompok_belanja_id = km.id
                     WHERE jm.tanggal = '$today'
                     AND JSON_CONTAINS(km.anggota, '$user_id')";
    $result_belanja = mysqli_query($conn, $query_belanja);
    $belanja = mysqli_fetch_assoc($result_belanja);
    if ($belanja) {
        $jadwal_data['belanja'] = ['kelompok' => $belanja['nama_kelompok']];
    }
    
    // Get Adzan
    $query_adzan = "SELECT waktu_sholat 
                   FROM jadwal_adzan 
                   WHERE tanggal = '$today' AND user_id = '$user_id'
                   ORDER BY FIELD(waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
    $result_adzan = mysqli_query($conn, $query_adzan);
    $jadwal_data['adzan'] = mysqli_fetch_all($result_adzan, MYSQLI_ASSOC);
    
    // Get Imam
    $query_imam = "SELECT waktu_sholat 
                  FROM jadwal_imam 
                  WHERE tanggal = '$today' AND user_id = '$user_id'
                  ORDER BY FIELD(waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
    $result_imam = mysqli_query($conn, $query_imam);
    $jadwal_data['imam'] = mysqli_fetch_all($result_imam, MYSQLI_ASSOC);
    
    // Get Khutbah (hanya Jumat)
    if ($day_of_week == 5) {
        $query_khutbah = "SELECT id FROM jadwal_khutbah WHERE tanggal = '$today' AND user_id = '$user_id'";
        $result_khutbah = mysqli_query($conn, $query_khutbah);
        if (mysqli_num_rows($result_khutbah) > 0) {
            $jadwal_data['khutbah'] = true;
        }
    }
    
    // Format dan kirim pesan
    $message = formatJadwalMessage($nama, $jadwal_data, $today);
    $result = sendTelegramMessage($chat_id, $message);
    
    if ($result && isset($result['ok']) && $result['ok']) {
        $sent_count++;
        echo "✓ Notifikasi terkirim ke {$nama} ({$chat_id})\n";
    } else {
        $failed_count++;
        echo "✗ Gagal mengirim ke {$nama} ({$chat_id})\n";
    }
    
    // Delay untuk menghindari rate limit
    usleep(100000); // 0.1 detik
}

// Kirim laporan ke admin
$report = "📊 <b>LAPORAN NOTIFIKASI HARIAN</b>\n\n";
$report .= "📅 Tanggal: " . date('d/m/Y', strtotime($today)) . "\n";
$report .= "✅ Berhasil: {$sent_count}\n";
$report .= "❌ Gagal: {$failed_count}\n";
$report .= "📱 Total: " . ($sent_count + $failed_count);

notifyAdmin($report);

echo "\n=== SELESAI ===\n";
echo "Berhasil: {$sent_count}\n";
echo "Gagal: {$failed_count}\n";
?>