<?php
require_once 'config.php';
if (!isLoggedIn()) {
    redirect('login.php');
}
if (isset($_POST['generate_jadwal']) && isAdmin()) {
    $tahun = clean_input($_POST['tahun_generate']); // Pastikan nama input sesuai
    // Ambil semua user pondok (santri + pengurus)
    $query_users = "SELECT id FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
    $result_users = mysqli_query($conn, $query_users);
    $users = mysqli_fetch_all($result_users, MYSQLI_ASSOC);
    $total_users = count($users);
    if ($total_users >= 1) {
        // Hapus semua jadwal tahun ini
        $query_delete = "DELETE FROM jadwal_khutbah WHERE YEAR(tanggal) = '$tahun'";
        mysqli_query($conn, $query_delete);
        // Hitung semua tanggal Jumat dalam setahun
        $fridays = [];
        $start_date = "$tahun-01-01";
        $end_date = "$tahun-12-31";
        $current = strtotime($start_date);
        $end = strtotime($end_date);
        while ($current <= $end) {
            if (date('N', $current) == 5) { // 5 = Friday
                $fridays[] = date('Y-m-d', $current);
            }
            $current = strtotime('+1 day', $current);
        }
        $user_index = 0;
        foreach ($fridays as $index => $friday) {
            $week_in_rotation = $index % 4; // 0,1,2,3 kemudian ulang
            if ($week_in_rotation == 0 || $week_in_rotation == 3) {
                // Jumat ke-1 dan ke-4: PONDOK
                $user_id = $users[$user_index % $total_users]['id'];
                $sumber = 'pondok';
                $user_index++; // rotasi user pondok
            } else {
                // Jumat ke-2 dan ke-3: WARGA (statis, tidak bisa diedit)
                $user_id = NULL;
                $sumber = 'warga';
            }
            $query_insert = "INSERT INTO jadwal_khutbah (tanggal, user_id, sumber, nama_warga)
                            VALUES ('$friday', " . ($user_id ? "'$user_id'" : "NULL") . ", '$sumber', NULL)";
            mysqli_query($conn, $query_insert);
        }
        $success = "Jadwal khutbah untuk tahun $tahun berhasil di-generate! Total " . count($fridays) . " Jumat (Rotasi: Pondok-Warga-Warga-Pondok).";
    } else {
        $error = "Tidak ada user pondok untuk dijadwalkan!";
    }
}
if (isset($_POST['edit_jadwal']) && isAdmin()) {
    $id = clean_input($_POST['id']);
    $user_id = isset($_POST['user_id']) ? clean_input($_POST['user_id']) : '';
    if (!empty($user_id)) {
        $query_check = "SELECT sumber FROM jadwal_khutbah WHERE id = '$id'";
        $result_check = mysqli_query($conn, $query_check);
        $jadwal_data = mysqli_fetch_assoc($result_check);
        if ($jadwal_data['sumber'] == 'pondok') {
            $query = "UPDATE jadwal_khutbah SET user_id = '$user_id' WHERE id = '$id'";
            if (mysqli_query($conn, $query)) {
                $success = "Jadwal berhasil diperbarui!";
                $selected_year = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
                header("Location: jadwal_khutbah.php?tahun=$selected_year");
                exit();
            } else {
                $error = "Gagal memperbarui jadwal: " . mysqli_error($conn);
            }
        } else {
            $error = "Jadwal warga tidak dapat diedit!";
        }
    } else {
        $error = "Pilih khatib dari pondok!";
    }
}
if (isset($_GET['hapus_jadwal']) && isAdmin()) {
    $id = clean_input($_GET['hapus_jadwal']);
    $query_check = "SELECT sumber FROM jadwal_khutbah WHERE id = '$id'";
    $result_check = mysqli_query($conn, $query_check);
    $jadwal_data = mysqli_fetch_assoc($result_check);
    if ($jadwal_data['sumber'] == 'pondok') {
        $query = "DELETE FROM jadwal_khutbah WHERE id = '$id'";
        if (mysqli_query($conn, $query)) {
            $success = "Jadwal berhasil dihapus!";
        } else {
            $error = "Gagal menghapus jadwal!";
        }
    } else {
        $error = "Jadwal warga tidak dapat dihapus!";
    }
}
if (isset($_POST['tambah_jadwal']) && isAdmin()) {
    $tanggal = clean_input($_POST['tanggal']);
    $user_id = isset($_POST['user_id']) ? clean_input($_POST['user_id']) : '';
    if (!empty($user_id)) {
        $query = "INSERT INTO jadwal_khutbah (tanggal, sumber, user_id, nama_warga) VALUES ('$tanggal', 'pondok', '$user_id', NULL)";
        if (mysqli_query($conn, $query)) {
            $success = "Jadwal berhasil ditambahkan!";
            header("Location: jadwal_khutbah.php?tahun=" . date('Y', strtotime($tanggal)));
            exit();
        } else {
            $error = "Gagal menambahkan jadwal: " . mysqli_error($conn);
        }
    } else {
        $error = "Pilih khatib dari pondok!";
    }
}
$selected_year = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
$query_jadwal = "SELECT jk.*, u.nama, u.id as user_db_id, u.jenis_user
                 FROM jadwal_khutbah jk
                 LEFT JOIN users u ON jk.user_id = u.id
                 WHERE YEAR(jk.tanggal) = '$selected_year'
                 ORDER BY jk.tanggal";
$result_jadwal = mysqli_query($conn, $query_jadwal);
$jadwal_by_date = [];
while ($row = mysqli_fetch_assoc($result_jadwal)) {
    $jadwal_by_date[$row['tanggal']] = $row;
}
$query_users = "SELECT * FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
$result_users = mysqli_query($conn, $query_users);
$all_users = mysqli_fetch_all($result_users, MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Khutbah Jumat - Jadwal Piket</title>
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
        /* DROPDOWN SEARCH - UPDATED TO MATCH IMAM */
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
            z-index: 60;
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
            z-index: 70; /* Increased z-index */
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
        .modal.show {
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
                        📖
                    </div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
                            Jadwal Khutbah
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
                <a href="jadwal_laundry.php" class="nav-link px-3 sm:px-4 py-3 text-gray-600 hover:text-purple-600 hover:bg-purple-50 whitespace-nowrap transition text-sm sm:text-base">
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
                <a href="jadwal_khutbah.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">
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
        <?php if (isset($success)): ?>
        <div class="bg-gradient-to-r from-green-50 to-emerald-50 border-l-4 border-green-500 text-green-700 p-4 sm:p-5 mb-6 rounded-xl shadow-md fade-in">
            <div class="flex items-center">
                <span class="text-xl sm:text-2xl mr-3">✅</span>
                <p class="font-semibold text-sm sm:text-base"><?php echo $success; ?></p>
            </div>
        </div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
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
                    <span class="text-4xl sm:text-5xl mr-3 sm:mr-4">📖</span>
                    <span class="text-2xl sm:text-4xl">Jadwal Khutbah Jumat</span>
                </h2>
                <p class="text-base sm:text-xl opacity-90">Sistem Rotasi Pondok-Warga (1-2-2-1)</p>
            </div>
        </div>
        <!-- Search Section - UPDATED -->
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
                            <!-- Dropdown Users - UPDATED -->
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
                                class="px-4 sm:px-8 py-3 sm:py-4 bg-gradient-to-r from-gray-600 to-gray-700 hover:from-gray-700 hover:to-gray-800 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lg whitespace-nowrap">
                            Reset
                        </button>
                    </div>
                </div>
            </div>
            <p id="filter-status" class="text-xs sm:text-sm text-purple-600 mt-3 sm:mt-4 font-semibold"></p>
        </div>
        <?php if (isAdmin()): ?>
        <!-- Form Generate Jadwal -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-green-400 to-emerald-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl">
                    ⚡
                </span>
                <span class="text-sm sm:text-xl">Generate Jadwal Khutbah Tahunan</span>
            </h3>
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Tahun</label>
                        <input type="number" name="tahun_generate" value="<?php echo $selected_year; ?>" min="2020" max="2030" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition">
                    </div>
                </div>
                <button 
                    type="submit" 
                    name="generate_jadwal"
                    id="generateBtn"
                    class="w-full px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white font-bold rounded-xl transition shadow-lg transform hover:scale-105">
                    🔄 Generate Jadwal Tahunan
                </button>
            </form>
        </div>
        <?php endif; ?>
        <!-- Year Navigation -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-0">
                <?php
                $prev_year = $selected_year - 1;
                $next_year = $selected_year + 1;
                ?>
                <a href="?tahun=<?php echo $prev_year; ?>" 
                   class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                    ← Tahun Lalu
                </a>
                <h3 class="text-lg sm:text-2xl font-bold text-gray-800 text-center">
                    📅 Tahun <?php echo $selected_year; ?>
                </h3>
                <a href="?tahun=<?php echo $next_year; ?>" 
                   class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                    Tahun Depan →
                </a>
            </div>
        </div>
        <!-- Jadwal List -->
        <div class="card-modern overflow-hidden mb-6 sm:mb-8">
            <div class="bg-gradient-to-r from-purple-500 to-pink-500 p-4 sm:p-6 text-white">
                <h2 class="text-xl sm:text-2xl font-bold flex items-center">
                    <span class="mr-2 sm:mr-3 text-2xl">📅</span>
                    <span class="text-lg sm:text-2xl">Jadwal Khutbah Tahun Ini</span>
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="table-header">
                        <tr>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Tanggal</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Hari</th>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">Khatib</th>
                            <?php if (isAdmin()): ?>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold text-blue-700">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($jadwal_by_date)): ?>
                        <tr>
                            <td colspan="<?php echo isAdmin() ? 4 : 3; ?>" class="px-4 sm:px-6 py-8 sm:py-12 text-center">
                                <div class="text-gray-400 text-4xl sm:text-6xl mb-3 sm:mb-4">📭</div>
                                <p class="text-gray-500 font-semibold text-sm sm:text-base">Belum ada jadwal untuk tahun ini</p>
                                <?php if (isAdmin()): ?>
                                <p class="text-xs sm:text-sm text-gray-400 mt-2">Silakan generate jadwal terlebih dahulu</p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($jadwal_by_date as $tanggal => $jadwal): ?>
                            <tr class="table-row">
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <div class="font-semibold text-gray-800 text-xs sm:text-base">
                                        <?php echo date('d/m/Y', strtotime($tanggal)); ?>
                                    </div>
                                </td>
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <span class="inline-block px-2 sm:px-3 py-1 bg-purple-100 text-purple-700 rounded-lg font-semibold text-xs sm:text-sm">
                                        <?php echo date('l', strtotime($tanggal)) == 'Friday' ? 'Jumat' : date('l', strtotime($tanggal)); ?>
                                    </span>
                                </td>
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <?php if ($jadwal['sumber'] == 'pondok' && $jadwal['user_db_id']): ?>
                                        <div class="flex items-center space-x-2 bg-gradient-to-r from-purple-50 to-pink-50 px-3 sm:px-4 py-2 rounded-lg border border-purple-200 justify-center" data-user-id="<?php echo $jadwal['user_db_id']; ?>">
                                            <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center text-white font-bold text-xs shadow">
                                                <?php echo substr($jadwal['nama'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <span class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo $jadwal['nama']; ?></span>
                                                <span class="<?php echo $jadwal['jenis_user'] == 'pengurus' ? 'badge-pengurus' : 'badge-santri'; ?>">
                                                    <?php echo $jadwal['jenis_user'] == 'pengurus' ? '👔' : '🎓'; ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php elseif ($jadwal['sumber'] == 'warga'): ?>
                                        <div class="flex items-center justify-center space-x-2 bg-gradient-to-r from-gray-50 to-gray-100 px-3 sm:px-4 py-2 rounded-lg border border-gray-200">
                                            <span class="font-semibold text-gray-800 text-xs sm:text-sm">Warga / Tamu</span>
                                            <span class="text-xs bg-gray-200 text-gray-800 px-2 py-1 rounded-full font-semibold">W</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center text-gray-400 text-xs sm:text-sm">-</div>
                                    <?php endif; ?>
                                </td>
                                <?php if (isAdmin() && $jadwal['sumber'] == 'pondok'): ?>
                                <td class="px-4 sm:px-6 py-3 sm:py-4">
                                    <div class="flex justify-center space-x-2">
                                        <button onclick="openEditModal(<?php echo $jadwal['id']; ?>, '<?php echo addslashes($jadwal['nama'] ?? 'Belum Ditentukan'); ?>', '<?php echo $tanggal; ?>')" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg text-xs font-semibold transition">
                                            Edit
                                        </button>
                                        <a href="?hapus_jadwal=<?php echo $jadwal['id']; ?>" onclick="return confirm('Hapus jadwal ini?')" class="bg-red-500 hover:bg-red-600 text-white px-3 py-1 rounded-lg text-xs font-semibold transition">
                                            Hapus
                                        </a>
                                    </div>
                                </td>
                                <?php elseif (isAdmin()): ?>
                                <td class="px-4 sm:px-6 py-3 sm:py-4 text-center">
                                    <span class="text-xs bg-gray-200 text-gray-800 px-2 py-1 rounded-full font-semibold">Tidak Dapat Diedit</span>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if (isAdmin()): ?>
        <!-- Form Tambah Jadwal Manual -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-400 to-indigo-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl">
                    ➕
                </span>
                <span class="text-sm sm:text-xl">Tambah Jadwal Manual (Jika Diperlukan)</span>
            </h3>
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Tanggal</label>
                        <input type="date" name="tanggal" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Khatib Pondok</label>
                        <select name="user_id" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition">
                            <option value="">-- Pilih Khatib --</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['nama']); ?> (<?php echo ucfirst($user['jenis_user']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button 
                    type="submit" 
                    name="tambah_jadwal"
                    class="w-full px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base bg-gradient-to-r from-blue-500 to-indigo-500 hover:from-blue-600 hover:to-indigo-600 text-white font-bold rounded-xl transition shadow-lg transform hover:scale-105">
                    ➕ Tambah Jadwal Manual
                </button>
            </form>
        </div>
        <?php endif; ?>
        <!-- Legend -->
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border-l-4 border-blue-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
            <h3 class="font-bold text-blue-800 mb-2 sm:mb-3 text-base sm:text-lg flex items-center">
                <span class="mr-2">ℹ️</span>Informasi Sistem Jadwal Khutbah
            </h3>
            <div class="space-y-3">
                <div>
                    <p class="font-bold text-blue-800 mb-2 text-sm sm:text-base">🔄 Sistem Rotasi Pondok-Warga:</p>
                    <ul class="list-disc list-inside text-xs sm:text-sm text-blue-700 space-y-1 ml-2 sm:ml-4">
                        <li><strong>Jumat ke-1:</strong> Khatib dari Pondok (Santri/Pengurus) - Dapat diedit oleh Admin</li>
                        <li><strong>Jumat ke-2:</strong> Khatib dari Warga - Tampilan statis, tidak dapat diedit</li>
                        <li><strong>Jumat ke-3:</strong> Khatib dari Warga - Tampilan statis, tidak dapat diedit</li>
                        <li><strong>Jumat ke-4:</strong> Khatib dari Pondok (Santri/Pengurus) - Dapat diedit oleh Admin</li>
                        <li><strong>Jumat ke-5 (jika ada):</strong> Kembali ke Pondok, dan seterusnya...</li>
                    </ul>
                </div>
                <div>
                    <p class="font-bold text-blue-800 mb-2 text-sm sm:text-base">👤 Keterangan:</p>
                    <ul class="list-disc list-inside text-xs sm:text-sm text-blue-700 space-y-1 ml-2 sm:ml-4">
                        <li><strong>Badge:</strong> 👔 = Pengurus, 🎓 = Santri, W = Warga/Tamu</li>
                        <li><strong>Highlight:</strong> Gunakan fitur pencarian untuk melihat jadwal seseorang dengan highlight kuning</li>
                        <li><strong>Edit/Hapus:</strong> Hanya tersedia untuk jadwal yang berasal dari Pondok (Santri/Pengurus)</li>
                        <li><strong>Tambah Manual:</strong> Admin dapat menambahkan jadwal khutbah Pondok di tanggal selain Jumat (misalnya Idul Adha/Haji).</li>
                    </ul>
                </div>
            </div>
        </div>
        <!-- Footer -->
        <div class="text-center py-4 sm:py-6">
            <p class="text-xs sm:text-sm text-gray-500">
                © 2025 Jadwal Khutbah Jumat Qodr • Developed by Humam Iskandar
            </p>
        </div>
    </div>
    <!-- Modal Edit Jadwal -->
    <?php if (isAdmin()): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 p-4 sm:p-6 text-white rounded-t-xl">
                <div class="flex justify-between items-center">
                    <h3 class="text-xl sm:text-2xl font-bold">✏️ Edit Jadwal Khutbah (Pondok)</h3>
                    <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600 text-2xl font-bold">×</button>
                </div>
            </div>
            <form method="POST" id="formEditJadwal">
                <input type="hidden" name="id" id="edit_id">
                <div class="p-4 sm:p-6">
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Tanggal & Sumber</label>
                        <div class="px-4 py-3 bg-gradient-to-r from-gray-50 to-gray-100 rounded-lg border-2 border-gray-200">
                            <p class="font-semibold text-gray-800 text-sm sm:text-base" id="edit_info"></p>
                        </div>
                    </div>
                    <div class="mb-6">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Pilih Khatib Baru dari Pondok</label>
                        <select name="user_id" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition">
                            <option value="">-- Pilih Khatib --</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['nama']); ?> (<?php echo ucfirst($user['jenis_user']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex gap-2 sm:gap-3">
                        <button type="submit" name="edit_jadwal" class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-semibold rounded-xl transition shadow-lg">
                            Simpan Perubahan
                        </button>
                        <button type="button" onclick="closeEditModal()" class="flex-1 px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold rounded-xl transition">
                            Batal
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script>
    // Search Users Component - Sama seperti di Dashboard, Adzan, dan Imam
    class SearchUsers {
        constructor(options = {}) {
            this.searchInputId = options.searchInputId || 'searchInput';
            this.dropdownId = options.dropdownId || 'userDropdown';
            this.filterStatusId = options.filterStatusId || 'filter-status';
            this.highlightClass = options.highlightClass || 'highlight-user';
            this.dataAttribute = options.dataAttribute || 'data-user-id';
            this.currentFocus = -1;
            this.init();
        }

        init() {
            const searchInput = document.getElementById(this.searchInputId);
            const dropdown = document.getElementById(this.dropdownId);
            if (!searchInput || !dropdown) return;

            // Input event untuk filter
            searchInput.addEventListener('input', (e) => {
                this.filterUsers(e.target.value, dropdown);
                this.currentFocus = -1;
            });

            // Focus event untuk show dropdown
            searchInput.addEventListener('focus', () => {
                if (searchInput.value.length > 0) {
                    this.showDropdown(dropdown);
                }
            });

            // Blur event (optional, can be used to hide on losing focus)
            searchInput.addEventListener('blur', (e) => {
                // Delay hiding to allow click on dropdown item
                setTimeout(() => {
                    if (!e.relatedTarget || !e.relatedTarget.closest('#' + this.dropdownId)) {
                        this.hideDropdown(dropdown);
                    }
                }, 150);
            });

            // Keyboard navigation
            searchInput.addEventListener('keydown', (e) => {
                const items = this.getVisibleItems(dropdown);
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    this.currentFocus++;
                    this.setActiveItem(items, dropdown);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    this.currentFocus--;
                    this.setActiveItem(items, dropdown);
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (this.currentFocus > -1 && items[this.currentFocus]) {
                        items[this.currentFocus].click();
                    }
                } else if (e.key === 'Escape') {
                    this.hideDropdown(dropdown);
                    this.currentFocus = -1;
                }
            });

            // Click outside to close
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.search-input-wrapper')) {
                    this.hideDropdown(dropdown);
                }
            });

            // Click on dropdown item
            dropdown.addEventListener('click', (e) => {
                const option = e.target.closest('.user-option');
                if (option) {
                    this.selectUser(option.dataset.userId, option.dataset.userName, searchInput, dropdown);
                }
            });

            // Resize handler to hide dropdown on window resize
            window.addEventListener('resize', () => {
                this.hideDropdown(dropdown);
            });
        }

        getVisibleItems(dropdown) {
            return Array.from(dropdown.querySelectorAll('.user-option:not(.hidden-item)'));
        }

        setActiveItem(items, dropdown) {
            this.removeActiveState(dropdown);
            if (!items.length) return;
            if (this.currentFocus >= items.length) this.currentFocus = 0;
            if (this.currentFocus < 0) this.currentFocus = items.length - 1;
            items[this.currentFocus].classList.add('active');
            items[this.currentFocus].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        removeActiveState(dropdown) {
            dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('active'));
        }

        showDropdown(dropdown) { dropdown.classList.add('show'); }
        hideDropdown(dropdown) { 
            dropdown.classList.remove('show'); 
            this.removeActiveState(dropdown);
        }

        filterUsers(query, dropdown) {
            const items = dropdown.querySelectorAll('.user-option');
            const headers = dropdown.querySelectorAll('.dropdown-header'); // Jika ada header
            const lowerQuery = query.toLowerCase().trim();
            if (lowerQuery.length === 0) {
                this.hideDropdown(dropdown);
                return;
            }
            let pengurusVisible = false; // Jika ada filter kategori
            let santriVisible = false; // Jika ada filter kategori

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
            this.showDropdown(dropdown); // Re-position after filtering
        }

        selectUser(userId, userName, searchInput, dropdown) {
            if (!searchInput) return;
            // Set input value
            searchInput.value = userName;
            this.hideDropdown(dropdown); // Hide dropdown after selection
            // Highlight user
            this.highlightUser(userId, userName);
        }

        highlightUser(userId, userName) {
            // Remove previous highlights
            document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
                el.classList.remove(this.highlightClass);
            });

            // Add highlight to matching elements
            document.querySelectorAll(`[${this.dataAttribute}="${userId}"]`).forEach(el => {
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

        clearHighlight(searchInput, dropdown) {
            searchInput.value = '';
            // Remove highlights
            document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
                el.classList.remove(this.highlightClass);
            });
            // Reset dropdown
            dropdown.querySelectorAll('.user-option').forEach(item => {
                item.classList.remove('hidden-item');
            });
            dropdown.querySelectorAll('.dropdown-header').forEach(header => {
                header.style.display = 'block';
            });
            // Clear status
            const statusEl = document.getElementById(this.filterStatusId);
            if (statusEl) {
                statusEl.textContent = '';
            }
            this.hideDropdown(dropdown);
            this.currentFocus = -1;
        }
    }

    // Initialize
    document.addEventListener('DOMContentLoaded', () => {
        const searchUsers = new SearchUsers({
            searchInputId: 'searchInput',
            dropdownId: 'userDropdown',
            filterStatusId: 'filter-status',
            highlightClass: 'highlight-user',
            dataAttribute: 'data-user-id'
        });

        window.clearSearchAndHighlight = function() {
            const searchInput = document.getElementById('searchInput');
            const dropdown = document.getElementById('userDropdown');
            if (searchInput && dropdown) {
                searchUsers.clearHighlight(searchInput, dropdown);
            }
        };

        // Event listener untuk tombol generate (Solusi 1)
        const generateBtn = document.getElementById('generateBtn');
        if (generateBtn) {
            generateBtn.addEventListener('click', function(e) {
                const tahunInput = document.querySelector('input[name="tahun_generate"]');
                if (tahunInput && tahunInput.value) {
                    const confirmed = confirm(`Generate ulang jadwal khutbah untuk tahun ${tahunInput.value}?`);
                    if (!confirmed) {
                        e.preventDefault(); // Mencegah form dikirim jika user membatalkan
                    }
                }
            });
        }
    });

    // Edit Modal Functions
    function openEditModal(id, currentName, tanggal) {
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_info').textContent = tanggal + ' (Saat ini: ' + currentName + ')';
        document.getElementById('editModal').classList.add('show');
    }
    function closeEditModal() {
        document.getElementById('editModal').classList.remove('show');
    }
    </script>
    <?php endif; ?>
</body>
</html>