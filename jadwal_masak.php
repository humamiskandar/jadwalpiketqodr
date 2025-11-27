<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$success = '';
$error = '';

// Handle success messages from redirects
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'tambah_kelompok':
            $success = "Kelompok berhasil ditambahkan!";
            break;
        case 'edit_kelompok':
            $success = "Nama kelompok berhasil diubah!";
            break;
        case 'hapus_kelompok':
            $success = "Kelompok berhasil dihapus!";
            break;
        case 'assign_anggota':
            $success = "Anggota kelompok berhasil diperbarui!";
            break;
    }
}

// Get current month for redirect
$current_month = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');

// Generate unique form token if not exists
if (!isset($_SESSION['form_token'])) {
    $_SESSION['form_token'] = bin2hex(random_bytes(32));
}
// Handle tambah kelompok baru (Admin only)
if (isset($_POST['tambah_kelompok']) && isAdmin() && !isset($_POST['hapus_kelompok']) && !isset($_POST['edit_kelompok']) && !isset($_POST['assign_anggota'])) {
    if (!isset($_POST['form_token']) || $_POST['form_token'] !== $_SESSION['form_token']) {
        $error = "Invalid form submission!";
    } else {
        $nama_kelompok = clean_input($_POST['nama_kelompok']);
        
        $stmt_check = mysqli_prepare($conn, "SELECT id FROM kelompok_masak WHERE nama_kelompok = ?");
        mysqli_stmt_bind_param($stmt_check, "s", $nama_kelompok);
        mysqli_stmt_execute($stmt_check);
        mysqli_stmt_store_result($stmt_check);
        
        if (mysqli_stmt_num_rows($stmt_check) > 0) {
            $error = "Kelompok dengan nama tersebut sudah ada!";
            mysqli_stmt_close($stmt_check);
        } else {
            mysqli_stmt_close($stmt_check);
            
            $stmt = mysqli_prepare($conn, "INSERT INTO kelompok_masak (nama_kelompok) VALUES (?)");
            mysqli_stmt_bind_param($stmt, "s", $nama_kelompok);
            
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION['form_token'] = bin2hex(random_bytes(32));
                header("Location: jadwal_masak.php?tab=kelola&bulan=$current_month&success=tambah_kelompok");
                exit();
            } else {
                $error = "Gagal menambahkan kelompok: " . mysqli_error($conn);
                mysqli_stmt_close($stmt);
            }
        }
    }
}
// Handle edit nama kelompok (Admin only)
if (isset($_POST['edit_kelompok']) && isAdmin()) {
    if (isset($_POST['tambah_kelompok']) || isset($_POST['hapus_kelompok']) || isset($_POST['assign_anggota'])) {
        // Skip if other actions present
    } else {
        $kelompok_id = clean_input($_POST['kelompok_id']);
        $nama_kelompok = clean_input($_POST['nama_kelompok']);
        
        $stmt_check = mysqli_prepare($conn, "SELECT id FROM kelompok_masak WHERE nama_kelompok = ? AND id != ?");
        mysqli_stmt_bind_param($stmt_check, "si", $nama_kelompok, $kelompok_id);
        mysqli_stmt_execute($stmt_check);
        mysqli_stmt_store_result($stmt_check);
        
        if (mysqli_stmt_num_rows($stmt_check) > 0) {
            $error = "Nama kelompok sudah digunakan oleh kelompok lain!";
            mysqli_stmt_close($stmt_check);
        } else {
            mysqli_stmt_close($stmt_check);
            
            $stmt = mysqli_prepare($conn, "UPDATE kelompok_masak SET nama_kelompok = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "si", $nama_kelompok, $kelompok_id);
            
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header("Location: jadwal_masak.php?tab=kelola&bulan=$current_month&success=edit_kelompok");
                exit();
            } else {
                $error = "Gagal mengubah nama kelompok: " . mysqli_error($conn);
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// Handle hapus kelompok (Admin only)
if (isset($_POST['hapus_kelompok']) && isAdmin()) {
    if (isset($_POST['tambah_kelompok']) || isset($_POST['edit_kelompok']) || isset($_POST['assign_anggota'])) {
        // Skip if other actions present
    } else if (isset($_POST['kelompok_id'])) {
        $kelompok_id = clean_input($_POST['kelompok_id']);
        
        mysqli_begin_transaction($conn);
        
        try {
            $check_jadwal = mysqli_query($conn, "SHOW TABLES LIKE 'jadwal_masak'");
            
            if (mysqli_num_rows($check_jadwal) > 0) {
                $stmt_jadwal1 = mysqli_prepare($conn, "DELETE FROM jadwal_masak WHERE kelompok_id = ?");
                mysqli_stmt_bind_param($stmt_jadwal1, "i", $kelompok_id);
                mysqli_stmt_execute($stmt_jadwal1);
                mysqli_stmt_close($stmt_jadwal1);
                
                $stmt_jadwal2 = mysqli_prepare($conn, "DELETE FROM jadwal_masak WHERE kelompok_belanja_id = ?");
                mysqli_stmt_bind_param($stmt_jadwal2, "i", $kelompok_id);
                mysqli_stmt_execute($stmt_jadwal2);
                mysqli_stmt_close($stmt_jadwal2);
            }
            
            $stmt1 = mysqli_prepare($conn, "DELETE FROM anggota_kelompok_masak WHERE kelompok_id = ?");
            mysqli_stmt_bind_param($stmt1, "i", $kelompok_id);
            mysqli_stmt_execute($stmt1);
            mysqli_stmt_close($stmt1);
            
            $stmt3 = mysqli_prepare($conn, "DELETE FROM kelompok_masak WHERE id = ?");
            mysqli_stmt_bind_param($stmt3, "i", $kelompok_id);
            
            if (!mysqli_stmt_execute($stmt3)) {
                throw new Exception(mysqli_error($conn));
            }
            
            $affected_rows = mysqli_stmt_affected_rows($stmt3);
            mysqli_stmt_close($stmt3);
            
            if ($affected_rows == 0) {
                throw new Exception("Kelompok tidak ditemukan atau sudah dihapus");
            }
            
            mysqli_commit($conn);
            header("Location: jadwal_masak.php?tab=kelola&bulan=$current_month&success=hapus_kelompok");
            exit();
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Gagal menghapus kelompok: " . $e->getMessage();
        }
    }
}

// Handle assign anggota ke kelompok (Admin only)
if (isset($_POST['assign_anggota']) && isAdmin()) {
    if (isset($_POST['tambah_kelompok']) || isset($_POST['edit_kelompok']) || isset($_POST['hapus_kelompok'])) {
        // Skip if other actions present
    } else {
        $kelompok_id = clean_input($_POST['kelompok_id']);
        $user_ids = isset($_POST['user_ids']) ? $_POST['user_ids'] : [];
        
        mysqli_begin_transaction($conn);
        
        try {
            $stmt_del = mysqli_prepare($conn, "DELETE FROM anggota_kelompok_masak WHERE kelompok_id = ?");
            mysqli_stmt_bind_param($stmt_del, "i", $kelompok_id);
            mysqli_stmt_execute($stmt_del);
            mysqli_stmt_close($stmt_del);
            
            if (!empty($user_ids)) {
                $stmt_ins = mysqli_prepare($conn, "INSERT INTO anggota_kelompok_masak (kelompok_id, user_id) VALUES (?, ?)");
                
                foreach ($user_ids as $user_id) {
                    $user_id = clean_input($user_id);
                    mysqli_stmt_bind_param($stmt_ins, "ii", $kelompok_id, $user_id);
                    
                    if (!mysqli_stmt_execute($stmt_ins)) {
                        throw new Exception(mysqli_error($conn));
                    }
                }
                mysqli_stmt_close($stmt_ins);
            }
            
            mysqli_commit($conn);
            header("Location: jadwal_masak.php?tab=kelola&bulan=$current_month&success=assign_anggota");
            exit();
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Gagal mengupdate anggota kelompok: " . $e->getMessage();
        }
    }
}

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

// Get all santri for management
$query_all_santri = "SELECT * FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
$result_all_santri = mysqli_query($conn, $query_all_santri);
$all_santri = mysqli_fetch_all($result_all_santri, MYSQLI_ASSOC);

// Get kelompok with members count
$query_kelompok = "SELECT k.id, k.nama_kelompok, k.created_at,
                   COUNT(DISTINCT akm.user_id) as jumlah_anggota
                   FROM kelompok_masak k
                   LEFT JOIN anggota_kelompok_masak akm ON k.id = akm.kelompok_id
                   GROUP BY k.id, k.nama_kelompok, k.created_at
                   ORDER BY k.id";
$result_kelompok = mysqli_query($conn, $query_kelompok);

// Periksa apakah query berhasil
if (!$result_kelompok) {
    die("Query Error: " . mysqli_error($conn));
}

// Reset pointer dan ambil semua data
mysqli_data_seek($result_kelompok, 0);
$kelompok_list = mysqli_fetch_all($result_kelompok, MYSQLI_ASSOC);

// Get members for each kelompok
foreach ($kelompok_list as &$kelompok) {
    $kelompok_id = $kelompok['id'];
    $query_members = "SELECT DISTINCT u.id, u.nama, u.jenis_user
                     FROM users u 
                     INNER JOIN anggota_kelompok_masak akm ON u.id = akm.user_id 
                     WHERE akm.kelompok_id = ? 
                     ORDER BY u.nama";
    
    $stmt = mysqli_prepare($conn, $query_members);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $kelompok_id);
        mysqli_stmt_execute($stmt);
        $result_members = mysqli_stmt_get_result($stmt);
        $kelompok['members'] = mysqli_fetch_all($result_members, MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
    } else {
        $kelompok['members'] = [];
    }
}
unset($kelompok); // Break reference

// Get current month
$selected_month = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$start_of_month = $selected_month . '-01';
$end_of_month = date('Y-m-t', strtotime($start_of_month));

// Generate jadwal for the month
$jadwal_list = [];
$current_date = strtotime($start_of_month);
$end_timestamp = strtotime($end_of_month);

while ($current_date <= $end_timestamp) {
    $tanggal = date('Y-m-d', $current_date);
    $jadwal = generateJadwalMasak($conn, $tanggal);
    
    if ($jadwal) {
        $kelompok_masak_id = $jadwal['kelompok_masak']['id'];
        $query_anggota_masak = "SELECT DISTINCT u.id, u.nama 
                                FROM users u 
                                JOIN anggota_kelompok_masak akm ON u.id = akm.user_id 
                                WHERE akm.kelompok_id = ? 
                                ORDER BY u.nama";
        
        $stmt = mysqli_prepare($conn, $query_anggota_masak);
        mysqli_stmt_bind_param($stmt, "i", $kelompok_masak_id);
        mysqli_stmt_execute($stmt);
        $result_anggota_masak = mysqli_stmt_get_result($stmt);
        $jadwal['anggota_masak'] = mysqli_fetch_all($result_anggota_masak, MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
        
        if ($jadwal['kelompok_belanja']) {
            $kelompok_belanja_id = $jadwal['kelompok_belanja']['id'];
            $query_anggota_belanja = "SELECT DISTINCT u.id, u.nama 
                                     FROM users u 
                                     JOIN anggota_kelompok_masak akm ON u.id = akm.user_id 
                                     WHERE akm.kelompok_id = ? 
                                     ORDER BY u.nama";
            
            $stmt = mysqli_prepare($conn, $query_anggota_belanja);
            mysqli_stmt_bind_param($stmt, "i", $kelompok_belanja_id);
            mysqli_stmt_execute($stmt);
            $result_anggota_belanja = mysqli_stmt_get_result($stmt);
            $jadwal['anggota_belanja'] = mysqli_fetch_all($result_anggota_belanja, MYSQLI_ASSOC);
            mysqli_stmt_close($stmt);
        }
        
        $jadwal_list[] = $jadwal;
    }
    
    $current_date = strtotime('+1 day', $current_date);
}

// Warna untuk setiap kelompok
$color_options = [
    ['bg' => 'from-red-500 to-red-600', 'light' => 'bg-red-50', 'border' => 'border-red-500', 'text' => 'text-red-600'],
    ['bg' => 'from-blue-500 to-blue-600', 'light' => 'bg-blue-50', 'border' => 'border-blue-500', 'text' => 'text-blue-600'],
    ['bg' => 'from-green-500 to-green-600', 'light' => 'bg-green-50', 'border' => 'border-green-500', 'text' => 'text-green-600'],
    ['bg' => 'from-yellow-500 to-yellow-600', 'light' => 'bg-yellow-50', 'border' => 'border-yellow-500', 'text' => 'text-yellow-600'],
    ['bg' => 'from-purple-500 to-purple-600', 'light' => 'bg-purple-50', 'border' => 'border-purple-500', 'text' => 'text-purple-600'],
    ['bg' => 'from-pink-500 to-pink-600', 'light' => 'bg-pink-50', 'border' => 'border-pink-500', 'text' => 'text-pink-600'],
    ['bg' => 'from-indigo-500 to-indigo-600', 'light' => 'bg-indigo-50', 'border' => 'border-indigo-500', 'text' => 'text-indigo-600'],
    ['bg' => 'from-orange-500 to-orange-600', 'light' => 'bg-orange-50', 'border' => 'border-orange-500', 'text' => 'text-orange-600'],
];

$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'jadwal';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Masak - Jadwal Piket</title>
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
            transform: translateY(-4px);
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
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.7);
            animation: fadeIn 0.3s;
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 1.5rem;
            width: 90%;
            max-width: 600px;
            max-height: 85vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideIn 0.3s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .close {
            color: #fff;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.3s;
            line-height: 1;
        }
        
        .close:hover,
        .close:focus {
            color: #f0f0f0;
        }
        
        .checkbox-item {
            transition: all 0.2s;
        }
        
        .checkbox-item:hover {
            background: #f3f4f6;
        }
        
        .checkbox-item input:checked + label {
            font-weight: 600;
            color: #7c3aed;
        }
        
        .tab-button {
            transition: all 0.3s;
        }
        
        .tab-button.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        @media (max-width: 768px) {
            .nav-scroll {
                scrollbar-width: none;
                -ms-overflow-style: none;
            }
            
            .nav-scroll::-webkit-scrollbar {
                display: none;
            }
            
            .modal-content {
                width: 95%;
                margin: 10% auto;
            }
        }
        
        .glow-effect {
            box-shadow: 0 0 30px rgba(102, 126, 234, 0.4);
        }
        
        @keyframes fadeInUp {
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
            animation: fadeInUp 0.5s ease-out forwards;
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

    <!-- Sub Navigation -->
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
            <a href="jadwal_masak.php" class="nav-link active px-3 sm:px-4 py-3 text-purple-600 font-semibold whitespace-nowrap text-sm sm:text-base">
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
                <span class="text-4xl sm:text-5xl mr-3 sm:mr-4">🍳</span>
                <span class="text-2xl sm:text-4xl">Jadwal Masak & Belanja</span>
            </h2>
            <p class="text-base sm:text-xl opacity-90">Sistem Rotasi Otomatis - Masak Harian & Belanja 3 Hari</p>
        </div>
    </div>

    <!-- Tab Navigation -->
    <?php if (isAdmin()): ?>
    <div class="card-modern p-2 mb-6">
        <div class="flex gap-2">
            <a href="?tab=jadwal&bulan=<?php echo $selected_month; ?>" 
               class="tab-button flex-1 px-4 py-3 rounded-xl font-semibold text-center transition <?php echo $active_tab === 'jadwal' ? 'active' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">
                📅 Lihat Jadwal
            </a>
            <a href="?tab=kelola&bulan=<?php echo $selected_month; ?>" 
               class="tab-button flex-1 px-4 py-3 rounded-xl font-semibold text-center transition <?php echo $active_tab === 'kelola' ? 'active' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">
                ⚙️ Kelola Kelompok
            </a>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_tab === 'jadwal'): ?>
    <!-- JADWAL TAB CONTENT -->
    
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
                        
                        <!-- Dropdown Users - FIXED VERSION -->
                        <div id="userDropdown" class="dropdown-modern">
                            <?php 
                            $current_type = '';
                            foreach ($all_santri as $user): 
                                if ($current_type != $user['jenis_user']) {
                                    $current_type = $user['jenis_user'];
                                    echo '<div class="dropdown-category-header">' . ($current_type == 'pengurus' ? '👑 Pengurus' : '👤 Santri') . '</div>';
                                }
                            ?>
                            <div class="user-option" 
                                 data-user-id="<?php echo $user['id']; ?>" 
                                 data-user-name="<?php echo htmlspecialchars($user['nama']); ?>">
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
                    
                    <button onclick="clearSearchAndHighlight()" 
                            class="px-4 sm:px-8 py-3 sm:py-4 bg-gradient-to-r from-gray-600 to-gray-700 hover:from-gray-700 hover:to-gray-800 text-white text-sm font-semibold rounded-xl transition shadow-md hover:shadow-lg whitespace-nowrap">
                        Reset
                    </button>
                </div>
            </div>
        </div>
        <p id="filter-status" class="text-xs sm:text-sm text-purple-600 mt-3 sm:mt-4 font-semibold"></p>
    </div>

    <!-- Kelompok Cards -->
    <div class="mb-6 sm:mb-8 jadwal-section">
        <h2 class="text-xl sm:text-2xl font-bold text-gray-800 mb-4 sm:mb-6 flex items-center">
            <span class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-xl flex items-center justify-center text-white mr-2 sm:mr-3 icon-float text-lg sm:text-2xl">
                👥
            </span>
            <span class="text-lg sm:text-2xl">Daftar Kelompok (<?php echo count($kelompok_list); ?> Kelompok)</span>
        </h2>
        
        <?php if (empty($kelompok_list)): ?>
        <div class="card-modern p-8 sm:p-12 text-center">
            <div class="text-gray-400 text-4xl sm:text-6xl mb-3 sm:mb-4">📭</div>
            <p class="text-gray-500 font-semibold text-base sm:text-lg">Belum ada kelompok</p>
            <?php if (isAdmin()): ?>
            <p class="text-xs sm:text-sm text-gray-400 mt-2">Silakan buat kelompok di tab "Kelola Kelompok"</p>
            <a href="?tab=kelola" class="inline-block mt-4 px-6 py-3 bg-gradient-to-r from-orange-600 to-red-600 hover:from-orange-700 hover:to-red-700 text-white font-semibold rounded-xl transition shadow-lg">
                ⚙️ Kelola Kelompok
            </a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 sm:gap-6">
            <?php foreach ($kelompok_list as $index => $kelompok): 
                $color = $color_options[$index % count($color_options)];
            ?>
            <div class="bg-white rounded-xl sm:rounded-2xl shadow-lg overflow-hidden card-modern border-t-4 <?php echo $color['border']; ?>">
                <!-- Header Kelompok -->
                <div class="bg-gradient-to-r <?php echo $color['bg']; ?> p-3 sm:p-4 text-white">
                    <h3 class="text-lg sm:text-xl font-bold"><?php echo htmlspecialchars($kelompok['nama_kelompok']); ?></h3>
                    <p class="text-xs sm:text-sm opacity-90"><?php echo $kelompok['jumlah_anggota']; ?> Anggota</p>
                </div>
                
                <!-- Daftar Anggota -->
                <div class="p-3 sm:p-4 max-h-80 overflow-y-auto">
                    <?php if (!empty($kelompok['members'])): ?>
                        <?php foreach ($kelompok['members'] as $member): ?>
                        <div class="flex items-center space-x-2 sm:space-x-3 p-2 <?php echo $color['light']; ?> rounded-lg mb-2" data-user-id="<?php echo $member['id']; ?>">
                            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br <?php echo $color['bg']; ?> flex items-center justify-center text-white font-bold text-xs sm:text-sm shadow">
                                <?php echo strtoupper(substr($member['nama'], 0, 1)); ?>
                            </div>
                            <p class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo htmlspecialchars($member['nama']); ?></p>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-gray-500 italic text-center py-4 text-xs sm:text-sm">Belum ada anggota</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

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
            <a href="?tab=jadwal&bulan=<?php echo $prev_month; ?>" 
               class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-gray-200 to-gray-300 hover:from-gray-300 hover:to-gray-400 rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                ← Bulan Lalu
            </a>
            <h3 class="text-lg sm:text-2xl font-bold text-gray-800 text-center">
                📅 <?php echo $current_month_name . ' ' . $current_year; ?>
            </h3>
            <a href="?tab=jadwal&bulan=<?php echo $next_month; ?>" 
               class="w-full sm:w-auto px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-orange-500 to-red-500 hover:from-orange-600 hover:to-red-600 text-white rounded-xl transition shadow-md hover:shadow-lg font-semibold text-center text-sm sm:text-base">
                Bulan Depan →
            </a>
        </div>
    </div>

    <!-- Jadwal Table -->
    <div class="card-modern overflow-hidden mb-6 sm:mb-8 jadwal-section">
        <div class="bg-gradient-to-r from-orange-500 to-red-500 p-4 sm:p-6 text-white">
            <h2 class="text-xl sm:text-2xl font-bold flex items-center">
                <span class="mr-2 sm:mr-3 text-2xl">📅</span>
                <span class="text-lg sm:text-2xl">Jadwal Masak & Belanja Bulan Ini</span>
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="table-header">
                    <tr>
                        <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Tanggal</th>
                        <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Kelompok Masak</th>
                        <th class="px-4 sm:px-6 py-4 sm:py-5 text-left text-xs sm:text-sm font-bold text-blue-700">Kelompok Belanja</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($jadwal_list)): ?>
                    <tr>
                        <td colspan="3" class="px-4 sm:px-6 py-8 sm:py-12 text-center">
                            <div class="text-gray-400 text-4xl sm:text-6xl mb-3 sm:mb-4">📭</div>
                            <p class="text-gray-500 font-semibold text-sm sm:text-base">Belum ada jadwal untuk bulan ini</p>
                            <?php if (isAdmin()): ?>
                            <p class="text-xs sm:text-sm text-gray-400 mt-2">Silakan buat kelompok terlebih dahulu</p>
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
                                <div class="text-xs text-gray-500">
                                    <?php 
                                    $hari_indo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                                    echo $hari_indo[date('w', strtotime($jadwal['tanggal']))];
                                    ?>
                                </div>
                                <?php if ($is_today): ?>
                                <span class="text-xs bg-green-200 text-green-800 px-2 py-1 rounded-full font-semibold mt-1 inline-block">Hari Ini</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                <div class="mb-2">
                                    <span class="inline-block px-2 sm:px-3 py-1 bg-red-100 text-red-700 rounded-lg font-semibold text-xs sm:text-sm">
                                        🍳 <?php echo $jadwal['kelompok_masak']['nama_kelompok']; ?>
                                    </span>
                                </div>
                                <?php if (!empty($jadwal['anggota_masak'])): ?>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach ($jadwal['anggota_masak'] as $anggota): ?>
                                    <div class="flex items-center space-x-2 bg-gradient-to-r from-red-50 to-orange-50 px-3 sm:px-4 py-2 rounded-lg border border-red-200" data-user-id="<?php echo $anggota['id']; ?>">
                                        <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br from-red-500 to-orange-500 flex items-center justify-center text-white font-bold text-xs shadow">
                                            <?php echo substr($anggota['nama'], 0, 1); ?>
                                        </div>
                                        <span class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo $anggota['nama']; ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-xs text-gray-500 italic">Belum ada anggota</p>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                <?php if ($jadwal['kelompok_belanja']): ?>
                                <div class="mb-2">
                                    <span class="inline-block px-2 sm:px-3 py-1 bg-orange-100 text-orange-700 rounded-lg font-semibold text-xs sm:text-sm">
                                        🛒 <?php echo $jadwal['kelompok_belanja']['nama_kelompok']; ?>
                                    </span>
                                </div>
                                <?php if (!empty($jadwal['anggota_belanja'])): ?>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach ($jadwal['anggota_belanja'] as $anggota): ?>
                                    <div class="flex items-center space-x-2 bg-gradient-to-r from-orange-50 to-yellow-50 px-3 sm:px-4 py-2 rounded-lg border border-orange-200" data-user-id="<?php echo $anggota['id']; ?>">
                                        <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full bg-gradient-to-br from-orange-500 to-yellow-500 flex items-center justify-center text-white font-bold text-xs shadow">
                                            <?php echo substr($anggota['nama'], 0, 1); ?>
                                        </div>
                                        <span class="font-semibold text-gray-800 text-xs sm:text-sm"><?php echo $anggota['nama']; ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-xs text-gray-500 italic">Belum ada anggota</p>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="text-xs text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Legend -->
    <div class="bg-gradient-to-r from-orange-50 to-red-50 border-l-4 border-orange-500 p-4 sm:p-6 rounded-xl shadow-md mb-6 sm:mb-8">
        <h3 class="font-bold text-orange-800 mb-2 sm:mb-3 text-base sm:text-lg flex items-center">
            <span class="mr-2">📘</span> Informasi Sistem Jadwal
        </h3>
        <ul class="list-disc list-inside text-xs sm:text-sm text-orange-700 space-y-2">
            <li><strong>Jadwal Masak:</strong> Rotasi otomatis setiap hari</li>
            <li><strong>Jadwal Belanja:</strong> Rotasi otomatis setiap 3 hari sekali</li>
            <li><strong>Sistem Otomatis:</strong> Tidak perlu generate manual, jadwal dibuat otomatis berdasarkan urutan kelompok</li>
            <li><strong>Rotasi Fair:</strong> Setiap kelompok mendapat giliran yang adil</li>
            <li><strong>Highlight:</strong> Gunakan fitur pencarian untuk melihat jadwal seseorang dengan highlight kuning</li>
            <?php if (isAdmin()): ?>
            <li><strong>Kelola Kelompok:</strong> Klik tab "Kelola Kelompok" untuk menambah, edit, atau hapus kelompok</li>
            <?php endif; ?>
        </ul>
    </div>

    <?php else: ?>
    <!-- KELOLA TAB CONTENT (Admin Only) -->
    
    <div class="card-modern p-6 sm:p-8">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl sm:text-2xl font-bold text-gray-800 flex items-center">
                <span class="w-10 h-10 bg-orange-100 text-orange-600 rounded-xl flex items-center justify-center mr-3 text-2xl">
                    👥
                </span>
                Kelola Kelompok
            </h3>
            <button onclick="openModal('modalTambahKelompok')" class="px-4 sm:px-6 py-2 sm:py-3 bg-gradient-to-r from-orange-500 to-red-600 hover:from-orange-600 hover:to-red-700 text-white font-semibold rounded-xl transition shadow-lg text-sm sm:text-base">
                + Tambah
            </button>
        </div>

        <div class="space-y-4 max-h-96 overflow-y-auto">
            <?php if (empty($kelompok_list)): ?>
            <div class="text-center py-8">
                <p class="text-gray-500 italic">Belum ada kelompok</p>
            </div>
            <?php else: ?>
                <?php foreach ($kelompok_list as $index => $kelompok): 
                    $color = $color_options[$index % count($color_options)];
                ?>
                <div class="border-2 <?php echo $color['border']; ?> rounded-xl p-4 hover:shadow-lg transition">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <h4 class="font-bold text-gray-800 text-lg"><?php echo htmlspecialchars($kelompok['nama_kelompok']); ?></h4>
                            <p class="text-sm text-gray-600"><?php echo $kelompok['jumlah_anggota']; ?> Anggota</p>
                        </div>
                        <div class="flex space-x-2">
                            <button onclick="openAssignAnggota(<?php echo $kelompok['id']; ?>, '<?php echo htmlspecialchars($kelompok['nama_kelompok'], ENT_QUOTES); ?>')"
class="px-3 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg transition text-sm whitespace-nowrap">
👥 Atur
</button>
<button onclick="openEditKelompok(<?php echo $kelompok['id']; ?>, '<?php echo htmlspecialchars($kelompok['nama_kelompok'], ENT_QUOTES); ?>')" 
                                     class="px-3 py-2 bg-yellow-500 hover:bg-yellow-600 text-white rounded-lg transition text-sm">
✏️
</button>
<button onclick="confirmDeleteKelompok(<?php echo $kelompok['id']; ?>, '<?php echo htmlspecialchars($kelompok['nama_kelompok'], ENT_QUOTES); ?>')" 
                                     class="px-3 py-2 bg-red-500 hover:bg-red-600 text-white rounded-lg transition text-sm">
🗑️
</button>
</div>
</div>
                    <?php if (!empty($kelompok['members'])): ?>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <?php foreach ($kelompok['members'] as $member): ?>
                        <span class="px-3 py-1 <?php echo $color['light']; ?> <?php echo $color['text']; ?> rounded-full text-xs font-semibold">
                            <?php echo htmlspecialchars($member['nama']); ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p class="text-xs text-gray-500 italic mt-3">Belum ada anggota</p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Info Box -->
    <div class="bg-gradient-to-r from-blue-50 to-cyan-50 border-l-4 border-blue-500 p-6 rounded-xl shadow-md mt-8">
        <h3 class="font-bold text-blue-800 mb-3 text-lg flex items-center">
            <span class="mr-2">💡</span> Panduan Penggunaan
        </h3>
        <ul class="list-disc list-inside text-sm text-blue-700 space-y-2">
            <li><strong>Tambah Kelompok:</strong> Klik tombol "+ Tambah" di bagian Kelola Kelompok</li>
            <li><strong>Atur Anggota:</strong> Klik tombol "👥 Atur" untuk menambah/mengurangi anggota kelompok</li>
            <li><strong>Edit/Hapus Kelompok:</strong> Gunakan tombol ✏️ untuk edit dan 🗑️ untuk hapus</li>
            <li><strong>Kelola Santri:</strong> Gunakan halaman "Kelola" di menu utama untuk menambah/edit/hapus santri</li>
            <li><strong>Lihat Jadwal:</strong> Kembali ke tab "Lihat Jadwal" untuk melihat rotasi otomatis</li>
        </ul>
    </div>

    <?php endif; ?>

    <!-- Footer -->
    <div class="text-center py-4 sm:py-6">
        <p class="text-xs sm:text-sm text-gray-500">
            © 2025 Jadwal Piket Qodr • Developed by Humam Iskandar
        </p>
    </div>
</div>

<!-- MODALS -->

<!-- Modal Tambah Kelompok -->
<div id="modalTambahKelompok" class="modal">
    <div class="modal-content">
        <div class="bg-gradient-to-r from-orange-500 to-red-600 p-6 text-white rounded-t-3xl">
            <span class="close" onclick="closeModal('modalTambahKelompok')">&times;</span>
            <h2 class="text-2xl font-bold flex items-center">
                <span class="text-3xl mr-3">👥</span>
                Tambah Kelompok Baru
            </h2>
        </div>
        <form method="POST" action="jadwal_masak.php?tab=kelola&bulan=<?php echo $selected_month; ?>" class="p-6" onsubmit="return preventDoubleSubmit(this)">
            <input type="hidden" name="form_token" value="<?php echo $_SESSION['form_token']; ?>">
            <input type="hidden" name="tambah_kelompok" value="1">
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2">Nama Kelompok</label>
                <input type="text" name="nama_kelompok" required placeholder="Contoh: Kelompok A"
                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent">
            </div>
            <div class="bg-orange-50 border-l-4 border-orange-500 p-4 rounded-lg mb-4">
                <p class="text-sm text-orange-700">
                    Setelah membuat kelompok, gunakan tombol <strong>"👥 Atur"</strong> untuk menambahkan anggota
                </p>
            </div>
            <div class="flex space-x-3">
                <button type="submit" 
                        class="submit-btn flex-1 px-6 py-3 bg-gradient-to-r from-orange-500 to-red-600 hover:from-orange-600 hover:to-red-700 text-white font-semibold rounded-xl transition shadow-lg">
                    Tambah Kelompok
                </button>
                <button type="button" onclick="closeModal('modalTambahKelompok')" 
                        class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold rounded-xl transition">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Kelompok -->
<div id="modalEditKelompok" class="modal">
    <div class="modal-content">
        <div class="bg-gradient-to-r from-yellow-500 to-yellow-600 p-6 text-white rounded-t-3xl">
            <span class="close" onclick="closeModal('modalEditKelompok')">&times;</span>
            <h2 class="text-2xl font-bold flex items-center">
                <span class="text-3xl mr-3">✏️</span>
                Edit Nama Kelompok
            </h2>
        </div>
        <form method="POST" action="jadwal_masak.php?tab=kelola&bulan=<?php echo $selected_month; ?>" class="p-6">
            <input type="hidden" name="kelompok_id" id="edit_kelompok_id">
            <input type="hidden" name="edit_kelompok" value="1">
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2">Nama Kelompok</label>
                <input type="text" name="nama_kelompok" id="edit_kelompok_nama" required 
                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:border-transparent">
            </div>
            <div class="flex space-x-3">
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-yellow-500 to-yellow-600 hover:from-yellow-600 hover:to-yellow-700 text-white font-semibold rounded-xl transition shadow-lg">
                    Simpan Perubahan
                </button>
                <button type="button" onclick="closeModal('modalEditKelompok')" 
                        class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold rounded-xl transition">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Assign Anggota -->
<div id="modalAssignAnggota" class="modal">
    <div class="modal-content">
        <div class="bg-gradient-to-r from-green-500 to-green-600 p-6 text-white rounded-t-3xl">
            <span class="close" onclick="closeModal('modalAssignAnggota')">&times;</span>
            <h2 class="text-2xl font-bold flex items-center">
                <span class="text-3xl mr-3">👥</span>
                Atur Anggota Kelompok
            </h2>
            <p class="text-sm opacity-90 mt-2" id="assign_kelompok_name"></p>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="kelompok_id" id="assign_kelompok_id">
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-3">Pilih Anggota:</label>
                <div class="bg-gray-50 rounded-xl p-4 max-h-96 overflow-y-auto space-y-2" id="anggota-list">
                    <?php foreach ($all_santri as $santri): ?>
                    <div class="checkbox-item flex items-center p-3 rounded-lg cursor-pointer hover:bg-gray-100">
                        <input type="checkbox" name="user_ids[]" value="<?php echo $santri['id']; ?>" 
                               id="santri_<?php echo $santri['id']; ?>" 
                               class="w-5 h-5 text-green-600 rounded focus:ring-green-500 cursor-pointer anggota-checkbox">
                        <label for="santri_<?php echo $santri['id']; ?>" class="ml-3 flex items-center flex-1 cursor-pointer">
                            <div class="w-8 h-8 rounded-full <?php echo $santri['jenis_user'] == 'pengurus' ? 'bg-gradient-to-br from-yellow-400 to-orange-500' : 'bg-gradient-to-br from-blue-400 to-purple-500'; ?> flex items-center justify-center text-white font-bold text-sm mr-3">
                                <?php echo substr($santri['nama'], 0, 1); ?>
                            </div>
                            <span class="text-sm text-gray-700"><?php echo htmlspecialchars($santri['nama']); ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="bg-green-50 border-l-4 border-green-500 p-4 rounded-lg mb-4">
                <p class="text-sm text-green-700">
                    <strong>Tips:</strong> Centang santri yang ingin menjadi anggota kelompok ini. Anggota lama yang tidak dicentang akan dihapus.
                </p>
            </div>
            <div class="flex space-x-3">
                <button type="submit" name="assign_anggota" 
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-green-500 to-green-600 hover:from-green-600 hover:to-green-700 text-white font-semibold rounded-xl transition shadow-lg">
                    Simpan Anggota
                </button>
                <button type="button" onclick="closeModal('modalAssignAnggota')" 
                        class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold rounded-xl transition">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Form Hidden untuk Delete -->
<form id="formDeleteKelompok" method="POST" action="jadwal_masak.php?tab=kelola&bulan=<?php echo $selected_month; ?>" style="display: none;">
    <input type="hidden" name="kelompok_id" id="delete_kelompok_id">
    <input type="hidden" name="hapus_kelompok" value="1">
</form>

<script>
    let selectedUserId = null;
    let currentFocus = -1;
    
    // Get current kelompok members data
    const kelompokMembers = <?php echo json_encode(array_map(function($k) {
        return [
            'id' => $k['id'],
            'members' => array_column($k['members'], 'id')
        ];
    }, $kelompok_list)); ?>;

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

            this.searchInput.addEventListener('keydown', (e) => this.handleKeyboard(e));

            document.addEventListener('click', (e) => {
                if (!e.target.closest('.search-input-wrapper')) {
                    this.hideDropdown();
                }
            });

            this.dropdown.addEventListener('click', (e) => {
                if (e.target.closest('.user-option')) {
                    const option = e.target.closest('.user-option');
                    this.selectUser(option.dataset.userId, option.dataset.userName);
                    this.hideDropdown();
                }
            });
        }

        handleKeyboard(e) {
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

            let pengurusVisible = false;
            let santriVisible = false;

            items.forEach(item => {
                const name = item.dataset.userName.toLowerCase();
                
                if (name.includes(lowerQuery)) {
                    item.classList.remove('hidden-item');
                    
                    // Check which section this belongs to
                    let currentElement = item.previousElementSibling;
                    while (currentElement) {
                        if (currentElement.classList.contains('dropdown-category-header')) {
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
            this.highlightUser(userId, userName);
        }

        highlightUser(userId, userName) {
            selectedUserId = userId;
            
            // Remove previous highlights
            document.querySelectorAll('.highlight-user').forEach(el => {
                el.classList.remove('highlight-user');
            });
            
            // Add highlights to matching user (skip dropdown items)
            document.querySelectorAll(`[data-user-id="${userId}"]`).forEach(el => {
                if (!el.classList.contains('user-option') && !el.classList.contains('dropdown-category-header')) {
                    el.classList.add('highlight-user');
                }
            });
            
            this.filterStatus.textContent = `✓ Menampilkan jadwal untuk: ${userName}`;
            
            const firstHighlight = document.querySelector('.highlight-user');
            if (firstHighlight) {
                setTimeout(() => {
                    firstHighlight.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 100);
            }
        }

        clearSearch() {
            this.searchInput.value = '';
            this.filterStatus.textContent = '';
            
            document.querySelectorAll('.highlight-user').forEach(el => {
                el.classList.remove('highlight-user');
            });
            
            this.dropdown.querySelectorAll('.user-option').forEach(item => {
                item.classList.remove('hidden-item');
            });
            
            this.dropdown.querySelectorAll('.dropdown-category-header').forEach(header => {
                header.style.display = 'block';
            });
            
            this.hideDropdown();
            selectedUserId = null;
            currentFocus = -1;
        }
    }

    const searchUsers = new SearchUsers();
    
    function clearSearchAndHighlight() {
        searchUsers.clearSearch();
    }

    // Prevent double form submission
    let formSubmitting = false;
    function preventDoubleSubmit(form) {
        if (formSubmitting) {
            return false;
        }
        
        formSubmitting = true;
        
        const submitBtn = form.querySelector('.submit-btn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('data-original-text', submitBtn.textContent);
            submitBtn.innerHTML = '⏳ Memproses...';
        }
        
        setTimeout(() => {
            formSubmitting = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                const originalText = submitBtn.getAttribute('data-original-text');
                if (originalText) {
                    submitBtn.innerHTML = originalText;
                }
            }
        }, 5000);
        
        return true;
    }

    // Modal Functions
    function openModal(modalId) {
        document.getElementById(modalId).style.display = 'block';
        document.body.style.overflow = 'hidden';
    }

    function closeModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
        document.body.style.overflow = 'auto';
        
        const modal = document.getElementById(modalId);
        const form = modal.querySelector('form');
        if (form) {
            form.reset();
            const submitBtn = form.querySelector('.submit-btn');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = submitBtn.getAttribute('data-original-text') || submitBtn.innerHTML;
            }
        }
        
        formSubmitting = false;
    }

    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    }

    // Edit Kelompok
    function openEditKelompok(kelompokId, namaKelompok) {
        document.getElementById('edit_kelompok_id').value = kelompokId;
        document.getElementById('edit_kelompok_nama').value = namaKelompok;
        openModal('modalEditKelompok');
    }

    // Delete Kelompok
    function confirmDeleteKelompok(kelompokId, namaKelompok) {
        if (confirm(`Apakah Anda yakin ingin menghapus kelompok "${namaKelompok}"?\n\nSemua anggota akan dihapus dari kelompok ini.`)) {
            document.getElementById('delete_kelompok_id').value = kelompokId;
            document.getElementById('formDeleteKelompok').submit();
        }
    }

    // Assign Anggota
    function openAssignAnggota(kelompokId, namaKelompok) {
        document.getElementById('assign_kelompok_id').value = kelompokId;
        document.getElementById('assign_kelompok_name').textContent = namaKelompok;
        
        document.querySelectorAll('.anggota-checkbox').forEach(checkbox => {
            checkbox.checked = false;
        });
        
        const kelompok = kelompokMembers.find(k => k.id == kelompokId);
        if (kelompok && kelompok.members) {
            kelompok.members.forEach(userId => {
                const checkbox = document.getElementById('santri_' + userId);
                if (checkbox) {
                    checkbox.checked = true;
                }
            });
        }
        
        openModal('modalAssignAnggota');
    }

    // ESC key to close modal
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (modal.style.display === 'block') {
                    closeModal(modal.id);
                }
            });
        }
    });

    // Auto-close alerts
    setTimeout(function() {
        const alerts = document.querySelectorAll('.border-l-4');
        alerts.forEach(alert => {
            if (alert.textContent.includes('berhasil') || alert.textContent.includes('Gagal')) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            }
        });
    }, 5000);

    // Scroll handling + close dropdown
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    window.addEventListener('scroll', debounce(() => {
        const scrollPosition = window.scrollY;
        const nav = document.querySelector('nav');
        
        if (scrollPosition > 100) {
            nav?.classList.add('shadow-2xl');
        } else {
            nav?.classList.remove('shadow-2xl');
        }
        
        // Close dropdown when scrolling
        searchUsers.hideDropdown();
    }, 10));

    // Lazy loading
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

    // Mobile menu scroll
    if (window.innerWidth < 768) {
        const navScroll = document.querySelector('.nav-scroll');
        if (navScroll) {
            const activeLink = navScroll.querySelector('.active');
            if (activeLink) {
                setTimeout(() => {
                    activeLink.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
                }, 100);
            }
        }
    }

    // Touch interactions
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

    console.log('✅ Jadwal Masak loaded successfully!');
</script>