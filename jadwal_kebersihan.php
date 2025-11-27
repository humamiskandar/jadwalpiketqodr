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
    
    $query_update = "UPDATE jadwal_kebersihan SET user_id = '$user_id' WHERE id = '$jadwal_id'";
    if (mysqli_query($conn, $query_update)) {
        $success = "Jadwal berhasil diubah!";
    } else {
        $error = "Gagal mengubah jadwal!";
    }
}

// Handle generate jadwal (admin only)
if (isset($_POST['generate_jadwal']) && isAdmin()) {
    $tanggal_mulai = clean_input($_POST['tanggal_mulai']);
    $minggu = clean_input($_POST['minggu']);
    
    $query_santri = "SELECT id FROM users WHERE jenis_user = 'santri' ORDER BY nama";
    $result_santri = mysqli_query($conn, $query_santri);
    $santri = mysqli_fetch_all($result_santri, MYSQLI_ASSOC);
    
    $query_bagian = "SELECT id FROM bagian_kebersihan ORDER BY urutan";
    $result_bagian = mysqli_query($conn, $query_bagian);
    $bagian = mysqli_fetch_all($result_bagian, MYSQLI_ASSOC);
    
    $total_santri = count($santri);
    $total_bagian = count($bagian);
    
    if ($total_santri >= $total_bagian) {
        $query_delete = "DELETE FROM jadwal_kebersihan WHERE tanggal >= '$tanggal_mulai' AND tanggal < DATE_ADD('$tanggal_mulai', INTERVAL 7 DAY)";
        mysqli_query($conn, $query_delete);
        
        $shuffled_santri = $santri;
        shuffle($shuffled_santri);
        
        for ($i = 0; $i < $total_bagian; $i++) {
            $bagian_id = $bagian[$i]['id'];
            $user_id = $shuffled_santri[$i % $total_santri]['id'];
            
            for ($day = 0; $day < 7; $day++) {
                $tanggal = date('Y-m-d', strtotime($tanggal_mulai . " +$day days"));
                $query_insert = "INSERT INTO jadwal_kebersihan (tanggal, bagian_id, user_id, minggu_ke) VALUES ('$tanggal', '$bagian_id', '$user_id', '$minggu')";
                mysqli_query($conn, $query_insert);
            }
        }
        $success = "Jadwal kebersihan minggu ke-$minggu berhasil di-generate!";
    } else {
        $error = "Jumlah santri tidak mencukupi! Minimal $total_bagian santri diperlukan.";
    }
}

$selected_date = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');
$start_of_week = date('Y-m-d', strtotime('monday this week', strtotime($selected_date)));
$end_of_week = date('Y-m-d', strtotime('sunday this week', strtotime($selected_date)));

$query_jadwal = "SELECT jk.*, b.nama_bagian, b.urutan, u.nama, u.id as user_id 
                 FROM jadwal_kebersihan jk 
                 JOIN bagian_kebersihan b ON jk.bagian_id = b.id 
                 JOIN users u ON jk.user_id = u.id 
                 WHERE jk.tanggal >= '$start_of_week' AND jk.tanggal <= '$end_of_week'
                 ORDER BY jk.tanggal, b.urutan";
$result_jadwal = mysqli_query($conn, $query_jadwal);

$jadwal_grid = [];
while ($row = mysqli_fetch_assoc($result_jadwal)) {
    $jadwal_grid[$row['tanggal']][$row['nama_bagian']] = [
        'id' => $row['id'],
        'nama' => $row['nama'],
        'user_id' => $row['user_id']
    ];
}

$query_bagian = "SELECT * FROM bagian_kebersihan ORDER BY urutan";
$result_bagian = mysqli_query($conn, $query_bagian);
$bagian_list = mysqli_fetch_all($result_bagian, MYSQLI_ASSOC);

$query_users = "SELECT * FROM users WHERE role = 'publik' AND jenis_user = 'santri' ORDER BY nama";
$result_users = mysqli_query($conn, $query_users);
$all_users = mysqli_fetch_all($result_users, MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Kebersihan</title>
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
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-2xl gradient-bg flex items-center justify-center text-white font-bold text-xl sm:text-2xl shadow-lg icon-float">📋</div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">Jadwal Piket</h1>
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
                <a href="jadwal_kebersihan.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">🧹 <span class="hidden sm:inline">Kebersihan</span></a>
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
                    <span class="text-4xl sm:text-5xl mr-3 sm:mr-4">🧹</span>
                    <span class="text-2xl sm:text-4xl">Jadwal Kebersihan</span>
                </h2>
                <p class="text-base sm:text-xl opacity-90">Minggu: <?php echo date('d M', strtotime($start_of_week)); ?> - <?php echo date('d M Y', strtotime($end_of_week)); ?></p>
            </div>
        </div>

        <!-- Search Section - FIXED -->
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
                                <?php foreach ($all_users as $user): ?>
                                <div class="user-option" data-user-id="<?php echo $user['id']; ?>" data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
                                    <div class="flex items-center space-x-2 sm:space-x-3">
                                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-gradient-to-br from-blue-400 to-purple-500 flex items-center justify-center text-white font-bold shadow-md text-sm sm:text-base">
                                            <?php echo substr($user['nama'], 0, 1); ?>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-gray-800 text-sm sm:text-base"><?php echo htmlspecialchars($user['nama']); ?></p>
                                            <p class="text-xs text-gray-500">Santri</p>
                                        </div>
                                    </div>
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

        <?php if (isAdmin()): ?>
        <!-- Form Generate Jadwal -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
                <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-green-400 to-emerald-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 text-xl">⚡</span>
                <span class="text-sm sm:text-xl">Generate Jadwal Baru</span>
            </h3>
            <form method="POST" class="flex flex-wrap gap-3 sm:gap-4 items-end">
                <div class="flex-1 min-w-[150px] sm:min-w-[200px]">
                    <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">Tanggal Mulai (Senin)</label>
                    <input type="date" name="tanggal_mulai" required class="w-full px-3 sm:px-4 py-2 sm:py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                </div>
                <div class="flex-1 min-w-[150px] sm:min-w-[200px]">
                    <label class="block text-gray-700 text-xs sm:text-sm font-bold mb-2">Minggu Ke-</label>
                    <input type="number" name="minggu" required min="1" class="w-full px-3 sm:px-4 py-2 sm:py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 transition" placeholder="1, 2, 3, ...">
                </div>
                <button type="submit" name="generate_jadwal" class="px-4 sm:px-8 py-2 sm:py-3 text-sm sm:text-base bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white font-bold rounded-xl transition shadow-lg transform hover:scale-105 whitespace-nowrap">
                    Generate Jadwal
                </button>
            </form>
            <div class="mt-4 p-3 sm:p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl">
                <p class="text-xs font-bold text-blue-800 mb-2">💡 Sistem Mingguan:</p>
                <ul class="text-xs text-blue-700 space-y-1">
                    <li>• <strong>1 Orang = 1 Bagian = 7 Hari</strong></li>
                    <li>• Setiap santri bertanggung jawab satu bagian selama seminggu</li>
                </ul>
            </div>
        </div>
        <?php endif; ?>

        <!-- Week Navigation -->
        <div class="card-modern p-4 sm:p-6 mb-6 sm:mb-8">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-0">
                <a href="?tanggal=<?php echo date('Y-m-d', strtotime($start_of_week . ' -7 days')); ?>" class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md font-semibold text-center text-sm sm:text-base">← Minggu Lalu</a>
                <h3 class="text-base sm:text-xl font-bold text-gray-800 text-center">📅 <?php echo date('d M', strtotime($start_of_week)); ?> - <?php echo date('d M Y', strtotime($end_of_week)); ?></h3>
                <a href="?tanggal=<?php echo date('Y-m-d', strtotime($start_of_week . ' +7 days')); ?>" class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white rounded-xl transition shadow-md font-semibold text-center text-sm sm:text-base">Minggu Depan →</a>
            </div>
        </div>

        <!-- Jadwal Grid -->
        <div class="card-modern overflow-hidden mb-6 sm:mb-8">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="table-header">
                        <tr>
                            <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700 sticky left-0 table-header">Bagian</th>
                            <?php
                            for ($i = 0; $i < 7; $i++) {
                                $date = date('Y-m-d', strtotime($start_of_week . " +$i days"));
                                $day_name = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                                $day = date('w', strtotime($date));
                                $is_weekend = ($day == 0 || $day == 6);
                                $text_color = $is_weekend ? 'text-red-600' : 'text-blue-700';
                                echo '<th class="px-3 sm:px-6 py-4 sm:py-5 text-center text-xs sm:text-sm font-bold ' . $text_color . ' min-w-[120px] sm:min-w-[150px]">';
                                echo '<div class="font-bold">' . $day_name[$day] . '</div>';
                                echo '<div class="text-xs font-normal mt-1">' . date('d/m', strtotime($date)) . '</div>';
                                echo '</th>';
                            }
                            ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($bagian_list as $bagian): ?>
                        <tr class="table-row">
                            <td class="px-4 sm:px-6 py-3 sm:py-4 font-bold text-gray-800 text-xs sm:text-base sticky left-0 bg-white border-r border-gray-200">
                                <div class="flex items-center">
                                    <span class="w-2 h-2 bg-blue-500 rounded-full mr-2 sm:mr-3"></span>
                                    <?php echo $bagian['nama_bagian']; ?>
                                </div>
                            </td>
                            <?php
                            for ($i = 0; $i < 7; $i++) {
                                $date = date('Y-m-d', strtotime($start_of_week . " +$i days"));
                                $jadwal_data = isset($jadwal_grid[$date][$bagian['nama_bagian']]) ? $jadwal_grid[$date][$bagian['nama_bagian']] : null;
                                $nama = $jadwal_data ? $jadwal_data['nama'] : '-';
                                $user_id = $jadwal_data ? $jadwal_data['user_id'] : '';
                                $jadwal_id = $jadwal_data ? $jadwal_data['id'] : '';
                                
                                echo '<td class="px-3 sm:px-6 py-3 sm:py-4 text-center text-xs sm:text-sm text-gray-700" data-user-id="' . $user_id . '">';
                                if ($nama != '-') {
                                    echo '<div class="inline-flex items-center px-3 sm:px-4 py-2 bg-blue-50 rounded-lg font-semibold text-blue-700 relative group">';
                                    echo $nama;
                                    if (isAdmin()) {
                                        $day_names = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                                        $day_name = $day_names[date('w', strtotime($date))];
                                        echo '<button onclick="openEditModal(' . $jadwal_id . ', \'' . $nama . '\', \'' . $bagian['nama_bagian'] . '\', \'' . $day_name . '\', \'' . date('d/m/Y', strtotime($date)) . '\')" class="ml-2 opacity-0 group-hover:opacity-100 transition-opacity bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs font-bold">✏️</button>';
                                    }
                                    echo '</div>';
                                } else {
                                    echo '<span class="text-gray-400">-</span>';
                                }
                                echo '</td>';
                            }
                            ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Info Box -->
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border-l-4 border-blue-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
            <h3 class="font-bold text-blue-800 mb-2 sm:mb-3 flex items-center text-base sm:text-lg">
                <span class="mr-2">📘</span> Cara Kerja Sistem Mingguan
            </h3>
            <div class="text-xs sm:text-sm text-blue-700">
                <p><strong>1 Orang = 1 Bagian = 7 Hari</strong></p>
                <p>Setiap santri bertanggung jawab pada satu bagian selama 1 minggu penuh.</p>
                <?php if (isAdmin()): ?>
                <p class="mt-2"><strong>Edit Manual:</strong> Klik tombol ✏️ yang muncul saat hover untuk mengubah jadwal.</p>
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
            <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-4">Edit Jadwal Kebersihan</h3>
            <form method="POST" id="editForm">
                <input type="hidden" name="jadwal_id" id="edit_jadwal_id">
                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Detail Jadwal</label>
                    <div class="px-4 py-3 bg-gray-100 rounded-lg">
                        <p class="font-semibold text-gray-800 text-sm sm:text-base" id="edit_info"></p>
                    </div>
                </div>
                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Pilih Santri Baru</label>
                    <select name="user_id" required class="w-full px-4 py-3 text-sm sm:text-base border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 transition">
                        <option value="">-- Pilih Santri --</option>
                        <?php foreach ($all_users as $user): ?>
                        <option value="<?php echo $user['id']; ?>"><?php echo $user['nama']; ?></option>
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
                const lowerQuery = query.toLowerCase().trim();

                if (lowerQuery.length === 0) {
                    this.hideDropdown();
                    return;
                }

                items.forEach(item => {
                    const name = item.dataset.userName.toLowerCase();
                    if (name.includes(lowerQuery)) item.classList.remove('hidden-item');
                    else item.classList.add('hidden-item');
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
                    if (!el.classList.contains('user-option')) el.classList.add('highlight-user');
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
            }
        }

        const searchUsers = new SearchUsers();
        function clearSearchAndHighlight() { searchUsers.clearSearch(); }

        // Close dropdown on scroll
        window.addEventListener('scroll', () => {
            searchUsers.hideDropdown();
            const nav = document.querySelector('nav');
            if (window.scrollY > 100) nav?.classList.add('shadow-2xl');
            else nav?.classList.remove('shadow-2xl');
        });

        <?php if (isAdmin()): ?>
        function openEditModal(jadwalId, currentUser, bagian, hari, tanggal) {
            document.getElementById('edit_jadwal_id').value = jadwalId;
            document.getElementById('edit_info').textContent = bagian + ' - ' + hari + ' (' + tanggal + ') - Saat ini: ' + currentUser;
            document.getElementById('editModal').classList.add('show');
        }

        function closeEditModal() { document.getElementById('editModal').classList.remove('show'); }

        document.getElementById('editModal').addEventListener('click', function(e) {
            if (e.target === this) closeEditModal();
        });
        <?php endif; ?>

        // Mobile nav scroll
        if (window.innerWidth < 768) {
            const navScroll = document.querySelector('.nav-scroll');
            const activeLink = navScroll?.querySelector('.active');
            if (activeLink) setTimeout(() => activeLink.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' }), 100);
        }

        console.log('✅ Jadwal Kebersihan loaded successfully!');
    </script>
</body>
</html>