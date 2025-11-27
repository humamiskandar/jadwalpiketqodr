<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$success = '';
$error = '';

// Handle manual edit (admin only)
if (isset($_POST['edit_jadwal']) && isAdmin()) {
    $jadwal_id = clean_input($_POST['jadwal_id']);
    $user_id = clean_input($_POST['user_id']);

    // Validasi user_id apakah benar-benar pengurus atau santri
    $query_user = "SELECT id FROM users WHERE id = '$user_id' AND role = 'publik'";
    $result_user = mysqli_query($conn, $query_user);
    if (mysqli_num_rows($result_user) == 0) {
        $error = "User tidak ditemukan atau bukan publik!";
    } else {
        $query_update = "UPDATE jadwal_adzan SET user_id = '$user_id' WHERE id = '$jadwal_id'";
        if (mysqli_query($conn, $query_update)) {
            $success = "Jadwal berhasil diubah!";
        } else {
            $error = "Gagal mengubah jadwal: " . mysqli_error($conn);
        }
    }
}

// Handle generate jadwal (admin only) - Generate Adzan berdasarkan Imam
if (isset($_POST['generate_jadwal']) && isAdmin()) {
    $tanggal_mulai = clean_input($_POST['tanggal_mulai']);
    $jumlah_hari = clean_input($_POST['jumlah_hari']);

    if ($jumlah_hari < 1) {
        $error = "Jumlah hari harus minimal 1.";
    } else {
        // Tanggal adzan mulai dari hari berikutnya (shift +1 dari imam)
        $tanggal_awal_adzan = date('Y-m-d', strtotime($tanggal_mulai . ' +1 day'));
        $tanggal_akhir_adzan = date('Y-m-d', strtotime($tanggal_awal_adzan . " +" . ($jumlah_hari - 1) . " days"));
        
        // Jadwal imam yang dibutuhkan sama dengan periode inputan
        $tanggal_imam_start = $tanggal_mulai;
        $tanggal_imam_end = date('Y-m-d', strtotime($tanggal_mulai . " +" . ($jumlah_hari - 1) . " days"));

        // Ambil jadwal imam untuk periode yang sesuai
        $query_imam = "SELECT tanggal, waktu_sholat, user_id 
                       FROM jadwal_imam 
                       WHERE tanggal >= '$tanggal_imam_start' AND tanggal <= '$tanggal_imam_end' 
                       ORDER BY tanggal, FIELD(waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
        $result_imam = mysqli_query($conn, $query_imam);
        $jadwal_imam = mysqli_fetch_all($result_imam, MYSQLI_ASSOC);

        if (!empty($jadwal_imam)) {
            // Hapus jadwal adzan yang ada untuk periode baru
            $query_delete = "DELETE FROM jadwal_adzan WHERE tanggal >= '$tanggal_awal_adzan' AND tanggal <= '$tanggal_akhir_adzan'";
            mysqli_query($conn, $query_delete);

            // Reorganisasi jadwal imam berdasarkan pola Maghrib-Isya (hari H) + Subuh-Dzuhur-Ashar (hari H+1)
            $jadwal_per_periode = [];
            
            foreach ($jadwal_imam as $imam) {
                $tanggal = $imam['tanggal'];
                $waktu = $imam['waktu_sholat'];
                $user_id = $imam['user_id'];
                
                // Maghrib dan Isya masuk ke periode yang sama dengan tanggalnya
                if ($waktu == 'maghrib' || $waktu == 'isya') {
                    $periode_key = $tanggal;
                    $jadwal_per_periode[$periode_key][$waktu] = $user_id;
                }
                // Subuh, Dzuhur, Ashar masuk ke periode hari sebelumnya (karena ini lanjutan dari Maghrib kemarin)
                else if ($waktu == 'subuh' || $waktu == 'dzuhur' || $waktu == 'ashar') {
                    $periode_key = date('Y-m-d', strtotime($tanggal . ' -1 day'));
                    $jadwal_per_periode[$periode_key][$waktu] = $user_id;
                }
            }

            $waktu_sholat = ['maghrib', 'isya', 'subuh', 'dzuhur', 'ashar'];
            $inserted_count = 0;
            $missing_schedules = [];

            // Generate jadwal adzan (shift +1 hari dari imam)
            foreach ($jadwal_per_periode as $periode_imam => $waktu_list) {
                $tanggal_adzan = date('Y-m-d', strtotime($periode_imam . ' +1 day'));
                
                // Validasi kelengkapan 5 waktu sholat
                $jadwal_lengkap = true;
                $user_id_periode = null;
                
                foreach ($waktu_sholat as $waktu) {
                    if (!isset($waktu_list[$waktu])) {
                        $missing_schedules[] = "Imam " . ucfirst($waktu) . " - " . date('d/m/Y', strtotime($periode_imam)) . " tidak ada";
                        $jadwal_lengkap = false;
                        break;
                    }
                    
                    // Ambil user_id (seharusnya sama untuk semua waktu dalam satu periode)
                    if ($user_id_periode === null) {
                        $user_id_periode = $waktu_list[$waktu];
                    } else if ($user_id_periode != $waktu_list[$waktu]) {
                        $missing_schedules[] = "Periode " . date('d/m/Y', strtotime($periode_imam)) . " memiliki user berbeda (tidak konsisten)";
                        $jadwal_lengkap = false;
                        break;
                    }
                }

                // Hanya insert jika jadwal imam lengkap dan konsisten
                if ($jadwal_lengkap && $user_id_periode !== null) {
                    // Pastikan tanggal adzan dalam rentang yang diminta
                    if (strtotime($tanggal_adzan) >= strtotime($tanggal_awal_adzan) && 
                        strtotime($tanggal_adzan) <= strtotime($tanggal_akhir_adzan)) {
                        
                        foreach ($waktu_sholat as $waktu) {
                            $query_insert = "INSERT INTO jadwal_adzan (tanggal, waktu_sholat, user_id) 
                                           VALUES ('$tanggal_adzan', '$waktu', '$user_id_periode')";
                            if (mysqli_query($conn, $query_insert)) {
                                $inserted_count++;
                            }
                        }
                    }
                }
            }

            if (!empty($missing_schedules)) {
                $total_expected = $jumlah_hari * 5; // jumlah hari x 5 waktu sholat
                $error = "Jadwal berhasil di-generate ($inserted_count dari $total_expected jadwal), namun ada masalah:<br>" . implode("<br>", array_slice($missing_schedules, 0, 10));
                if (count($missing_schedules) > 10) {
                    $error .= "<br>... dan " . (count($missing_schedules) - 10) . " lainnya.";
                }
                $error .= "<br><br>💡 <strong>Tips:</strong> Pastikan jadwal imam sudah di-generate dengan benar untuk periode yang sama.";
            } else {
                $total_periode = $inserted_count / 5;
                $success = "Jadwal adzan berhasil di-generate! Total $inserted_count jadwal ($total_periode hari) telah dibuat untuk periode " . date('d/m/Y', strtotime($tanggal_awal_adzan)) . " - " . date('d/m/Y', strtotime($tanggal_akhir_adzan)) . ".";
            }
        } else {
            $error = "Jadwal imam tidak ditemukan untuk periode " . date('d/m/Y', strtotime($tanggal_imam_start)) . " - " . date('d/m/Y', strtotime($tanggal_imam_end)) . "! Generate jadwal imam terlebih dahulu.";
        }
    }
}

// Get current month
$selected_month = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$start_of_month = $selected_month . '-01';
$end_of_month = date('Y-m-t', strtotime($start_of_month));

// Get jadwal for the month
$query_jadwal = "SELECT ja.*, u.nama, u.id as user_id, u.jenis_user 
                 FROM jadwal_adzan ja 
                 JOIN users u ON ja.user_id = u.id 
                 WHERE ja.tanggal >= '$start_of_month' AND ja.tanggal <= '$end_of_month'
                 ORDER BY ja.tanggal, FIELD(ja.waktu_sholat, 'subuh', 'dzuhur', 'ashar', 'maghrib', 'isya')";
$result_jadwal = mysqli_query($conn, $query_jadwal);

$jadwal_by_date = [];
while ($row = mysqli_fetch_assoc($result_jadwal)) {
    $jadwal_by_date[$row['tanggal']][$row['waktu_sholat']] = $row;
}

// Get all users for dropdown
$query_users = "SELECT * FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
$result_users = mysqli_query($conn, $query_users);
$all_users = mysqli_fetch_all($result_users, MYSQLI_ASSOC);

// Get today's date for highlighting
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Adzan</title>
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
        DROPDOWN SEARCH - FIXED VERSION FOR STICKY NAV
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
            /* z-index: 30; */ /* Dihapus karena diatur oleh JS */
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

        .dropdown-header {
            padding: 8px 16px;
            font-weight: 700;
            color: #4b5563;
            background-color: #f3f4f6;
            border-bottom: 1px solid #d1d5db;
        }

        .today-row {
            background-color: #f0f9ff; /* Warna latar untuk hari ini */
        }

        .table-header {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        }

        .table-row {
            transition: all 0.2s ease;
        }

        .table-row:hover {
            background: linear-gradient(to right, #f8fafc, #f1f5f9);
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }

        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 2rem;
            border-radius: 1.5rem;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .glow-effect {
            box-shadow: 0 0 30px rgba(102, 126, 234, 0.4);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in { animation: fadeIn 0.5s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Navigation -->
    <nav class="glass-effect sticky top-0 z-[999] shadow-xl">
        <div class="container mx-auto px-4 sm:px-6 py-3 sm:py-4">
            <div class="flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center space-x-3 sm:space-x-4">
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-2xl gradient-bg flex items-center justify-center text-white font-bold text-xl sm:text-2xl shadow-lg icon-float">🕌</div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">Jadwal Adzan</h1>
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
                    <a href="logout.php" class="px-3 sm:px-4 py-2 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-600 hover:to-red-700 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lg transform hover:scale-105">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Sub Navigation -->
    <div class="bg-white border-b sticky top-[60px] sm:top-[76px] z-[998] shadow-sm">
        <div class="container mx-auto px-4 sm:px-6">
            <div class="flex space-x-1 overflow-x-auto nav-scroll">
                <a href="index.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🏠 <span class="hidden sm:inline">Dashboard</span></a>
                <a href="jadwal_kebersihan.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🧹 <span class="hidden sm:inline">Kebersihan</span></a>
                <a href="jadwal_laundry.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">👕 <span class="hidden sm:inline">Laundry</span></a>
                <a href="jadwal_masak.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🍳 <span class="hidden sm:inline">Masak</span></a>
                <a href="jadwal_adzan.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">🕌 <span class="hidden sm:inline">Adzan</span></a>
                <a href="jadwal_imam.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">🤲 <span class="hidden sm:inline">Imam</span></a>
                <a href="jadwal_khutbah.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">📖 <span class="hidden sm:inline">Khutbah</span></a>
                <?php if (isAdmin()): ?>
                <a href="admin_kelola.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">⚙️ <span class="hidden sm:inline">Kelola</span></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="container mx-auto px-4 sm:px-6 py-6 sm:py-8">
        <?php if ($success): ?>
        <div class="bg-gradient-to-r from-green-50 to-emerald-50 border-l-4 border-green-500 text-green-700 p-4 sm:p-5 mb-6 rounded-xl shadow-md fade-in">
            <div class="flex items-center">
                <span class="text-xl sm:text-2xl mr-3">✅</span>
                <p class="font-semibold text-sm sm:text-base"><?php echo $success; ?></p>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="bg-gradient-to-r from-red-50 to-rose-50 border-l-4 border-red-500 text-red-700 p-4 sm:p-5 mb-6 rounded-xl shadow-md fade-in">
            <div class="flex items-center">
                <span class="text-xl sm:text-2xl mr-3">⚠️</span>
                <p class="font-semibold text-sm sm:text-base"><?php echo $error; ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="gradient-bg rounded-2xl sm:rounded-3xl shadow-2xl p-6 sm:p-8 mb-6 sm:mb-8 text-white relative overflow-hidden glow-effect">
            <div class="absolute top-0 right-0 w-48 h-48 sm:w-64 sm:h-64 bg-white opacity-10 rounded-full -mr-24 sm:-mr-32 -mt-24 sm:-mt-32"></div>
            <div class="absolute bottom-0 left-0 w-32 h-32 sm:w-48 sm:h-48 bg-white opacity-10 rounded-full -ml-16 sm:-ml-24 -mb-16 sm:-mb-24"></div>
            <div class="relative z-10">
                <h2 class="text-2xl sm:text-4xl font-bold mb-2 flex items-center">
                    <span class="text-4xl sm:text-5xl mr-3 sm:mr-4">🕌</span>
                    <span class="text-2xl sm:text-4xl">Jadwal Adzan</span>
                </h2>
                <p class="text-base sm:text-xl opacity-90"><?php echo date('F Y', strtotime($selected_month)); ?></p>
            </div>
        </div>

        <?php if (isAdmin()): ?>
        <!-- Form Generate Jadwal
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-green-400 to-emerald-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl">⚡</span>
                <span class="text-sm sm:text-xl">Generate Jadwal Adzan</span>
            </h3>
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">Tanggal Mulai (Jadwal Imam)</label>
                        <input type="date" name="tanggal_mulai" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">Jumlah Hari</label>
                        <input type="number" name="jumlah_hari" required min="1" value="30" class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                    </div>
                </div>
                <div class="p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl">
                    <p class="text-xs font-bold text-blue-800 mb-2">💡 Sistem Generate:</p>
                    <ul class="text-xs text-blue-700 space-y-1">
                        <li>• Jadwal adzan diambil dari jadwal imam hari sebelumnya.</li>
                        <li>• Contoh: Santri A menjadi Imam Selasa (Subuh s/d Isya) → Santri A menjadi Adzan Senin (Maghrib s/d Ashar).</li>
                    </ul>
                </div>
                <div class="bg-yellow-50 border-l-4 border-yellow-500 p-4 rounded-lg">
                    <p class="text-xs sm:text-sm text-yellow-800 font-semibold">⚠️ Pastikan jadwal imam sudah di-generate terlebih dahulu!</p>
                </div>
                <button type="submit" name="generate_jadwal" class="w-full px-6 py-3 sm:py-4 bg-gradient-to-r from-green-600 to-emerald-600 hover:from-green-700 hover:to-emerald-700 text-white font-bold rounded-xl transition shadow-lg hover:shadow-xl text-sm sm:text-base">🔄 Generate Jadwal Adzan</button>
            </form>
        </div> -->

        <!-- Form Edit Manual Jadwal -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-blue-100 text-blue-600 rounded-xl flex items-center justify-center mr-2 sm:mr-3 text-xl">✏️</span>
                <span class="text-sm sm:text-xl">Edit Jadwal Manual</span>
            </h3>
            <form method="POST" class="space-y-4">
                <div>
                    <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">ID Jadwal</label>
                    <input type="number" name="jadwal_id" required min="1" class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 transition" placeholder="Masukkan ID jadwal">
                </div>
                <div>
                    <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">Pilih User Baru</label>
                    <select name="user_id" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 transition">
                        <option value="">-- Pilih User --</option>
                        <?php foreach ($all_users as $user): ?>
                        <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['nama']) . ' (' . $user['jenis_user'] . ')'; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" name="edit_jadwal" class="w-full px-6 py-3 sm:py-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold rounded-xl transition shadow-lg hover:shadow-xl text-sm sm:text-base">🔄 Update Jadwal Adzan</button>
            </form>
        </div>
        <?php endif; ?>

        <!-- Search Section -->
        <div class="card-modern search-card p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="w-8 h-8 bg-purple-100 text-purple-600 rounded-xl flex items-center justify-center mr-3 text-xl">🔍</span>
                <span class="text-sm sm:text-xl">Cari Jadwal Berdasarkan Nama</span>
            </h3>
            
            <div class="search-wrapper">
                <div class="search-container">
                    <div class="flex gap-2 sm:gap-3">
                        <div class="search-input-wrapper">
                            <input 
                                type="text" 
                                id="searchInput" 
                                placeholder="Ketik nama untuk mencari jadwal..."
                                autocomplete="off"
                                class="w-full px-4 sm:px-5 py-3 sm:py-4 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                            >
                            <svg class="absolute right-3 sm:right-4 top-1/2 -translate-y-1/2 w-5 h-5 sm:w-6 sm:h-6 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            
                            <!-- Dropdown Users - FIXED -->
                            <div id="userDropdown" class="dropdown-modern">
                                <div class="dropdown-header">Pengurus</div>
                                <?php foreach ($all_users as $user): ?>
                                    <?php if ($user['jenis_user'] === 'pengurus'): ?>
                                    <div class="user-option" data-user-id="<?php echo $user['id']; ?>" data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
                                        <div class="flex items-center space-x-2 sm:space-x-3">
                                            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-gradient-to-br from-yellow-400 to-orange-500 flex items-center justify-center text-white font-bold shadow-md text-sm sm:text-base">
                                                <?php echo substr($user['nama'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <p class="font-semibold text-gray-800 text-sm sm:text-base"><?php echo htmlspecialchars($user['nama']); ?></p>
                                                <p class="text-xs text-gray-500">Pengurus</p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <div class="dropdown-header">Santri</div>
                                <?php foreach ($all_users as $user): ?>
                                    <?php if ($user['jenis_user'] === 'santri'): ?>
                                    <div class="user-option" data-user-id="<?php echo $user['id']; ?>" data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
                                        <div class="flex items-center space-x-2 sm:space-x-3">
                                            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center text-white font-bold shadow-md text-sm sm:text-base">
                                                <?php echo substr($user['nama'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <p class="font-semibold text-gray-800 text-sm sm:text-base"><?php echo htmlspecialchars($user['nama']); ?></p>
                                                <p class="text-xs text-gray-500">Santri</p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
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

        <!-- Month Navigation -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-0">
                <a href="?bulan=<?php echo date('Y-m', strtotime($selected_month . ' -1 month')); ?>" class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md font-semibold text-center text-sm sm:text-base">← Bulan Lalu</a>
                <h3 class="text-base sm:text-xl font-bold text-gray-800 text-center">📅 <?php echo date('F Y', strtotime($selected_month)); ?></h3>
                <a href="?bulan=<?php echo date('Y-m', strtotime($selected_month . ' +1 month')); ?>" class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white rounded-xl transition shadow-md font-semibold text-center text-sm sm:text-base">Bulan Depan →</a>
            </div>
        </div>

        <!-- Jadwal Grid -->
        <div class="card-modern overflow-hidden mb-6 sm:mb-8">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="table-header">
                        <tr>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Tanggal</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Hari</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">🌅 Subuh</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">☀️ Dzuhur</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">🌤️ Ashar</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">🌆 Maghrib</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">🌙 Isya</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($jadwal_by_date)): ?>
                        <tr>
                            <td colspan="7" class="px-4 sm:px-6 py-8 sm:py-12 text-center">
                                <div class="text-gray-400 text-4xl sm:text-6xl mb-3 sm:mb-4">📭</div>
                                <p class="text-gray-500 text-base sm:text-lg">Tidak ada jadwal untuk bulan ini.</p>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($jadwal_by_date as $date => $jadwal): ?>
                        <?php $jadwal = $jadwal_by_date[$date] ?? []; $is_today = $date == $today; ?>
                        <tr class="table-row <?php echo $is_today ? 'today-row' : ''; ?>">
                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                <div class="font-semibold text-gray-800 text-xs sm:text-base"><?php echo date('d/m/Y', strtotime($date)); ?></div>
                                <?php if ($is_today): ?>
                                <span class="text-xs bg-green-200 text-green-800 px-2 py-1 rounded-full font-semibold mt-1 inline-block">Hari Ini</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                <?php $day_names = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']; $day_name = $day_names[date('w', strtotime($date))]; ?>
                                <span class="inline-block px-2 sm:px-3 py-1 bg-purple-100 text-purple-700 rounded-lg font-semibold text-xs sm:text-sm"><?php echo $day_name; ?></span>
                            </td>
                            <?php foreach (['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $waktu): ?>
                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-center" data-user-id="<?php echo isset($jadwal[$waktu]) ? $jadwal[$waktu]['user_id'] : ''; ?>">
                                <?php if (isset($jadwal[$waktu])): ?>
                                <div class="inline-flex items-center px-3 sm:px-4 py-2 bg-gradient-to-r from-emerald-50 to-teal-50 rounded-lg border-2 border-emerald-200 relative group">
                                    <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full <?php echo $jadwal[$waktu]['jenis_user'] == 'pengurus' ? 'bg-gradient-to-br from-yellow-400 to-orange-500' : 'bg-gradient-to-br from-amber-400 to-orange-500'; ?> flex items-center justify-center text-white font-bold text-xs shadow mr-2"><?php echo substr($jadwal[$waktu]['nama'], 0, 1); ?></div>
                                    <span class="text-xs sm:text-sm font-semibold"><?php echo $jadwal[$waktu]['nama']; ?></span>
                                    <?php if (isAdmin()): ?>
                                    <?php $day_names = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']; $day_name = $day_names[date('w', strtotime($date))]; ?>
                                    <button onclick="openEditModal(<?php echo $jadwal[$waktu]['id']; ?>, '<?php echo addslashes($jadwal[$waktu]['nama']); ?>', '<?php echo date('d/m/Y', strtotime($date)); ?>', '<?php echo ucfirst($waktu); ?>')" class="ml-2 opacity-0 group-hover:opacity-100 transition-opacity bg-emerald-500 hover:bg-emerald-600 text-white px-2 py-1 rounded text-xs font-bold">✏️</button>
                                    <?php endif; ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400 text-xs sm:text-sm">-</span>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Info Box -->
        <div class="bg-gradient-to-r from-emerald-50 to-teal-50 border-l-4 border-emerald-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
            <h3 class="font-bold text-emerald-800 mb-2 sm:mb-3 flex items-center text-base sm:text-lg">
                <span class="mr-2">📘</span> Panduan Jadwal Adzan
            </h3>
            <div class="text-xs sm:text-sm text-emerald-700">
                <p>• Jadwal adzan diambil dari jadwal imam hari sebelumnya.</p>
                <p>• Contoh: Santri A menjadi Imam Selasa → Santri A menjadi Adzan Senin.</p>
                <?php if (isAdmin()): ?>
                <p class="mt-2">• Klik tombol ✏️ untuk mengedit jadwal secara manual.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="text-center py-4 sm:py-6">
            <p class="text-xs sm:text-sm text-gray-500">© 2025 Jadwal Piket Qodr • Developed by Humam Iskandar</p>
        </div>
    </div>

    <!-- Modal Edit Jadwal -->
    <?php if (isAdmin()): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="w-10 h-10 bg-blue-100 text-blue-600 rounded-xl flex items-center justify-center mr-3 text-xl">✏️</span>
                Edit Jadwal Adzan
            </h3>
            <form method="POST" id="editForm">
                <input type="hidden" name="jadwal_id" id="edit_jadwal_id">
                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Tanggal & Waktu</label>
                    <div class="px-4 py-3 bg-gradient-to-r from-gray-50 to-gray-100 rounded-lg border-2 border-gray-200">
                        <p class="font-semibold text-gray-800 text-sm sm:text-base" id="edit_info"></p>
                    </div>
                </div>
                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Pilih User Baru</label>
                    <select name="user_id" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 transition">
                        <option value="">-- Pilih User --</option>
                        <?php foreach ($all_users as $user): ?>
                        <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['nama']) . ' (' . $user['jenis_user'] . ')'; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex gap-3">
                    <button type="submit" name="edit_jadwal" class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold rounded-xl transition shadow-lg">💾 Simpan</button>
                    <button type="button" onclick="closeEditModal()" class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold rounded-xl transition">✕ Batal</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // Search Users Component - Updated for Sticky Nav Compatibility in Jadwal Adzan
        class SearchUsers {
            constructor(options = {}) {
                this.searchInputId = options.searchInputId || 'searchInput';
                this.dropdownId = options.dropdownId || 'userDropdown';
                this.filterStatusId = options.filterStatusId || 'filter-status';
                this.highlightClass = options.highlightClass || 'highlight-user';
                this.dataAttribute = options.dataAttribute || 'data-user-id';
                this.currentFocus = -1;
                this.dropdown = null; // Store dropdown element reference
                this.searchInput = null; // Store search input element reference
                this.originalParent = null; // Store original parent of dropdown
                this.scrollHandler = this.onScroll.bind(this); // Bind scroll handler
                this.resizeHandler = this.onResize.bind(this); // Bind resize handler
                this.init();
            }

            init() {
                this.searchInput = document.getElementById(this.searchInputId);
                this.dropdown = document.getElementById(this.dropdownId);

                if (!this.searchInput || !this.dropdown) {
                    console.error("Search input or dropdown not found!");
                    return;
                }

                // Store the original parent of the dropdown
                this.originalParent = this.dropdown.parentNode;

                // Input event untuk filter
                this.searchInput.addEventListener('input', (e) => {
                    this.filterUsers(e.target.value);
                    this.currentFocus = -1;
                });

                // Focus event untuk show dropdown
                this.searchInput.addEventListener('focus', () => {
                    if (this.searchInput.value.length > 0) {
                        this.showDropdown();
                    }
                });

                // Blur event (optional, can be used to hide on losing focus)
                this.searchInput.addEventListener('blur', (e) => {
                    // Delay hiding to allow click on dropdown item
                    setTimeout(() => {
                        if (!e.relatedTarget || !e.relatedTarget.closest('#' + this.dropdownId)) {
                            this.hideDropdown();
                        }
                    }, 150);
                });

                // Keyboard navigation
                this.searchInput.addEventListener('keydown', (e) => {
                    const items = this.getVisibleItems();
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        this.currentFocus++;
                        this.setActiveItem(items);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        this.currentFocus--;
                        this.setActiveItem(items);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (this.currentFocus > -1 && items[this.currentFocus]) {
                            items[this.currentFocus].click();
                        } else if (this.currentFocus === -1 && items.length > 0) {
                            // If no item is focused but list is open, focus the first item
                            this.currentFocus = 0;
                            this.setActiveItem(items);
                            items[this.currentFocus].click();
                        }
                    } else if (e.key === 'Escape') {
                        this.hideDropdown();
                        this.currentFocus = -1;
                    }
                });

                // Click outside untuk close dropdown
                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.search-input-wrapper') && !e.target.closest('#' + this.dropdownId)) {
                        this.hideDropdown();
                    }
                });

                // Click pada dropdown item
                this.dropdown.addEventListener('click', (e) => {
                    const option = e.target.closest('.user-option');
                    if (option) {
                        const userId = option.dataset.userId;
                        const userName = option.dataset.userName;
                        this.selectUser(userId, userName);
                    }
                });
            }

            getVisibleItems() {
                if (!this.dropdown) return [];
                return Array.from(this.dropdown.querySelectorAll('.user-option:not(.hidden-item)'));
            }

            setActiveItem(items) {
                this.removeActiveState();
                if (!items.length) return;
                if (this.currentFocus >= items.length) this.currentFocus = 0;
                if (this.currentFocus < 0) this.currentFocus = items.length - 1;
                const activeItem = items[this.currentFocus];
                if (activeItem) {
                    activeItem.classList.add('active');
                    // Scroll item aktif ke dalam tampilan
                    activeItem.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
            }

            removeActiveState() {
                if (this.dropdown) {
                    this.dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('active'));
                }
            }

            showDropdown() {
                if (!this.dropdown || !this.searchInput) return;

                // Calculate position relative to viewport
                const inputRect = this.searchInput.getBoundingClientRect();
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

                // Remove from original parent and append to body for absolute positioning
                if (this.dropdown.parentNode !== document.body) {
                    this.originalParent = this.dropdown.parentNode; // Ensure originalParent is set
                    document.body.appendChild(this.dropdown);
                }

                // Apply absolute positioning
                this.dropdown.style.position = 'absolute';
                this.dropdown.style.top = `${inputRect.bottom + scrollTop}px`; // Position below input
                this.dropdown.style.left = `${inputRect.left + window.pageXOffset}px`; // Align with input's left
                this.dropdown.style.width = `${inputRect.width}px`; // Match input width
                // --- PERUBAHAN: Gunakan z-index rendah untuk tetap di bawah navbar sticky ---
                // Navbar memiliki z-index: 999, sub navbar z-[998], card z-[50].
                // Kita atur z-index dropdown agar tetap berada di bawah navbar sticky.
                this.dropdown.style.zIndex = '45'; // Nilai lebih rendah dari navbar (999)

                this.dropdown.classList.add('show');

                // Add scroll and resize listeners
                window.addEventListener('scroll', this.scrollHandler, true); // Use capture phase
                window.addEventListener('resize', this.resizeHandler);
            }

            hideDropdown() {
                if (!this.dropdown) return;

                this.dropdown.classList.remove('show');
                this.removeActiveState();

                // Remove scroll and resize listeners
                window.removeEventListener('scroll', this.scrollHandler, true);
                window.removeEventListener('resize', this.resizeHandler);

                // Move dropdown back to its original parent if it was moved to body
                if (this.dropdown.parentNode === document.body && this.originalParent) {
                    this.originalParent.appendChild(this.dropdown);
                }

                // Reset positioning styles
                this.dropdown.style.position = '';
                this.dropdown.style.top = '';
                this.dropdown.style.left = '';
                this.dropdown.style.width = '';
                this.dropdown.style.zIndex = '';
            }

            // Scroll handler to hide dropdown if scrolling outside
            onScroll(e) {
                if (!e.target.closest('.search-input-wrapper') && !e.target.closest('#' + this.dropdownId)) {
                    this.hideDropdown();
                }
            }

            // Resize handler to hide dropdown on window resize
            onResize() {
                this.hideDropdown();
            }

            filterUsers(query) {
                if (!this.dropdown) return;

                const items = this.dropdown.querySelectorAll('.user-option');
                const headers = this.dropdown.querySelectorAll('.dropdown-header'); // Jika ada header
                const lowerQuery = query.toLowerCase().trim();

                if (lowerQuery.length === 0) {
                    this.hideDropdown();
                    return;
                }

                let pengurusVisible = false; // Jika ada filter kategori
                let santriVisible = false;   // Jika ada filter kategori

                items.forEach(item => {
                    const name = item.dataset.userName.toLowerCase();

                    if (name.includes(lowerQuery)) {
                        item.classList.remove('hidden-item');

                        // Jika ada header kategori, perbarui visibilitas
                        let currentElement = item.previousElementSibling;
                        while (currentElement) {
                            if (currentElement.classList.contains('dropdown-header')) {
                                if (currentElement.textContent.includes('Pengurus')) {
                                    pengurusVisible = true;
                                } else if (currentElement.textContent.includes('Santri')) {
                                    santriVisible = true;
                                }
                                break;
                            }
                            currentElement = currentElement.previousElementSibling;
                        }
                    } else {
                        item.classList.add('hidden-item');
                    }
                });

                // Show/hide headers based on visibility (jika ada filter kategori)
                if (headers) {
                    headers.forEach(header => {
                        if (header.textContent.includes('Pengurus')) {
                            header.style.display = pengurusVisible ? 'block' : 'none';
                        } else if (header.textContent.includes('Santri')) {
                            header.style.display = santriVisible ? 'block' : 'none';
                        }
                    });
                }

                this.showDropdown(); // Re-position after filtering
            }

            selectUser(userId, userName) {
                if (!this.searchInput) return;
                // Set input value
                this.searchInput.value = userName;
                this.hideDropdown(); // Hide dropdown after selection

                // Highlight user
                this.highlightUser(userId, userName);
            }

            highlightUser(userId, userName) {
                if (!this.dataAttribute) return;

                // Remove previous highlights
                document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
                    el.classList.remove(this.highlightClass);
                });

                // Add highlights to matching user
                document.querySelectorAll(`[${this.dataAttribute}="${userId}"]`).forEach(el => {
                    // Jangan highlight dropdown items atau headers
                    if (!el.classList.contains('user-option') && !el.classList.contains('dropdown-header')) {
                        el.classList.add(this.highlightClass);
                    }
                });

                // Update status
                const statusEl = document.getElementById(this.filterStatusId);
                if (statusEl) {
                    statusEl.textContent = `✓ Menampilkan jadwal untuk: ${userName}`;
                }

                // Scroll to first highlight
                const firstHighlight = document.querySelector(`.${this.highlightClass}`);
                if (firstHighlight) {
                    setTimeout(() => {
                        firstHighlight.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }, 100);
                }
            }

            clearHighlight() {
                if (!this.searchInput || !this.dropdown) return;

                this.searchInput.value = '';

                // Remove highlights
                document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
                    el.classList.remove(this.highlightClass);
                });

                // Reset dropdown
                this.dropdown.querySelectorAll('.user-option').forEach(item => {
                    item.classList.remove('hidden-item');
                });
                this.dropdown.querySelectorAll('.dropdown-header').forEach(header => {
                    header.style.display = 'block';
                });

                // Clear status
                const statusEl = document.getElementById(this.filterStatusId);
                if (statusEl) {
                    statusEl.textContent = '';
                }

                this.hideDropdown();
                this.currentFocus = -1;
            }
        }

        // Initialize dengan opsi default
        document.addEventListener('DOMContentLoaded', () => {
            const searchUsers = new SearchUsers({
                searchInputId: 'searchInput',
                dropdownId: 'userDropdown',
                filterStatusId: 'filter-status',
                highlightClass: 'highlight-user',
                dataAttribute: 'data-user-id'
            });

            // Fungsi global untuk clear (jika diperlukan)
            window.clearSearchAndHighlight = function() {
                searchUsers.clearHighlight();
            };
        });

        <?php if (isAdmin()): ?>
        function openEditModal(jadwalId, currentUser, tanggal, waktu) {
            document.getElementById('edit_jadwal_id').value = jadwalId;
            document.getElementById('edit_info').textContent = tanggal + ' - ' + waktu + ' (Saat ini: ' + currentUser + ')';
            document.getElementById('editModal').classList.add('show');
        }

        function closeEditModal() {
            document.getElementById('editModal').classList.remove('show');
        }

        document.getElementById('editModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditModal();
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>