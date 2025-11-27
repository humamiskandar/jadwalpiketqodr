<?php
require_once 'config.php';
if (!isLoggedIn()) {
    redirect('login.php');
}
$success = '';
$error = '';
// Handle hapus anggota dari kelompok (admin only)
if (isset($_POST['hapus_anggota']) && isAdmin()) {
    $kelompok_id = $_POST['kelompok_id'];
    $user_id = $_POST['user_id'];
    $query = "SELECT anggota FROM kelompok_laundry WHERE id = $kelompok_id";
    $result = mysqli_query($conn, $query);
    $row = mysqli_fetch_assoc($result);
    $anggota = json_decode($row['anggota'], true);
    $anggota = array_values(array_filter($anggota, function($id) use ($user_id) {
        return $id != $user_id;
    }));
    $anggota_json = json_encode($anggota);
    $query_update = "UPDATE kelompok_laundry SET anggota = '$anggota_json' WHERE id = $kelompok_id";
    if (mysqli_query($conn, $query_update)) {
        $success = "Anggota berhasil dihapus dari kelompok!";
    } else {
        $error = "Gagal menghapus anggota!";
    }
}
// Handle tambah anggota ke kelompok (admin only)
if (isset($_POST['tambah_anggota']) && isAdmin()) {
    $kelompok_id = $_POST['kelompok_id'];
    $user_id = $_POST['user_id'];
    $query = "SELECT anggota FROM kelompok_laundry WHERE id = $kelompok_id";
    $result = mysqli_query($conn, $query);
    $row = mysqli_fetch_assoc($result);
    $anggota = json_decode($row['anggota'], true);
    if (!in_array($user_id, $anggota)) {
        $anggota[] = $user_id;
        $anggota_json = json_encode($anggota);
        $query_update = "UPDATE kelompok_laundry SET anggota = '$anggota_json' WHERE id = $kelompok_id";
        if (mysqli_query($conn, $query_update)) {
            $success = "Anggota berhasil ditambahkan ke kelompok!";
        } else {
            $error = "Gagal menambahkan anggota!";
        }
    } else {
        $error = "Anggota sudah ada di kelompok ini!";
    }
}
// Handle generate kelompok (admin only)
if (isset($_POST['generate_kelompok']) && isAdmin()) {
    // Get all santri AND pengurus (only users with role 'publik')
    $query_users = "SELECT id, nama, jenis_user FROM users WHERE role = 'publik' AND jenis_user IN ('santri', 'pengurus') ORDER BY nama";
    $result_users = mysqli_query($conn, $query_users);
    $all_members = mysqli_fetch_all($result_users, MYSQLI_ASSOC);
    $total_members = count($all_members);
    if ($total_members >= 7) {
        // Delete existing groups
        $query_delete = "DELETE FROM kelompok_laundry";
        mysqli_query($conn, $query_delete);
        // Hari dalam seminggu (SEMUA HARI termasuk Jumat dan Minggu)
        $hari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $jumlah_hari = count($hari);
        // Hitung anggota per kelompok
        $anggota_per_kelompok = ceil($total_members / $jumlah_hari);
        // Shuffle untuk distribusi acak
        shuffle($all_members);
        // Bagi ke dalam kelompok per hari
        $index = 0;
        foreach ($hari as $nama_hari) {
            $anggota = [];
            for ($i = 0; $i < $anggota_per_kelompok && $index < $total_members; $i++, $index++) {
                $anggota[] = $all_members[$index]['id'];
            }
            if (!empty($anggota)) {
                $anggota_json = json_encode($anggota);
                $query_insert = "INSERT INTO kelompok_laundry (nama_hari, anggota) 
                                VALUES ('$nama_hari', '$anggota_json')";
                mysqli_query($conn, $query_insert);
            }
        }
        $success = "Kelompok laundry berhasil di-generate! Setiap kelompok maksimal $anggota_per_kelompok orang (termasuk santri dan pengurus).";
    } else {
        $error = "Jumlah anggota tidak mencukupi! Minimal 7 orang (santri + pengurus) diperlukan.";
    }
}
// Get kelompok laundry dengan detail anggota
$query_kelompok = "SELECT * FROM kelompok_laundry ORDER BY FIELD(nama_hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu')";
$result_kelompok = mysqli_query($conn, $query_kelompok);
$kelompok_list = [];
while ($row = mysqli_fetch_assoc($result_kelompok)) {
    $anggota_ids = json_decode($row['anggota'], true);
    $anggota_names = [];
    if (!empty($anggota_ids)) {
        $ids = implode(',', $anggota_ids);
        // Ensure only publik users are fetched for display
        $query_names = "SELECT id, nama, jenis_user FROM users WHERE role = 'publik' AND id IN ($ids) ORDER BY nama";
        $result_names = mysqli_query($conn, $query_names);
        while ($name_row = mysqli_fetch_assoc($result_names)) {
            $anggota_names[] = $name_row;
        }
    }
    $row['anggota_detail'] = $anggota_names;
    $kelompok_list[] = $row;
}
// Get current month
$selected_month = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$start_of_month = $selected_month . '-01';
$end_of_month = date('Y-m-t', strtotime($start_of_month));
// Get jadwal for the month berdasarkan kelompok (SEMUA HARI)
$jadwal_list = [];
$current_date = strtotime($start_of_month);
$end_timestamp = strtotime($end_of_month);
while ($current_date <= $end_timestamp) {
    $tanggal = date('Y-m-d', $current_date);
    $day_of_week = date('w', $current_date);
    $hari_map = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu'
    ];
    $nama_hari = $hari_map[$day_of_week];
    // TIDAK ADA PENGECUALIAN HARI - Semua hari ada jadwal
    foreach ($kelompok_list as $kelompok) {
        if ($kelompok['nama_hari'] == $nama_hari) {
            $jadwal_list[] = [
                'tanggal' => $tanggal,
                'hari' => $nama_hari,
                'kelompok' => $kelompok
            ];
            break;
        }
    }
    $current_date = strtotime('+1 day', $current_date);
}
// Get all users for filter and add to kelompok (SANTRI DAN PENGURUS ONLY)
$query_all_users = "SELECT * FROM users WHERE role = 'publik' AND jenis_user IN ('santri', 'pengurus') ORDER BY jenis_user, nama";
$result_all_users = mysqli_query($conn, $query_all_users);
$all_users = mysqli_fetch_all($result_all_users, MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Laundry - Jadwal Piket</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap');
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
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
            overflow: hidden;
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
        .icon-float {
            animation: float 3s ease-in-out infinite;
        }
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
        /* DROPDOWN SEARCH - FIXED VERSION */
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
        .dropdown-modern::-webkit-scrollbar {
            width: 6px;
        }
        .dropdown-modern::-webkit-scrollbar-track {
            background: #f7fafc;
            border-radius: 10px;
        }
        .dropdown-modern::-webkit-scrollbar-thumb {
            background: #cbd5e0;
            border-radius: 10px;
        }
        .dropdown-modern::-webkit-scrollbar-thumb:hover {
            background: #a0aec0;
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
        .user-option:last-child {
            border-bottom: none;
        }
        .user-option.hidden-item {
            display: none;
        }
        .dropdown-header {
            padding: 12px 16px;
            background: linear-gradient(135deg, #f5f3ff 0%, #fce7f3 100%);
            font-size: 0.75rem;
            font-weight: 700;
            color: #7c3aed;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            position: sticky;
            top: 0;
            z-index: 10;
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
        .today-row {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            border-left: 4px solid #22c55e;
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
        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background: white;
            border-radius: 1.5rem;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        .badge-pengurus {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
            font-size: 0.65rem;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            margin-left: 4px;
        }
        .badge-santri {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
            font-size: 0.65rem;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            margin-left: 4px;
        }
        @media (max-width: 768px) {
            .nav-scroll {
                scrollbar-width: none;
                -ms-overflow-style: none;
            }
            .nav-scroll::-webkit-scrollbar {
                display: none;
            }
        }
        .glow-effect {
            box-shadow: 0 0 30px rgba(102, 126, 234, 0.4);
        }
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .fade-in {
            animation: fadeIn 0.5s ease-out forwards;
        }
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Navigation - Fixed & Glass Effect -->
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
                        <span class="badge-modern bg-gradient-to-r from-green-500 to-emerald-500 text-white">
                            👑 Admin
                        </span>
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
    <!-- Sub Navigation - Horizontal Scroll on Mobile -->
    <div class="bg-white border-b sticky top-[60px] sm:top-[76px] z-[998] shadow-sm">
        <div class="container mx-auto px-4 sm:px-6">
            <div class="flex space-x-1 overflow-x-auto nav-scroll">
                <a href="index.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    🏠 <span class="hidden sm:inline">Dashboard</span>
                </a>
                <a href="jadwal_kebersihan.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    🧹 <span class="hidden sm:inline">Kebersihan</span>
                </a>
                <a href="jadwal_laundry.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">
                    👕 <span class="hidden sm:inline">Laundry</span>
                </a>
                <a href="jadwal_masak.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    🍳 <span class="hidden sm:inline">Masak</span>
                </a>
                <a href="jadwal_adzan.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    🕌 <span class="hidden sm:inline">Adzan</span>
                </a>
                <a href="jadwal_imam.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    🤲 <span class="hidden sm:inline">Imam</span>
                </a>
                <a href="jadwal_khutbah.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    📖 <span class="hidden sm:inline">Khutbah</span>
                </a>
                <?php if (isAdmin()): ?>
                <a href="admin_kelola.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
                    ⚙️ <span class="hidden sm:inline">Kelola</span>
                </a>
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
                    <span class="text-4xl sm:text-5xl mr-3 sm:mr-4">👕</span>
                    <span class="text-2xl sm:text-4xl">Jadwal Laundry</span>
                </h2>
                <p class="text-base sm:text-xl opacity-90">Sistem Kelompok Mingguan - Senin s/d Minggu</p>
            </div>
        </div>
        <!-- Search Section - FIXED -->
        <div class="card-modern search-card p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="w-8 h-8 bg-purple-100 text-purple-600 rounded-xl flex items-center justify-center mr-3 text-xl">
                    🔍
                </span>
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
                                <?php 
                                $current_type = '';
                                foreach ($all_users as $user): 
                                    if ($current_type != $user['jenis_user']) {
                                        $current_type = $user['jenis_user'];
                                        echo '<div class="dropdown-header">
                                                ' . ($current_type == 'pengurus' ? '👑 Pengurus' : '👤 Santri') . '
                                              </div>';
                                    }
                                ?>
                                <div class="user-option" data-user-id="<?php echo $user['id']; ?>" data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
                                    <div class="flex items-center space-x-2 sm:space-x-3">
                                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full <?php echo $user['jenis_user'] == 'pengurus' ? 'bg-gradient-to-br from-yellow-400 to-orange-500' : 'bg-gradient-to-br from-purple-400 to-pink-500'; ?> flex items-center justify-center text-white font-bold shadow-md text-sm sm:text-base">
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
                        <button onclick="clearSearchAndHighlight()" 
                                class="px-4 sm:px-8 py-3 sm:py-4 bg-gradient-to-r from-gray-600 to-gray-700 hover:from-gray-700 hover:to-gray-800 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lgwhitespace-nowrap">
                            Reset
                        </button>
                    </div>
                </div>
            </div>
            <p id="filter-status" class="text-xs sm:text-sm text-purple-600 mt-3 sm:mt-4 font-semibold"></p>
        </div>
        <?php if (isAdmin()): ?>
        <!-- Form Generate Kelompok -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-green-400 to-emerald-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl">
                    ⚡
                </span>
                <span class="text-sm sm:text-xl">Generate Kelompok Baru</span>
            </h3>
            <form method="POST" class="space-y-4">
                <div class="bg-gradient-to-r from-purple-50 to-pink-50 border-2 border-purple-200 rounded-xl p-3 sm:p-4">
                    <p class="text-sm text-gray-700 mb-2 font-semibold">
                        💡 Sistem Kelompok Mingguan:
                    </p>
                    <ul class="list-disc list-inside text-xs sm:text-sm text-gray-600 space-y-1">
                        <li>Santri dan Pengurus dibagi ke dalam 7 kelompok (Senin - Minggu)</li>
                        <li>Setiap kelompok berisi 2-3 orang tergantung jumlah total anggota</li>
                        <li>Kelompok tetap sama setiap minggu</li>
                        <li>Setiap anggota mendapat giliran 1x dalam seminggu</li>
                        <li><span class="font-semibold text-purple-700">SEMUA HARI ada jadwal termasuk Jumat dan Minggu</span></li>
                    </ul>
                </div>
                <button 
                    type="submit" 
                    name="generate_kelompok"
                    onclick="return confirm('Generate ulang kelompok? Kelompok lama akan dihapus!')"
                    class="w-full px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white font-bold rounded-xl transition shadow-lg transform hover:scale-105">
                    🔄 Generate Kelompok Baru
                </button>
            </form>
        </div>
        <?php endif; ?>
        <!-- Kelompok Tetap -->
        <?php if (!empty($kelompok_list)): ?>
        <div class="mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between mb-4 sm:mb-6 gap-3">
                <h2 class="text-xl sm:text-2xl font-bold text-gray-800 flex items-center">
                    <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 icon-float text-lg sm:text-2xl">
                        👥
                    </span>
                    <span class="text-lg sm:text-2xl">Kelompok Tetap Per Hari</span>
                </h2>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 sm:gap-6">
                <?php 
                $colors = [
                    'Senin' => ['bg' => 'from-blue-500 to-blue-600', 'light' => 'bg-blue-50', 'border' => 'border-blue-500'],
                    'Selasa' => ['bg' => 'from-green-500 to-green-600', 'light' => 'bg-green-50', 'border' => 'border-green-500'],
                    'Rabu' => ['bg' => 'from-yellow-500 to-yellow-600', 'light' => 'bg-yellow-50', 'border' => 'border-yellow-500'],
                    'Kamis' => ['bg' => 'from-purple-500 to-purple-600', 'light' => 'bg-purple-50', 'border' => 'border-purple-500'],
                    'Jumat' => ['bg' => 'from-indigo-500 to-indigo-600', 'light' => 'bg-indigo-50', 'border' => 'border-indigo-500'],
                    'Sabtu' => ['bg' => 'from-pink-500 to-pink-600', 'light' => 'bg-pink-50', 'border' => 'border-pink-500'],
                    'Minggu' => ['bg' => 'from-red-500 to-red-600', 'light' => 'bg-red-50', 'border' => 'border-red-500'],
                ];
                foreach ($kelompok_list as $kelompok): 
                    $color = $colors[$kelompok['nama_hari']];
                ?>
                <div class="bg-white rounded-xl sm:rounded-2xl shadow-lg overflow-hidden card-modern border-t-4 <?php echo $color['border']; ?>">
                    <div class="bg-gradient-to-r <?php echo $color['bg']; ?> p-3 sm:p-4 text-white">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-lg sm:text-xl font-bold"><?php echo $kelompok['nama_hari']; ?></h3>
                                <p class="text-xs sm:text-sm opacity-90"><?php echo count($kelompok['anggota_detail']); ?> Anggota</p>
                            </div>
                            <?php if (isAdmin()): ?>
                            <button onclick="openAddModal(<?php echo $kelompok['id']; ?>, '<?php echo $kelompok['nama_hari']; ?>')" 
                                    class="bg-white text-gray-700 px-2 sm:px-3 py-1 sm:py-2 rounded-lg hover:bg-gray-100 transition font-semibold text-xs sm:text-sm">
                                + Tambah
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="p-3 sm:p-4 space-y-2">
                        <?php if (empty($kelompok['anggota_detail'])): ?>
                        <p class="text-center text-gray-400 py-4 text-xs sm:text-sm">Belum ada anggota</p>
                        <?php else: ?>
                            <?php foreach ($kelompok['anggota_detail'] as $anggota): ?>
                            <div class="flex items-center justify-between p-2 sm:p-3 <?php echo $color['light']; ?> rounded-lg group" data-user-id="<?php echo $anggota['id']; ?>">
                                <div class="flex items-center space-x-2">
                                    <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br <?php echo $color['bg']; ?> flex items-center justify-center text-white font-bold text-xs sm:text-sm shadow">
                                        <?php echo substr($anggota['nama'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <p class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo $anggota['nama']; ?></p>
                                        <span class="<?php echo $anggota['jenis_user'] == 'pengurus' ? 'badge-pengurus' : 'badge-santri'; ?>">
                                            <?php echo $anggota['jenis_user'] == 'pengurus' ? '👔 Pengurus' : '🎓 Santri'; ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if (isAdmin()): ?>
                                <form method="POST" class="opacity-0 group-hover:opacity-100 transition">
                                    <input type="hidden" name="kelompok_id" value="<?php echo $kelompok['id']; ?>">
                                    <input type="hidden" name="user_id" value="<?php echo $anggota['id']; ?>">
                                    <button type="submit" name="hapus_anggota" 
                                            onclick="return confirm('Hapus <?php echo $anggota['nama']; ?> dari kelompok?')"
                                            class="bg-red-500 hover:bg-red-600 text-white px-2 sm:px-3 py-1 rounded-lg text-xs font-semibold transition">
                                        Hapus
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <!-- Month Navigation -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-0">
                <?php
                $prev_month = date('Y-m', strtotime($selected_month . '-01 -1 month'));
                $next_month = date('Y-m', strtotime($selected_month . '-01 +1 month'));
                $month_name = [
                    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
                    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
                    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
                ];
                $current_month_name = $month_name[date('m', strtotime($start_of_month))];
                $current_year = date('Y', strtotime($start_of_month));
                ?>
                <a href="?bulan=<?php echo $prev_month; ?>" 
                   class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                    ← Bulan Lalu
                </a>
                <h3 class="text-lg sm:text-2xl font-bold text-gray-800 text-center">
                    📅 <?php echo $current_month_name . ' ' . $current_year; ?>
                </h3>
                <a href="?bulan=<?php echo $next_month; ?>" 
                   class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                    Bulan Depan →
                </a>
            </div>
        </div>
        <!-- Jadwal List -->
        <div class="card-modern overflow-hidden mb-6 sm:mb-8">
            <div class="bg-gradient-to-r from-purple-500 to-pink-500 p-4 sm:p-6 text-white">
                <h2 class="text-xl sm:text-2xl font-bold flex items-center">
                    <span class="mr-2 sm:mr-3 text-2xl">📅</span>
                    <span class="text-lg sm:text-2xl">Jadwal Laundry Bulan Ini (Senin - Minggu)</span>
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="table-header">
                        <tr>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Tanggal</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Hari</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Petugas Laundry</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($jadwal_list)): ?>
                        <tr>
                            <td colspan="3" class="px-4 sm:px-6 py-8 sm:py-12 text-center">
                                <div class="text-gray-400 text-4xl sm:text-6xl mb-3 sm:mb-4">📭</div>
                                <p class="text-gray-500 font-semibold text-sm sm:text-base">Belum ada jadwal untuk bulan ini</p>
                                <?php if (isAdmin()): ?>
                                <p class="text-xs sm:text-sm text-gray-400 mt-2">Silakan generate kelompok terlebih dahulu</p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php 
                            $today = date('Y-m-d');
                            foreach ($jadwal_list as $jadwal): 
                                $is_today = $jadwal['tanggal'] == $today;
                            ?>
                            <tr class="table-row <?php echo $is_today ? 'today-row' : ''; ?>">
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <div class="font-semibold text-gray-800 text-xs sm:text-base">
                                        <?php echo date('d/m/Y', strtotime($jadwal['tanggal'])); ?>
                                    </div>
                                    <?php if ($is_today): ?>
                                    <span class="text-xs bg-green-200 text-green-800 px-2 py-1 rounded-full font-semibold">Hari Ini</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <span class="inline-block px-2 sm:px-3 py-1 bg-purple-100 text-purple-700 rounded-lg font-semibold text-xs sm:text-sm">
                                        <?php echo $jadwal['hari']; ?>
                                    </span>
                                </td>
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($jadwal['kelompok']['anggota_detail'] as $anggota): ?>
                                        <div class="flex items-center space-x-2 bg-gradient-to-r from-purple-50 to-pink-50 px-3 sm:px-4 py-2 rounded-lg border border-purple-200" data-user-id="<?php echo $anggota['id']; ?>">
                                            <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center text-white font-bold text-xs shadow">
                                                <?php echo substr($anggota['nama'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <span class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo $anggota['nama']; ?></span>
                                                <span class="<?php echo $anggota['jenis_user'] == 'pengurus' ? 'badge-pengurus' : 'badge-santri'; ?>">
                                                    <?php echo $anggota['jenis_user'] == 'pengurus' ? '👔' : '🎓'; ?>
                                                </span>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <!-- Legend -->
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border-l-4 border-blue-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
            <h3 class="font-bold text-blue-800 mb-2 sm:mb-3 text-base sm:text-lg flex items-center">
                <span class="mr-2">📘</span> Informasi Sistem Jadwal
            </h3>
            <ul class="list-disc list-inside text-xs sm:text-sm text-blue-700 space-y-2">
                <li><strong>Kelompok Tetap:</strong> Setiap hari memiliki kelompok tetap yang tidak berubah setiap minggu</li>
                <li><strong>Anggota Kelompok:</strong> Setiap kelompok berisi 2-3 orang (santri dan pengurus)</li>
                <li><strong>Jadwal Lengkap:</strong> Jadwal laundry berjalan SETIAP HARI dari Senin sampai Minggu (7 hari)</li>
                <li><strong>Pengurus Ikut:</strong> Pengurus juga mendapat jadwal laundry seperti santri</li>
                <li><strong>Badge:</strong> 👔 = Pengurus, 🎓 = Santri</li>
                <li><strong>Highlight:</strong> Gunakan fitur pencarian untuk melihat jadwal seseorang dengan highlight kuning</li>
                <?php if (isAdmin()): ?>
                <li><strong>Edit Manual:</strong> Admin dapat menambah/menghapus anggota kelompok secara manual</li>
                <?php endif; ?>
            </ul>
        </div>
        <!-- Footer -->
        <div class="text-center py-4 sm:py-6">
            <p class="text-xs sm:text-sm text-gray-500">
                © 2025 Jadwal Piket Qodr • Developed by Humam Iskandar
            </p>
        </div>
    </div>
    <!-- Modal Tambah Anggota -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="bg-gradient-to-r from-purple-600 to-pink-600 p-4 sm:p-6 text-white rounded-t-xl">
                <h3 class="text-xl sm:text-2xl font-bold">Tambah Anggota Kelompok</h3>
                <p id="modalHari" class="text-xs sm:text-sm opacity-90 mt-1"></p>
            </div>
            <form method="POST" class="p-4 sm:p-6">
                <input type="hidden" name="kelompok_id" id="modalKelompokId">
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Pilih Anggota:</label>
                    <select name="user_id" required class="w-full px-3 sm:px-4 py-2 sm:py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                        <option value="">-- Pilih Anggota --</option>
                        <optgroup label="👔 Pengurus">
                            <?php foreach ($all_users as $user): ?>
                                <?php if ($user['jenis_user'] == 'pengurus'): ?>
                                <option value="<?php echo $user['id']; ?>"><?php echo $user['nama']; ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="🎓 Santri">
                            <?php foreach ($all_users as $user): ?>
                                <?php if ($user['jenis_user'] == 'santri'): ?>
                                <option value="<?php echo $user['id']; ?>"><?php echo $user['nama']; ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>
                <div class="flex gap-2 sm:gap-3">
                    <button type="submit" name="tambah_anggota" 
                            class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 text-white font-semibold rounded-xl transition shadow-lg">
                        Tambah Anggota
                    </button>
                    <button type="button" onclick="closeAddModal()" 
                            class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold rounded-xl transition">
                        Batal
                    </button>
                </div>
            </form>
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
                    if (this.searchInput.value.length > 0) this.showDropdown();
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
                        if (currentFocus > -1 && items[currentFocus]) items[currentFocus].click();
                    } else if (e.key === 'Escape') {
                        this.hideDropdown();
                        currentFocus = -1;
                    }
                });
                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.search-input-wrapper')) this.hideDropdown();
                });
                this.dropdown.addEventListener('click', (e) => {
                    const option = e.target.closest('.user-option');
                    if (option) this.selectUser(option.dataset.userId, option.dataset.userName);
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
            showDropdown() { this.dropdown.classList.add('show'); }
            hideDropdown() { this.dropdown.classList.remove('show'); this.removeActiveState(); }
            filterUsers(query) {
                const items = this.dropdown.querySelectorAll('.user-option');
                const headers = this.dropdown.querySelectorAll('.dropdown-header');
                const lowerQuery = query.toLowerCase().trim();
                if (lowerQuery.length === 0) {
                    this.hideDropdown();
                    return;
                }
                let pengurusVisible = false;
                let santriVisible = false;
                items.forEach(item => {
                    const name = item.dataset.userName.toLowerCase();
                    const parentHeader = item.previousElementSibling;
                    if (name.includes(lowerQuery)) {
                        item.classList.remove('hidden-item');
                        // Check which section this belongs to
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
                // Show/hide headers based on visibility
                headers.forEach(header => {
                    if (header.textContent.includes('Pengurus')) {
                        header.style.display = pengurusVisible ? 'block' : 'none';
                    } else if (header.textContent.includes('Santri')) {
                        header.style.display = santriVisible ? 'block' : 'none';
                    }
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
                    if (!el.classList.contains('user-option') && !el.classList.contains('dropdown-header')) {
                        el.classList.add('highlight-user');
                    }
                });
                this.filterStatus.textContent = `✓ Menampilkan jadwal untuk: ${userName}`;
                const firstHighlight = document.querySelector('.highlight-user');
                if (firstHighlight) setTimeout(() => firstHighlight.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
            }
            clearSearch() {
                this.searchInput.value = '';
                this.filterStatus.textContent = '';
                this.hideDropdown();
                currentFocus = -1;
                selectedUserId = null;
                document.querySelectorAll('.highlight-user').forEach(el => el.classList.remove('highlight-user'));
                this.dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('hidden-item'));
                this.dropdown.querySelectorAll('.dropdown-header').forEach(header => header.style.display = 'block');
            }
        }
        const searchUsers = new SearchUsers();
        function clearSearchAndHighlight() {
            searchUsers.clearSearch();
        }
        function openAddModal(kelompokId, hari) {
            document.getElementById('modalKelompokId').value = kelompokId;
            document.getElementById('modalHari').textContent = 'Kelompok ' + hari;
            document.getElementById('addModal').classList.add('active');
        }
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
        }
        // Close modal when clicking outside
        document.getElementById('addModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddModal();
            }
        });
        // Close dropdown on scroll
        window.addEventListener('scroll', () => {
            searchUsers.hideDropdown();
            const nav = document.querySelector('nav');
            if (window.scrollY > 100) nav?.classList.add('shadow-2xl');
            else nav?.classList.remove('shadow-2xl');
        });
        // Lazy loading optimization
        const observerOptions = {
            root: null,
            rootMargin: '50px',
            threshold: 0.01
        };
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('fade-in');
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);
        document.querySelectorAll('.card-modern').forEach(card => {
            observer.observe(card);
        });
        // Mobile menu optimization
        if (window.innerWidth < 768) {
            const navScroll = document.querySelector('.nav-scroll');
            if (navScroll) {
                const activeLink = navScroll.querySelector('.active');
                if (activeLink) {
                    setTimeout(() => {
                        activeLink.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
                    }, 100);}
            }
        }
        // Touch-friendly interactions for mobile
        if ('ontouchstart' in window) {
            document.querySelectorAll('.card-modern').forEach(card => {
                card.addEventListener('touchstart', function() {
                    this.style.transform = 'scale(0.98)';
                });
                card.addEventListener('touchend', function() {
                    this.style.transform = '';
                });
            });
        }
        // Add visual feedback for button clicks
        document.querySelectorAll('button, a.px-4, a.px-6, a.px-8').forEach(button => {
            button.addEventListener('click', function(e) {
                const ripple = document.createElement('span');
                ripple.className = 'ripple';
                this.appendChild(ripple);
                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = x + 'px';
                ripple.style.top = y + 'px';
                setTimeout(() => ripple.remove(), 600);
            });
        });
        // Add ripple effect styles
        const rippleStyle = document.createElement('style');
        rippleStyle.textContent = `
            button, a.px-4, a.px-6, a.px-8 {
                position: relative;
                overflow: hidden;
            }
            .ripple {
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.6);
                transform: scale(0);
                animation: ripple-animation 0.6s ease-out;
                pointer-events: none;
            }
            @keyframes ripple-animation {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(rippleStyle);
        console.log('✅ Jadwal Laundry Modern loaded successfully!');
    </script>
</body>
</html>