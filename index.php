<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

// Get tanggal hari ini
$today = date('Y-m-d');
$bulan_ini = date('Y-m');

// FUNGSI AUTO GENERATE JADWAL MASAK & BELANJA
function generateJadwalMasak($conn, $tanggal) {
    $query_kelompok = "SELECT id, nama_kelompok FROM kelompok_masak ORDER BY id";
    $result_kelompok = mysqli_query($conn, $query_kelompok);
    $kelompok_list = mysqli_fetch_all($result_kelompok, MYSQLI_ASSOC);
    
    if (empty($kelompok_list)) {
        return null;
    }
    
    $total_kelompok = count($kelompok_list);
    $tahun = date('Y', strtotime($tanggal));
    $tanggal_referensi = "$tahun-01-01";
    
    $datetime1 = new DateTime($tanggal_referensi);
    $datetime2 = new DateTime($tanggal);
    $interval = $datetime1->diff($datetime2);
    $hari_ke = $interval->days;
    
    $index_masak = $hari_ke % $total_kelompok;
    $kelompok_masak = $kelompok_list[$index_masak];
    
    $kelompok_belanja = null;
    if ($hari_ke % 3 == 0) {
        $index_belanja = ($index_masak + 1) % $total_kelompok;
        $kelompok_belanja = $kelompok_list[$index_belanja];
    }
    
    return [
        'kelompok_masak' => $kelompok_masak,
        'kelompok_belanja' => $kelompok_belanja,
        'tanggal' => $tanggal
    ];
}

// Get jadwal hari ini
$jadwal_hari_ini = [];

// Kebersihan
$query_kebersihan = "SELECT jk.*, b.nama_bagian, u.nama 
                     FROM jadwal_kebersihan jk 
                     JOIN bagian_kebersihan b ON jk.bagian_id = b.id 
                     JOIN users u ON jk.user_id = u.id 
                     WHERE jk.tanggal = '$today' 
                     ORDER BY b.urutan";
$result_kebersihan = mysqli_query($conn, $query_kebersihan);
$jadwal_hari_ini['kebersihan'] = mysqli_fetch_all($result_kebersihan, MYSQLI_ASSOC);

// Laundry
$day_of_week = date('w', strtotime($today));
$hari_map = [0 => 'Ahad', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
$nama_hari_ini = $hari_map[$day_of_week];

$jadwal_hari_ini['laundry'] = null;
if ($day_of_week != 5) {
    $query_laundry = "SELECT * FROM kelompok_laundry WHERE nama_hari = '$nama_hari_ini'";
    $result_laundry = mysqli_query($conn, $query_laundry);
    $kelompok_laundry = mysqli_fetch_assoc($result_laundry);
    
    if ($kelompok_laundry) {
        $anggota_ids = json_decode($kelompok_laundry['anggota'], true);
        $anggota_names = [];
        
        if (!empty($anggota_ids)) {
            $ids = implode(',', $anggota_ids);
            $query_names = "SELECT id, nama FROM users WHERE id IN ($ids) ORDER BY nama";
            $result_names = mysqli_query($conn, $query_names);
            while ($name_row = mysqli_fetch_assoc($result_names)) {
                $anggota_names[] = $name_row;
            }
        }
        
        $jadwal_hari_ini['laundry'] = [
            'kelompok' => $kelompok_laundry,
            'anggota' => $anggota_names
        ];
    }
}

// Masak & Belanja
$jadwal_hari_ini['masak'] = generateJadwalMasak($conn, $today);

if ($jadwal_hari_ini['masak']) {
    $kelompok_masak_id = $jadwal_hari_ini['masak']['kelompok_masak']['id'];
    $query_anggota_masak = "SELECT u.id, u.nama 
                            FROM users u 
                            JOIN anggota_kelompok_masak akm ON u.id = akm.user_id 
                            WHERE akm.kelompok_id = '$kelompok_masak_id' 
                            ORDER BY u.nama";
    $result_anggota_masak = mysqli_query($conn, $query_anggota_masak);
    $jadwal_hari_ini['masak']['anggota_masak'] = mysqli_fetch_all($result_anggota_masak, MYSQLI_ASSOC);
    
    if ($jadwal_hari_ini['masak']['kelompok_belanja']) {
        $kelompok_belanja_id = $jadwal_hari_ini['masak']['kelompok_belanja']['id'];
        $query_anggota_belanja = "SELECT u.id, u.nama 
                                 FROM users u 
                                 JOIN anggota_kelompok_masak akm ON u.id = akm.user_id 
                                 WHERE akm.kelompok_id = '$kelompok_belanja_id' 
                                 ORDER BY u.nama";
        $result_anggota_belanja = mysqli_query($conn, $query_anggota_belanja);
        $jadwal_hari_ini['masak']['anggota_belanja'] = mysqli_fetch_all($result_anggota_belanja, MYSQLI_ASSOC);
    }
}

// Adzan
$query_adzan = "SELECT ja.*, u.nama, u.id as user_id, ja.waktu_sholat 
                FROM jadwal_adzan ja 
                JOIN users u ON ja.user_id = u.id 
                WHERE ja.tanggal = '$today' 
                ORDER BY FIELD(ja.waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
$result_adzan = mysqli_query($conn, $query_adzan);
$jadwal_hari_ini['adzan'] = mysqli_fetch_all($result_adzan, MYSQLI_ASSOC);

// Imam
$query_imam = "SELECT ji.*, u.nama, u.id as user_id, ji.waktu_sholat 
               FROM jadwal_imam ji 
               JOIN users u ON ji.user_id = u.id 
               WHERE ji.tanggal = '$today' 
               ORDER BY FIELD(ji.waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
$result_imam = mysqli_query($conn, $query_imam);
$jadwal_hari_ini['imam'] = mysqli_fetch_all($result_imam, MYSQLI_ASSOC);

// Khutbah
$query_khutbah = "SELECT jk.*, u.nama, u.id as user_id 
                  FROM jadwal_khutbah jk 
                  JOIN users u ON jk.user_id = u.id 
                  WHERE jk.tanggal = '$today'";
$result_khutbah = mysqli_query($conn, $query_khutbah);
$jadwal_hari_ini['khutbah'] = mysqli_fetch_assoc($result_khutbah);

// Get all users untuk filter
$query_users = "SELECT * FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
$result_users = mysqli_query($conn, $query_users);
$all_users = mysqli_fetch_all($result_users, MYSQLI_ASSOC);

// Get greeting based on time
$hour = date('H');
if ($hour < 12) {
    $greeting = "Selamat Pagi";
    $greeting_icon = "🌅";
} elseif ($hour < 15) {
    $greeting = "Selamat Siang";
    $greeting_icon = "☀️";
} elseif ($hour < 18) {
    $greeting = "Selamat Sore";
    $greeting_icon = "🌤️";
} else {
    $greeting = "Selamat Malam";
    $greeting_icon = "🌙";
}

// Fungsi untuk mendapatkan hari perayaan Indonesia
function getHolidays($year) {
    $holidays = [
        "$year-01-01" => "🎆 Tahun Baru",
        "$year-02-08" => "🧧 Imlek",
        "$year-03-12" => "🕉️ Hari Suci Nyepi",
        "$year-03-22" => "🕌 Isra Miraj",
        "$year-03-29" => "✝️ Jumat Agung",
        "$year-04-10" => "🌙 Idul Fitri",
        "$year-04-11" => "🌙 Idul Fitri",
        "$year-05-01" => "👷 Hari Buruh",
        "$year-05-12" => "🕉️ Waisak",
        "$year-05-29" => "✝️ Kenaikan Isa Almasih",
        "$year-06-01" => "🥞 Hari Pancasila",
        "$year-06-17" => "🐑 Idul Adha",
        "$year-07-07" => "🕌 Tahun Baru Islam",
        "$year-08-17" => "🇮🇩 HUT RI",
        "$year-09-15" => "🕌 Maulid Nabi",
        "$year-12-25" => "🎄 Natal",
        "$year-12-26" => "🎄 Cuti Bersama"
    ];
    return $holidays;
}

function getLastSaturday($year, $month) {
    $lastDay = date('t', mktime(0, 0, 0, $month, 1, $year));
    for ($day = $lastDay; $day >= 1; $day--) {
        $date = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-" . str_pad($day, 2, '0', STR_PAD_LEFT);
        if (date('N', strtotime($date)) == 6) {
            return $date;
        }
    }
    return null;
}

$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$holidays = getHolidays($selected_year);

$kerja_bakti_dates = [];
for ($m = 1; $m <= 12; $m++) {
    $lastSat = getLastSaturday($selected_year, $m);
    if ($lastSat) {
        $kerja_bakti_dates[$lastSat] = "🧹 Kerja Bakti";
    }
}

$all_events = array_merge($holidays, $kerja_bakti_dates);
ksort($all_events);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Jadwal Piket</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap');
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        
        .glass-effect {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .card-modern {
            background: white;
            border-radius: 1.5rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .card-modern:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
        }
        
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        
        .highlight-user {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%) !important;
            font-weight: 700;
            border-left: 4px solid #f59e0b;
            padding-left: 12px;
            animation: pulse 2s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.85; }
        }
        
        .icon-float { animation: float 3s ease-in-out infinite; }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        
        .badge-modern {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            border-radius: 9999px;
            font-weight: 600;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
        }
        
        .nav-link {
            position: relative;
            transition: all 0.3s ease;
        }
        
        .nav-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, #667eea, #764ba2);
            transition: width 0.3s ease;
            border-radius: 2px;
        }
        
        .nav-link:hover::after,
        .nav-link.active::after {
            width: 80%;
        }

        /* ============================================
           DROPDOWN SEARCH - FIXED VERSION
           ============================================ */
        .search-card {
            position: relative;
            z-index: 50;
            overflow: visible !important;
        }

        .search-wrapper {
            position: relative;
            z-index: 50;
        }

        .search-container {
            position: relative;
            z-index: 50;
        }

        .search-input-wrapper {
            position: relative;
            flex: 1;
        }

        .dropdown-modern {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            margin-top: 8px;
            max-height: 350px;
            overflow-y: auto;
            overflow-x: hidden;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 
                        0 10px 10px -5px rgba(0, 0, 0, 0.04);
            z-index: 60;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s ease-out;
        }

        .dropdown-modern.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-modern::-webkit-scrollbar { width: 6px; }
        .dropdown-modern::-webkit-scrollbar-track { background: #f7fafc; border-radius: 10px; }
        .dropdown-modern::-webkit-scrollbar-thumb { background: #cbd5e0; border-radius: 10px; }
        .dropdown-modern::-webkit-scrollbar-thumb:hover { background: #a0aec0; }

        .dropdown-category-header {
            position: sticky;
            top: 0;
            z-index: 10;
            background: linear-gradient(to right, #f5f3ff, #fdf2f8);
            padding: 10px 16px;
            font-size: 11px;
            font-weight: 700;
            color: #7c3aed;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #e9d5ff;
        }

        .user-option {
            cursor: pointer;
            padding: 12px 16px;
            transition: all 0.15s ease;
            border-bottom: 1px solid #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
        }

        .user-option:hover,
        .user-option.active {
            background: #f5f3ff;
            padding-left: 20px;
        }

        .user-option:last-child { border-bottom: none; }
        .user-option.hidden-item { display: none; }

        .jadwal-section {
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .dropdown-modern { max-height: 280px; margin-top: 6px; }
            .dropdown-category-header { padding: 8px 12px; font-size: 10px; }
            .user-option { padding: 10px 12px; }
            .user-option:hover, .user-option.active { padding-left: 16px; }
        }
        
        .calendar-day {
            aspect-ratio: 1;
            min-height: 40px;
        }
        
        @media (min-width: 640px) {
            .calendar-day { min-height: 50px; }
        }
        
        .glow-effect {
            box-shadow: 0 0 30px rgba(102, 126, 234, 0.4);
        }

        .jadwal-card {
    position: relative;
    overflow: hidden;
    background: white;
    border-radius: 1.5rem;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.jadwal-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--card-color-from), var(--card-color-to));
}

.jadwal-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.jadwal-header {
    display: flex;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 2px solid #f3f4f6;
}

.jadwal-icon {
    width: 3rem;
    height: 3rem;
    border-radius: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 0.75rem;
    background: linear-gradient(135deg, var(--icon-color-from), var(--icon-color-to));
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

.jadwal-title {
    font-size: 1.125rem;
    font-weight: 700;
    color: #1f2937;
}

.jadwal-item {
    padding: 0.75rem;
    margin-bottom: 0.5rem;
    background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
    border-radius: 0.75rem;
    border-left: 3px solid var(--item-border-color);
    transition: all 0.2s ease;
}

.jadwal-item:hover {
    transform: translateX(4px);
    background: linear-gradient(135deg, #ede9fe 0%, #ddd6fe 100%);
    border-left-width: 4px;
}

.jadwal-item-label {
    font-weight: 600;
    font-size: 0.875rem;
    margin-right: 0.5rem;
}

.jadwal-item-value {
    font-size: 0.875rem;
    color: #4b5563;
}

.anggota-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.5rem 0.75rem;
    background: white;
    border-radius: 0.75rem;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
    transition: all 0.2s ease;
    margin-bottom: 0.5rem;
}

.anggota-badge:hover {
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.anggota-avatar {
    width: 2rem;
    height: 2rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.75rem;
    margin-right: 0.5rem;
    color: white;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.kelompok-section {
    padding: 1rem;
    border-radius: 1rem;
    margin-bottom: 0.75rem;
    position: relative;
    overflow: hidden;
}

.kelompok-section::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: currentColor;
}

.kelompok-title {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
}

.empty-state {
    text-align: center;
    padding: 2rem 1rem;
    color: #9ca3af;
}

.empty-icon {
    font-size: 2.5rem;
    margin-bottom: 0.5rem;
    opacity: 0.5;
}

@media (max-width: 640px) {
    .jadwal-card { padding: 1rem; }
    .jadwal-icon { width: 2.5rem; height: 2.5rem; font-size: 1.25rem; }
    .jadwal-title { font-size: 1rem; }
    .anggota-avatar { width: 1.75rem; height: 1.75rem; }
}
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Navigation -->
    <nav class="glass-effect sticky top-0 z-[999] shadow-xl">
        <div class="container mx-auto px-4 sm:px-6 py-3 sm:py-4">
            <div class="flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center space-x-3 sm:space-x-4">
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-2xl gradient-bg flex items-center justify-center text-white font-bold text-xl sm:text-2xl shadow-lg icon-float">
                        📋
                    </div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
                            Jadwal Piket
                        </h1>
                        <p class="text-xs text-gray-600 hidden sm:block">Sistem Manajemen Jadwal</p>
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <div class="text-right hidden sm:block">
                        <p class="text-sm font-semibold text-gray-800"><?php echo $_SESSION['nama']; ?></p>
                        <?php if (isAdmin()): ?>
                        <span class="badge-modern bg-gradient-to-r from-green-500 to-emerald-500 text-white">👑 Admin</span>
                        <?php else: ?>
                        <span class="text-xs text-gray-600">User Publik</span>
                        <?php endif; ?>
                    </div>
                    <a href="logout.php" class="px-3 sm:px-4 py-2 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-600 hover:to-red-700 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lg transform hover:scale-105">
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Sub Navigation -->
    <div class="bg-white border-b sticky top-[60px] sm:top-[76px] z-[998] shadow-sm">
        <div class="container mx-auto px-4 sm:px-6">
            <div class="flex space-x-1 overflow-x-auto nav-scroll">
                <a href="index.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">🏠 <span class="hidden sm:inline">Dashboard</span></a>
                <a href="jadwal_kebersihan.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🧹 <span class="hidden sm:inline">Kebersihan</span></a>
                <a href="jadwal_laundry.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">👕 <span class="hidden sm:inline">Laundry</span></a>
                <a href="jadwal_masak.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🍳 <span class="hidden sm:inline">Masak</span></a>
                <a href="jadwal_adzan.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🕌 <span class="hidden sm:inline">Adzan</span></a>
                <a href="jadwal_imam.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🤲 <span class="hidden sm:inline">Imam</span></a>
                <a href="jadwal_khutbah.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">📖 <span class="hidden sm:inline">Khutbah</span></a>
                <?php if (isAdmin()): ?>
                <a href="admin_kelola.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">⚙️ <span class="hidden sm:inline">Kelola</span></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="container mx-auto px-4 sm:px-6 py-6 sm:py-8">
        <!-- Welcome Banner -->
        <div class="gradient-bg rounded-2xl sm:rounded-3xl shadow-2xl p-6 sm:p-8 mb-6 sm:mb-8 text-white relative overflow-hidden glow-effect">
            <div class="absolute top-0 right-0 w-48 h-48 sm:w-64 sm:h-64 bg-white opacity-10 rounded-full -mr-24 sm:-mr-32 -mt-24 sm:-mt-32"></div>
            <div class="absolute bottom-0 left-0 w-32 h-32 sm:w-48 sm:h-48 bg-white opacity-10 rounded-full -ml-16 sm:-ml-24 -mb-16 sm:-mb-24"></div>
            <div class="relative z-10">
                <h2 class="text-2xl sm:text-4xl font-bold mb-2">
                    <?php echo $greeting; ?>, <?php echo $_SESSION['nama']; ?>! <?php echo $greeting_icon; ?>
                </h2>
                <p class="text-base sm:text-xl opacity-90 mb-2 sm:mb-4"><?php echo tanggal_indonesia($today); ?></p>
                <p class="text-xs sm:text-sm opacity-75">Semangat menjalankan tugas piket hari ini! 💪</p>
            </div>
        </div>

        <!-- Search Section - FIXED -->
        <div class="card-modern search-card p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="w-8 h-8 bg-purple-100 text-purple-600 rounded-xl flex items-center justify-center mr-3 text-xl">🔍</span>
                <span class="text-sm sm:text-xl">Cari Jadwal</span>
            </h3>
            
            <div class="search-wrapper">
                <div class="search-container">
                    <div class="flex gap-2 sm:gap-3">
                        <div class="search-input-wrapper">
                            <input 
                                type="text" 
                                id="searchInput" 
                                placeholder="Ketik nama..."
                                autocomplete="off"
                                class="w-full px-4 sm:px-5 py-3 sm:py-4 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                            >
                            <svg class="absolute right-3 sm:right-4 top-1/2 -translate-y-1/2 w-5 h-5 sm:w-6 sm:h-6 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            
                            <!-- Dropdown Users - FIXED -->
                            <div id="userDropdown" class="dropdown-modern">
                                <?php 
                                $current_type = '';
                                foreach ($all_users as $user): 
                                    if ($current_type != $user['jenis_user']) {
                                        $current_type = $user['jenis_user'];
                                        echo '<div class="dropdown-category-header">' . ($current_type == 'pengurus' ? '👑 Pengurus' : '👤 Santri') . '</div>';
                                    }
                                ?>
                                <div class="user-option" data-user-id="<?php echo $user['id']; ?>" data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
                                    <div class="flex items-center space-x-2 sm:space-x-3">
                                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full <?php echo $user['jenis_user'] == 'pengurus' ? 'bg-gradient-to-br from-yellow-400 to-orange-500' : 'bg-gradient-to-br from-blue-400 to-purple-500'; ?> flex items-center justify-center text-white font-bold shadow-md text-sm sm:text-base">
                                            <?php echo substr($user['nama'], 0, 1); ?>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-gray-800 text-sm sm:text-base"><?php echo htmlspecialchars($user['nama']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo ucfirst($user['jenis_user']); ?></p>
                                        </div>
                                    </div>
                                    <?php if ($user['jenis_user'] == 'pengurus'): ?>
                                    <span class="text-xs bg-yellow-200 text-yellow-800 px-2 sm:px-3 py-1 rounded-full font-semibold">P</span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <button onclick="clearSearchAndHighlight()" class="px-4 sm:px-8 py-3 sm:py-4 bg-gradient-to-r from-gray-600 to-gray-700 hover:from-gray-700 hover:to-gray-800 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lg whitespace-nowrap">
                            Reset
                        </button>
                    </div>
                </div>
            </div>
            <p id="filter-status" class="text-xs sm:text-sm text-purple-600 mt-3 sm:mt-4 font-semibold"></p>
        </div>

        <!-- Jadwal Hari Ini -->
        <div class="mb-6 sm:mb-8 jadwal-section">
            <div class="flex items-center justify-between mb-4 sm:mb-6">
                <h2 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center">
                    <span class="w-10 h-10 sm:w-12 sm:h-12 bg-gradient-to-br from-purple-500 to-pink-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 icon-float text-xl sm:text-2xl">📅</span>
                    <span class="text-xl sm:text-3xl">Jadwal Hari Ini</span>
                </h2>
            </div>

           <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
    <!-- Kebersihan Card -->
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #3b82f6; --card-color-to: #2563eb; --icon-color-from: #dbeafe; --icon-color-to: #bfdbfe; --item-border-color: #3b82f6;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #3b82f6;">🧹</div>
            <h3 class="jadwal-title">Kebersihan</h3>
        </div>
        <?php if (!empty($jadwal_hari_ini['kebersihan'])): ?>
            <div class="space-y-2 max-h-64 overflow-y-auto pr-2">
            <?php foreach ($jadwal_hari_ini['kebersihan'] as $item): ?>
            <div class="jadwal-item" data-user-id="<?php echo $item['user_id']; ?>">
                <span class="jadwal-item-label" style="color: #3b82f6;"><?php echo $item['nama_bagian']; ?>:</span>
                <span class="jadwal-item-value"><?php echo $item['nama']; ?></span>
            </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm">Belum ada jadwal</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Laundry Card -->
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #a855f7; --card-color-to: #9333ea; --icon-color-from: #f3e8ff; --icon-color-to: #e9d5ff; --item-border-color: #a855f7;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #a855f7;">👕</div>
            <h3 class="jadwal-title">Laundry</h3>
        </div>
        <?php if ($jadwal_hari_ini['laundry']): ?>
            <div class="mb-3 px-3 py-2 bg-gradient-to-r from-purple-50 to-pink-50 rounded-xl border-2 border-purple-200">
                <p class="text-xs font-bold text-purple-700 flex items-center">
                    <span class="mr-1">📅</span>
                    Kelompok <?php echo $jadwal_hari_ini['laundry']['kelompok']['nama_hari']; ?>
                </p>
            </div>
            <div class="space-y-2">
                <?php foreach ($jadwal_hari_ini['laundry']['anggota'] as $anggota): ?>
                <div class="anggota-badge" data-user-id="<?php echo $anggota['id']; ?>">
                    <div class="anggota-avatar bg-gradient-to-br from-purple-500 to-pink-500">
                        <?php echo substr($anggota['nama'], 0, 1); ?>
                    </div>
                    <span class="text-sm font-semibold text-gray-800"><?php echo $anggota['nama']; ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm"><?php echo ($day_of_week == 5) ? 'Hari Jumat libur laundry 🕌' : 'Belum ada jadwal'; ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Masak & Belanja Card -->
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #ef4444; --card-color-to: #dc2626; --icon-color-from: #fee2e2; --icon-color-to: #fecaca; --item-border-color: #ef4444;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #ef4444;">🍳</div>
            <h3 class="jadwal-title">Masak & Belanja</h3>
        </div>
        <?php if ($jadwal_hari_ini['masak']): ?>
            <div class="space-y-3">
                <!-- MASAK -->
                <div class="kelompok-section bg-gradient-to-br from-red-50 to-orange-50 border-2 border-red-200" style="color: #ef4444;">
                    <div class="kelompok-title text-red-700">
                        <span class="mr-2">🍳</span> MASAK HARI INI
                    </div>
                    <p class="text-sm font-bold text-gray-800 mb-2 pl-4"><?php echo $jadwal_hari_ini['masak']['kelompok_masak']['nama_kelompok']; ?></p>
                    <?php if (!empty($jadwal_hari_ini['masak']['anggota_masak'])): ?>
                    <div class="space-y-2 pl-4">
                        <?php foreach ($jadwal_hari_ini['masak']['anggota_masak'] as $anggota): ?>
                        <div class="anggota-badge" data-user-id="<?php echo $anggota['id']; ?>">
                            <div class="anggota-avatar bg-gradient-to-br from-red-500 to-orange-500">
                                <?php echo substr($anggota['nama'], 0, 1); ?>
                            </div>
                            <span class="text-sm font-semibold text-gray-800"><?php echo $anggota['nama']; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- BELANJA -->
                <?php if ($jadwal_hari_ini['masak']['kelompok_belanja']): ?>
                <div class="kelompok-section bg-gradient-to-br from-orange-50 to-yellow-50 border-2 border-orange-200" style="color: #f97316;">
                    <div class="kelompok-title text-orange-700">
                        <span class="mr-2">🛒</span> BELANJA (3 HARI)
                    </div>
                    <p class="text-sm font-bold text-gray-800 mb-2 pl-4"><?php echo $jadwal_hari_ini['masak']['kelompok_belanja']['nama_kelompok']; ?></p>
                    <?php if (!empty($jadwal_hari_ini['masak']['anggota_belanja'])): ?>
                    <div class="space-y-2 pl-4">
                        <?php foreach ($jadwal_hari_ini['masak']['anggota_belanja'] as $anggota): ?>
                        <div class="anggota-badge" data-user-id="<?php echo $anggota['id']; ?>">
                            <div class="anggota-avatar bg-gradient-to-br from-orange-500 to-yellow-500">
                                <?php echo substr($anggota['nama'], 0, 1); ?>
                            </div>
                            <span class="text-sm font-semibold text-gray-800"><?php echo $anggota['nama']; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="kelompok-section bg-gray-50 border-2 border-gray-200">
                    <p class="text-xs text-gray-500 italic text-center">Tidak ada belanja hari ini</p>
                </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm">Belum ada kelompok masak</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Adzan Card -->
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #10b981; --card-color-to: #059669; --icon-color-from: #d1fae5; --icon-color-to: #a7f3d0; --item-border-color: #10b981;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #10b981;">🕌</div>
            <h3 class="jadwal-title">Adzan</h3>
        </div>
        <?php if (!empty($jadwal_hari_ini['adzan'])): ?>
            <div class="space-y-2 max-h-64 overflow-y-auto pr-2">
            <?php foreach ($jadwal_hari_ini['adzan'] as $item): ?>
            <div class="jadwal-item" data-user-id="<?php echo $item['user_id']; ?>">
                <span class="jadwal-item-label" style="color: #10b981;"><?php echo ucfirst($item['waktu_sholat']); ?>:</span>
                <span class="jadwal-item-value"><?php echo $item['nama']; ?></span>
            </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm">Belum ada jadwal</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Imam Card -->
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #f59e0b; --card-color-to: #d97706; --icon-color-from: #fef3c7; --icon-color-to: #fde68a; --item-border-color: #f59e0b;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #f59e0b;">🤲</div>
            <h3 class="jadwal-title">Imam</h3>
        </div>
        <?php if (!empty($jadwal_hari_ini['imam'])): ?>
            <div class="space-y-2 max-h-64 overflow-y-auto pr-2">
            <?php foreach ($jadwal_hari_ini['imam'] as $item): ?>
            <div class="jadwal-item" data-user-id="<?php echo $item['user_id']; ?>">
                <span class="jadwal-item-label" style="color: #f59e0b;"><?php echo ucfirst($item['waktu_sholat']); ?>:</span>
                <span class="jadwal-item-value"><?php echo $item['nama']; ?></span>
            </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm">Belum ada jadwal</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Khutbah Card (Only on Friday) -->
    <?php if (date('N', strtotime($today)) == 5): ?>
    <div class="jadwal-card p-4 sm:p-6" style="--card-color-from: #6366f1; --card-color-to: #4f46e5; --icon-color-from: #e0e7ff; --icon-color-to: #c7d2fe; --item-border-color: #6366f1;">
        <div class="jadwal-header">
            <div class="jadwal-icon" style="color: #6366f1;">📖</div>
            <h3 class="jadwal-title">Khutbah Jumat</h3>
        </div>
        <?php if ($jadwal_hari_ini['khutbah']): ?>
            <div class="p-4 bg-gradient-to-br from-indigo-50 to-purple-50 rounded-xl border-2 border-indigo-200">
                <div class="flex items-center" data-user-id="<?php echo $jadwal_hari_ini['khutbah']['user_id']; ?>">
                    <div class="anggota-avatar bg-gradient-to-br from-indigo-500 to-purple-500 mr-3">
                        <?php echo substr($jadwal_hari_ini['khutbah']['nama'], 0, 1); ?>
                    </div>
                    <p class="text-sm font-bold text-gray-800"><?php echo $jadwal_hari_ini['khutbah']['nama']; ?></p>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <p class="text-sm">Belum ada jadwal</p>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

        <!-- Info Box Rotasi -->
        <div class="bg-gradient-to-r from-orange-50 to-red-50 border-l-4 border-orange-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
            <h3 class="font-bold text-orange-800 mb-2 sm:mb-3 text-base sm:text-lg flex items-center"><span class="mr-2">ℹ️</span>Sistem Rotasi Masak & Belanja</h3>
            <ul class="list-disc list-inside text-xs sm:text-sm text-orange-700 space-y-1">
                <li><strong>Jadwal Masak:</strong> Rotasi setiap hari</li>
                <li><strong>Jadwal Belanja:</strong> Setiap 3 hari sekali</li>
                <li><strong>Sistem Otomatis:</strong> Generate otomatis</li>
            </ul>
        </div>

        <!-- Kalender Tahunan -->
        <div class="card-modern p-4 sm:p-8 mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-6 sm:mb-8 gap-4">
                <h2 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center">
                    <span class="w-10 h-10 sm:w-12 sm:h-12 bg-gradient-to-br from-orange-500 to-red-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl sm:text-2xl">📅</span>
                    <span class="text-xl sm:text-3xl">Kalender <?php echo $selected_year; ?></span>
                </h2>
                <div class="flex space-x-2 sm:space-x-3">
                    <a href="?year=<?php echo $selected_year - 1; ?>" class="px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md hover:shadow-lg font-semibold text-sm sm:text-base">← <?php echo $selected_year - 1; ?></a>
                    <a href="?year=<?php echo $selected_year + 1; ?>" class="px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-orange-500 to-red-500 hover:from-orange-600 hover:to-red-600 text-white rounded-xl transition shadow-md hover:shadow-lg font-semibold text-sm sm:text-base"><?php echo $selected_year + 1; ?> →</a>
                </div>
            </div>

            <!-- Legend -->
            <div class="mb-4 sm:mb-6 flex flex-wrap gap-2 sm:gap-4 p-3 sm:p-4 bg-gray-50 rounded-xl">
                <div class="flex items-center space-x-2">
                    <div class="w-5 h-5 sm:w-6 sm:h-6 rounded bg-gradient-to-br from-green-100 to-green-300 border-2 border-green-500"></div>
                    <span class="text-xs sm:text-sm font-semibold text-gray-700">Hari Ini</span>
                </div>
                <div class="flex items-center space-x-2">
                    <div class="w-5 h-5 sm:w-6 sm:h-6 rounded bg-gradient-to-br from-yellow-100 to-yellow-300 border-2 border-yellow-500"></div>
                    <span class="text-xs sm:text-sm font-semibold text-gray-700">Libur</span>
                </div>
                <div class="flex items-center space-x-2">
                    <div class="w-5 h-5 sm:w-6 sm:h-6 rounded bg-gradient-to-br from-blue-100 to-blue-300 border-2 border-blue-500"></div>
                    <span class="text-xs sm:text-sm font-semibold text-gray-700">Kerja Bakti</span>
                </div>
            </div>

            <!-- 12 Months Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 sm:gap-6">
                <?php
                $month_names = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                $month_colors = ['from-red-500 to-pink-500', 'from-pink-500 to-rose-500', 'from-orange-500 to-amber-500', 'from-amber-500 to-yellow-500', 'from-lime-500 to-green-500', 'from-green-500 to-emerald-500', 'from-emerald-500 to-teal-500', 'from-teal-500 to-cyan-500', 'from-cyan-500 to-sky-500', 'from-blue-500 to-indigo-500', 'from-indigo-500 to-purple-500', 'from-purple-500 to-fuchsia-500'];
                
                for ($month = 1; $month <= 12; $month++):
                    $firstDay = date('w', strtotime("$selected_year-$month-01"));
                    $daysInMonth = date('t', strtotime("$selected_year-$month-01"));
                ?>
                <div class="bg-white rounded-xl shadow-lg overflow-hidden border-2 border-gray-200 hover:shadow-xl transition">
                    <div class="bg-gradient-to-r <?php echo $month_colors[$month - 1]; ?> text-white p-2 sm:p-3 text-center">
                        <h3 class="font-bold text-sm sm:text-lg"><?php echo $month_names[$month - 1]; ?></h3>
                        <p class="text-xs opacity-90"><?php echo $selected_year; ?></p>
                    </div>
                    <div class="p-2">
                        <div class="grid grid-cols-7 gap-1 mb-1">
                            <?php
                            $dayHeaders = ['M', 'S', 'S', 'R', 'K', 'J', 'S'];
                            $dayHeaderColors = ['text-red-600', 'text-gray-600', 'text-gray-600', 'text-gray-600', 'text-gray-600', 'text-green-600', 'text-gray-600'];
                            for ($i = 0; $i < 7; $i++): ?>
                                <div class="text-center text-xs font-bold <?php echo $dayHeaderColors[$i]; ?>"><?php echo $dayHeaders[$i]; ?></div>
                            <?php endfor; ?>
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <?php for ($i = 0; $i < $firstDay; $i++): ?>
                                <div class="bg-gray-100 rounded opacity-30 calendar-day"></div>
                            <?php endfor;
                            
                            for ($day = 1; $day <= $daysInMonth; $day++):
                                $date = sprintf("%d-%02d-%02d", $selected_year, $month, $day);
                                $dayOfWeek = date('w', strtotime($date));
                                $classes = ['rounded', 'text-center', 'flex', 'flex-col', 'items-center', 'justify-center', 'calendar-day', 'text-xs', 'font-semibold', 'border-2', 'transition', 'hover:scale-110'];
                                
                                if ($date == $today) {
                                    $classes[] = 'bg-gradient-to-br from-green-100 to-green-300 border-green-500 shadow-lg';
                                } elseif (isset($all_events[$date])) {
                                    $classes[] = (strpos($all_events[$date], 'Kerja Bakti') !== false) ? 'bg-gradient-to-br from-blue-100 to-blue-300 border-blue-500' : 'bg-gradient-to-br from-yellow-100 to-yellow-300 border-yellow-500';
                                } elseif ($dayOfWeek == 0) {
                                    $classes[] = 'bg-red-50 border-red-200';
                                } elseif ($dayOfWeek == 6) {
                                    $classes[] = 'bg-blue-50 border-blue-200';
                                } else {
                                    $classes[] = 'bg-white border-gray-200 hover:bg-gray-100';
                                }
                                $title = isset($all_events[$date]) ? htmlspecialchars($all_events[$date]) : '';
                            ?>
                                <div class="<?php echo implode(' ', $classes); ?>" title="<?php echo $title; ?>">
                                    <span class="<?php echo ($dayOfWeek == 0) ? 'text-red-600' : 'text-gray-800'; ?>"><?php echo $day; ?></span>
                                    <?php if (isset($all_events[$date])): ?>
                                        <span class="text-[8px]"><?php echo (strpos($all_events[$date], 'Kerja Bakti') !== false) ? '🧹' : (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $all_events[$date], $m) ? $m[0] : '🎉'); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>
        </div>

        <!-- Events List -->
        <div class="card-modern p-4 sm:p-8 mb-6 sm:mb-8">
            <h2 class="text-xl sm:text-2xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-yellow-500 to-orange-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-lg sm:text-2xl">🎉</span>
                <span class="text-lg sm:text-2xl">Hari Penting <?php echo $selected_year; ?></span>
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                <?php foreach ($all_events as $date => $event): 
                    $is_kerja_bakti = strpos($event, 'Kerja Bakti') !== false;
                ?>
                <div class="p-3 sm:p-4 bg-gradient-to-br from-gray-50 to-gray-100 rounded-xl border-l-4 <?php echo $is_kerja_bakti ? 'border-blue-500' : 'border-yellow-500'; ?> hover:shadow-lg transition">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <p class="text-sm sm:text-lg font-bold text-gray-800 mb-1"><?php echo $event; ?></p>
                            <p class="text-xs sm:text-sm text-gray-600"><?php echo tanggal_indonesia($date); ?></p>
                            <p class="text-xs text-gray-500 mt-1"><?php $hari_indo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']; echo $hari_indo[date('w', strtotime($date))]; ?></p>
                        </div>
                        <div class="text-2xl sm:text-3xl ml-2"><?php echo $is_kerja_bakti ? '🧹' : (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $event, $m) ? $m[0] : '🎉'); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="text-center py-4 sm:py-6">
            <p class="text-xs sm:text-sm text-gray-500">© 2025 Jadwal Piket Qodr • Developed by Humam Iskandar</p>
        </div>
    </div>

    <script>
        let selectedUserId = null;
        let currentFocus = -1;

        class SearchUsers {
            constructor() {
                this.searchInput = document.getElementById('searchInput');
                this.dropdown = document.getElementById('userDropdown');
                this.filterStatus = document.getElementById('filter-status');
                this.init();
            }

            init() {
                if (!this.searchInput || !this.dropdown) return;

                this.searchInput.addEventListener('input', (e) => {
                    this.filterUsers(e.target.value);
                    currentFocus = -1;
                });

                this.searchInput.addEventListener('focus', () => {
                    if (this.searchInput.value.length > 0) {
                        this.showDropdown();
                    }
                });

                this.searchInput.addEventListener('keydown', (e) => {
                    const items = this.getVisibleItems();
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        currentFocus++;
                        this.setActiveItem(items);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        currentFocus--;
                        this.setActiveItem(items);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (currentFocus > -1 && items[currentFocus]) {
                            items[currentFocus].click();
                        }
                    } else if (e.key === 'Escape') {
                        this.hideDropdown();
                        currentFocus = -1;
                    }
                });

                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.search-input-wrapper')) {
                        this.hideDropdown();
                    }
                });

                this.dropdown.addEventListener('click', (e) => {
                    const option = e.target.closest('.user-option');
                    if (option) {
                        this.selectUser(option.dataset.userId, option.dataset.userName);
                    }
                });
            }

            getVisibleItems() {
                return Array.from(this.dropdown.querySelectorAll('.user-option:not(.hidden-item)'));
            }

            setActiveItem(items) {
                this.removeActiveState();
                if (!items.length) return;
                if (currentFocus >= items.length) currentFocus = 0;
                if (currentFocus < 0) currentFocus = items.length - 1;
                items[currentFocus].classList.add('active');
                items[currentFocus].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }

            removeActiveState() {
                this.dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('active'));
            }

            showDropdown() {
                this.dropdown.classList.add('show');
            }

            hideDropdown() {
                this.dropdown.classList.remove('show');
                this.removeActiveState();
            }

            filterUsers(query) {
                const items = this.dropdown.querySelectorAll('.user-option');
                const headers = this.dropdown.querySelectorAll('.dropdown-category-header');
                const lowerQuery = query.toLowerCase().trim();

                if (lowerQuery.length === 0) {
                    this.hideDropdown();
                    return;
                }

                let visiblePengurus = false, visibleSantri = false;

                items.forEach(item => {
                    const name = item.dataset.userName.toLowerCase();
                    if (name.includes(lowerQuery)) {
                        item.classList.remove('hidden-item');
                        let prev = item.previousElementSibling;
                        while (prev) {
                            if (prev.classList.contains('dropdown-category-header')) {
                                if (prev.textContent.includes('Pengurus')) visiblePengurus = true;
                                else visibleSantri = true;
                                break;
                            }
                            prev = prev.previousElementSibling;
                        }
                    } else {
                        item.classList.add('hidden-item');
                    }
                });

                headers.forEach(header => {
                    header.style.display = header.textContent.includes('Pengurus') ? (visiblePengurus ? '' : 'none') : (visibleSantri ? '' : 'none');
                });

                this.showDropdown();
            }

            selectUser(userId, userName) {
                this.searchInput.value = userName;
                this.hideDropdown();
                this.highlightUser(userId, userName);
            }

            highlightUser(userId, userName) {
                selectedUserId = userId;
                document.querySelectorAll('.highlight-user').forEach(el => el.classList.remove('highlight-user'));
                document.querySelectorAll(`[data-user-id="${userId}"]`).forEach(el => {
                    if (!el.classList.contains('user-option')) {
                        el.classList.add('highlight-user');
                    }
                });
                this.filterStatus.textContent = `✓ Menampilkan jadwal untuk: ${userName}`;
                const firstHighlight = document.querySelector('.highlight-user');
                if (firstHighlight) {
                    setTimeout(() => firstHighlight.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
                }
            }

            clearSearch() {
                this.searchInput.value = '';
                this.filterStatus.textContent = '';
                this.hideDropdown();
                currentFocus = -1;
                selectedUserId = null;
                document.querySelectorAll('.highlight-user').forEach(el => el.classList.remove('highlight-user'));
                this.dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('hidden-item'));
                this.dropdown.querySelectorAll('.dropdown-category-header').forEach(header => header.style.display = '');
            }
        }

        const searchUsers = new SearchUsers();
        function clearSearchAndHighlight() { searchUsers.clearSearch(); }

        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        // Nav shadow on scroll + close dropdown
        window.addEventListener('scroll', () => {
            const nav = document.querySelector('nav');
            if (window.scrollY > 100) nav?.classList.add('shadow-2xl');
            else nav?.classList.remove('shadow-2xl');
            
            // Close dropdown when scrolling
            searchUsers.hideDropdown();
        });

        // Mobile nav scroll to active
        if (window.innerWidth < 768) {
            const navScroll = document.querySelector('.nav-scroll');
            const activeLink = navScroll?.querySelector('.active');
            if (activeLink) setTimeout(() => activeLink.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' }), 100);
        }

        // Year nav loading state
        document.querySelectorAll('a[href*="year="]').forEach(link => {
            link.addEventListener('click', function() {
                this.innerHTML = '<span class="inline-block animate-spin mr-2">⏳</span>' + this.innerHTML;
                this.classList.add('opacity-75', 'pointer-events-none');
            });
        });

        // Touch interactions
        if ('ontouchstart' in window) {
            document.querySelectorAll('.card-modern').forEach(card => {
                card.addEventListener('touchstart', function() { this.style.transform = 'scale(0.98)'; });
                card.addEventListener('touchend', function() { this.style.transform = ''; });
            });
        }

        // Fade-in animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
            .fade-in { animation: fadeIn 0.5s ease-out forwards; }
        `;
        document.head.appendChild(style);

        // Intersection observer for fade-in
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('fade-in');
                    observer.unobserve(entry.target);
                }
            });
        }, { root: null, rootMargin: '50px', threshold: 0.01 });
        document.querySelectorAll('.card-modern').forEach(card => observer.observe(card));

        // Tooltip for calendar
        document.querySelectorAll('[title]').forEach(el => {
            if (el.getAttribute('title')) {
                el.addEventListener('mouseenter', function() {
                    const tooltip = document.createElement('div');
                    tooltip.className = 'fixed z-50 bg-gray-900 text-white text-xs rounded-lg py-2 px-3 shadow-xl pointer-events-none';
                    tooltip.style.maxWidth = '200px';
                    tooltip.textContent = this.getAttribute('title');
                    tooltip.id = 'custom-tooltip';
                    document.body.appendChild(tooltip);
                    const rect = this.getBoundingClientRect();
                    tooltip.style.left = rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2) + 'px';
                    tooltip.style.top = rect.top - tooltip.offsetHeight - 8 + 'px';
                    this.setAttribute('data-title', this.getAttribute('title'));
                    this.removeAttribute('title');
                });
                el.addEventListener('mouseleave', function() {
                    document.getElementById('custom-tooltip')?.remove();
                    if (this.getAttribute('data-title')) {
                        this.setAttribute('title', this.getAttribute('data-title'));
                        this.removeAttribute('data-title');
                    }
                });
            }
        });

        console.log('✅ Dashboard Modern loaded successfully!');
    </script>
</body>
</html>