<?php
require_once 'config.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('index.php');
}

$success = '';
$error = '';
$info = '';

// Handle tambah user
if (isset($_POST['tambah_user'])) {
    $nama = clean_input($_POST['nama']);
    $jenis_user = clean_input($_POST['jenis_user']);
    
    $query = "INSERT INTO users (nama, jenis_user, role) VALUES ('$nama', '$jenis_user', 'publik')";
    if (mysqli_query($conn, $query)) {
        $success = "User berhasil ditambahkan!";
    } else {
        $error = "Gagal menambahkan user!";
    }
}

// Handle hapus user dengan CASCADE DELETE
if (isset($_GET['hapus_user'])) {
    $id = clean_input($_GET['hapus_user']);
    
    // Get user info
    $get_user = mysqli_query($conn, "SELECT nama FROM users WHERE id = '$id' AND role = 'publik'");
    $user_data = mysqli_fetch_assoc($get_user);
    
    if ($user_data) {
        // Start transaction
        mysqli_begin_transaction($conn);
        
        try {
            // 1. Hapus dari anggota_kelompok_masak
            $delete_anggota_masak = "DELETE FROM anggota_kelompok_masak WHERE user_id = '$id'";
            mysqli_query($conn, $delete_anggota_masak);
            
            // 2. Hapus dari jadwal_kebersihan
            $delete_jadwal_kebersihan = "DELETE FROM jadwal_kebersihan WHERE user_id = '$id'";
            mysqli_query($conn, $delete_jadwal_kebersihan);
            
            // 3. Hapus dari jadwal_laundry
            $delete_jadwal_laundry = "DELETE FROM jadwal_laundry WHERE user_id = '$id'";
            mysqli_query($conn, $delete_jadwal_laundry);
            
            // 4. Hapus dari jadwal_adzan
            $delete_jadwal_adzan = "DELETE FROM jadwal_adzan WHERE user_id = '$id'";
            mysqli_query($conn, $delete_jadwal_adzan);
            
            // 5. Hapus dari jadwal_imam
            $delete_jadwal_imam = "DELETE FROM jadwal_imam WHERE user_id = '$id'";
            mysqli_query($conn, $delete_jadwal_imam);
            
            // 6. Hapus dari jadwal_khutbah
            $delete_jadwal_khutbah = "DELETE FROM jadwal_khutbah WHERE user_id = '$id'";
            mysqli_query($conn, $delete_jadwal_khutbah);
            
            // 7. Terakhir, hapus user
            $delete_user = "DELETE FROM users WHERE id = '$id' AND role = 'publik'";
            mysqli_query($conn, $delete_user);
            
            // Commit transaction
            mysqli_commit($conn);
            
            $success = "✓ User '" . $user_data['nama'] . "' dan semua jadwal terkait berhasil dihapus!";
            
        } catch (Exception $e) {
            // Rollback jika ada error
            mysqli_rollback($conn);
            $error = "❌ Gagal menghapus user: " . $e->getMessage();
        }
    } else {
        $error = "User tidak ditemukan atau bukan user publik!";
    }
}

// Handle tambah bagian kebersihan
if (isset($_POST['tambah_bagian'])) {
    $nama_bagian = clean_input($_POST['nama_bagian']);
    $urutan = clean_input($_POST['urutan']);
    
    $query = "INSERT INTO bagian_kebersihan (nama_bagian, urutan) VALUES ('$nama_bagian', '$urutan')";
    if (mysqli_query($conn, $query)) {
        $success = "Bagian kebersihan berhasil ditambahkan!";
    } else {
        $error = "Gagal menambahkan bagian kebersihan!";
    }
}

// Handle CEK bagian (tidak menghapus, hanya informasi)
if (isset($_GET['cek_bagian'])) {
    $id = clean_input($_GET['cek_bagian']);
    
    // Get nama bagian
    $get_nama = mysqli_query($conn, "SELECT nama_bagian FROM bagian_kebersihan WHERE id = '$id'");
    $data_bagian = mysqli_fetch_assoc($get_nama);
    
    if ($data_bagian) {
        // Cek penggunaan
        $check_query = "SELECT COUNT(*) as total FROM jadwal_kebersihan WHERE bagian_id = '$id'";
        $check_result = mysqli_query($conn, $check_query);
        $check_data = mysqli_fetch_assoc($check_result);
        
        $info = "📊 Informasi Bagian '" . $data_bagian['nama_bagian'] . "':<br>" .
                "• Digunakan di <strong>" . $check_data['total'] . " jadwal</strong><br>" .
                "• Bagian ini <strong>TIDAK DAPAT</strong> dihapus secara normal<br>" .
                "• Gunakan tombol <strong>'Hapus Paksa'</strong> jika Anda yakin ingin menghapus bagian beserta semua jadwalnya";
    } else {
        $error = "Bagian tidak ditemukan!";
    }
}

// Handle HAPUS PAKSA bagian (cascade delete)
if (isset($_GET['hapus_paksa_bagian'])) {
    $id = clean_input($_GET['hapus_paksa_bagian']);
    
    // Get nama bagian
    $get_nama = mysqli_query($conn, "SELECT nama_bagian FROM bagian_kebersihan WHERE id = '$id'");
    $data_bagian = mysqli_fetch_assoc($get_nama);
    
    if ($data_bagian) {
        // Hitung jumlah jadwal terkait
        $check_query = "SELECT COUNT(*) as total FROM jadwal_kebersihan WHERE bagian_id = '$id'";
        $check_result = mysqli_query($conn, $check_query);
        $check_data = mysqli_fetch_assoc($check_result);
        
        // Hapus jadwal terkait terlebih dahulu
        if ($check_data['total'] > 0) {
            $delete_jadwal = "DELETE FROM jadwal_kebersihan WHERE bagian_id = '$id'";
            mysqli_query($conn, $delete_jadwal);
        }
        
        // Kemudian hapus bagian
        $query = "DELETE FROM bagian_kebersihan WHERE id = '$id'";
        if (mysqli_query($conn, $query)) {
            if ($check_data['total'] > 0) {
                $success = "⚠️ Bagian '" . $data_bagian['nama_bagian'] . "' dan " . $check_data['total'] . " jadwal terkait berhasil dihapus!";
            } else {
                $success = "Bagian '" . $data_bagian['nama_bagian'] . "' berhasil dihapus!";
            }
        } else {
            $error = "Gagal menghapus bagian kebersihan!";
        }
    } else {
        $error = "Bagian tidak ditemukan!";
    }
}

// Handle HAPUS NORMAL bagian (hanya jika tidak digunakan)
if (isset($_GET['hapus_bagian'])) {
    $id = clean_input($_GET['hapus_bagian']);
    
    // Get nama bagian
    $get_nama = mysqli_query($conn, "SELECT nama_bagian FROM bagian_kebersihan WHERE id = '$id'");
    $data_bagian = mysqli_fetch_assoc($get_nama);
    
    if ($data_bagian) {
        // Cek apakah bagian masih digunakan di jadwal
        $check_query = "SELECT COUNT(*) as total FROM jadwal_kebersihan WHERE bagian_id = '$id'";
        $check_result = mysqli_query($conn, $check_query);
        $check_data = mysqli_fetch_assoc($check_result);
        
        if ($check_data['total'] > 0) {
            $error = "❌ Tidak dapat menghapus bagian '" . $data_bagian['nama_bagian'] . "'! Masih ada " . $check_data['total'] . " jadwal yang menggunakan bagian ini. Gunakan tombol 'Cek' untuk info lebih detail atau 'Hapus Paksa' untuk menghapus semuanya.";
        } else {
            $query = "DELETE FROM bagian_kebersihan WHERE id = '$id'";
            if (mysqli_query($conn, $query)) {
                $success = "Bagian '" . $data_bagian['nama_bagian'] . "' berhasil dihapus!";
            } else {
                $error = "Gagal menghapus bagian kebersihan!";
            }
        }
    } else {
        $error = "Bagian tidak ditemukan!";
    }
}

// Get data
$query_users = "SELECT * FROM users WHERE role = 'publik' ORDER BY jenis_user, nama";
$result_users = mysqli_query($conn, $query_users);

// Get bagian dengan info penggunaan
$query_bagian = "SELECT b.*, 
                 (SELECT COUNT(*) FROM jadwal_kebersihan WHERE bagian_id = b.id) as jumlah_jadwal 
                 FROM bagian_kebersihan b 
                 ORDER BY urutan";
$result_bagian = mysqli_query($conn, $query_bagian);

$count_santri = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE jenis_user = 'santri'"));
$count_pengurus = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE jenis_user = 'pengurus' AND role = 'publik'"));
$count_bagian = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM bagian_kebersihan"));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Data - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        body {
            font-family: 'Inter', sans-serif;
        }
        
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .card-hover {
            transition: all 0.3s ease;
        }
        
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card {
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15);
        }

        .btn-danger-pulse {
            animation: pulse-red 2s infinite;
        }

        @keyframes pulse-red {
            0%, 100% {
                box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7);
            }
            50% {
                box-shadow: 0 0 0 10px rgba(239, 68, 68, 0);
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Navigation -->
    <nav class="glass-effect sticky top-0 z-50 shadow-lg">
        <div class="container mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-10 h-10 rounded-full gradient-bg flex items-center justify-center text-white font-bold text-xl">
                        ⚙️
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
                            Kelola Data
                        </h1>
                        <p class="text-xs text-gray-600">Panel Administrasi</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right">
                        <p class="text-sm font-semibold text-gray-800"><?php echo $_SESSION['nama']; ?></p>
                        <span class="bg-gradient-to-r from-green-500 to-emerald-500 text-white text-xs px-3 py-1 rounded-full">
                            👑 Admin
                        </span>
                    </div>
                    <a href="index.php" class="px-4 py-2 bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 text-white font-semibold rounded-lg transition shadow-md hover:shadow-lg">
                        ← Dashboard
                    </a>
                    <a href="logout.php" class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white font-semibold rounded-lg transition shadow-md hover:shadow-lg">
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container mx-auto px-6 py-8">
        <?php if ($success): ?>
        <div class="bg-gradient-to-r from-green-50 to-emerald-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-xl shadow-md">
            <p class="font-semibold">✓ <?php echo $success; ?></p>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="bg-gradient-to-r from-red-50 to-pink-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-xl shadow-md">
            <p class="font-semibold">✗ <?php echo $error; ?></p>
        </div>
        <?php endif; ?>

        <?php if ($info): ?>
        <div class="bg-gradient-to-r from-blue-50 to-cyan-50 border-l-4 border-blue-500 text-blue-700 p-4 mb-6 rounded-xl shadow-md">
            <p class="font-semibold"><?php echo $info; ?></p>
        </div>
        <?php endif; ?>

        <!-- Header Banner -->
        <div class="bg-gradient-to-r from-purple-600 to-pink-600 rounded-2xl shadow-2xl p-8 mb-8 text-white relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-white opacity-10 rounded-full -mr-32 -mt-32"></div>
            <div class="absolute bottom-0 left-0 w-48 h-48 bg-white opacity-10 rounded-full -ml-24 -mb-24"></div>
            <div class="relative z-10">
                <h2 class="text-4xl font-bold mb-2">⚙️ Panel Administrasi</h2>
                <p class="text-xl opacity-90">Kelola User dan Bagian Kebersihan</p>
            </div>
        </div>

        <!-- Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="stat-card bg-white rounded-2xl shadow-lg p-6 border-t-4 border-purple-500">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center text-white text-2xl shadow-lg">
                        👥
                    </div>
                </div>
                <h3 class="text-gray-600 text-sm font-semibold mb-1">Total User</h3>
                <p class="text-4xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
                    <?php echo $count_santri + $count_pengurus; ?>
                </p>
            </div>
            
            <div class="stat-card bg-white rounded-2xl shadow-lg p-6 border-t-4 border-blue-500">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-cyan-500 flex items-center justify-center text-white text-2xl shadow-lg">
                        🎓
                    </div>
                </div>
                <h3 class="text-gray-600 text-sm font-semibold mb-1">Santri</h3>
                <p class="text-4xl font-bold text-blue-600"><?php echo $count_santri; ?></p>
            </div>
            
            <div class="stat-card bg-white rounded-2xl shadow-lg p-6 border-t-4 border-green-500">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center text-white text-2xl shadow-lg">
                        👨‍💼
                    </div>
                </div>
                <h3 class="text-gray-600 text-sm font-semibold mb-1">Pengurus</h3>
                <p class="text-4xl font-bold text-green-600"><?php echo $count_pengurus; ?></p>
            </div>

            <div class="stat-card bg-white rounded-2xl shadow-lg p-6 border-t-4 border-orange-500">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-500 to-red-500 flex items-center justify-center text-white text-2xl shadow-lg">
                        🧹
                    </div>
                </div>
                <h3 class="text-gray-600 text-sm font-semibold mb-1">Bagian</h3>
                <p class="text-4xl font-bold text-orange-600"><?php echo $count_bagian; ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Kelola User -->
            <div class="bg-white rounded-2xl shadow-lg p-6 card-hover">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center text-white text-2xl shadow-lg mr-4">
                        👥
                    </div>
                    <h2 class="text-2xl font-bold text-gray-800">Kelola User</h2>
                </div>
                
                <!-- Form Tambah User -->
                <form method="POST" class="mb-6 p-5 bg-gradient-to-br from-purple-50 to-pink-50 rounded-xl border-2 border-purple-200">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                        <span class="w-8 h-8 bg-purple-200 rounded-lg flex items-center justify-center mr-2 text-lg">
                            ➕
                        </span>
                        Tambah User Baru
                    </h3>
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Nama</label>
                        <input 
                            type="text" 
                            name="nama" 
                            required
                            class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                            placeholder="Masukkan nama lengkap"
                        >
                    </div>
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Jenis User</label>
                        <select 
                            name="jenis_user" 
                            required
                            class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                        >
                            <option value="santri">🎓 Santri</option>
                            <option value="pengurus">👨‍💼 Pengurus</option>
                        </select>
                    </div>
                    <button 
                        type="submit" 
                        name="tambah_user"
                        class="w-full bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 text-white font-bold py-3 rounded-xl transition shadow-lg hover:shadow-xl"
                    >
                        ➕ Tambah User
                    </button>
                </form>

                <!-- List User -->
                <div class="space-y-2">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                        <span class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mr-2 text-lg">
                            📋
                        </span>
                        Daftar User (<?php echo $count_santri + $count_pengurus; ?>)
                    </h3>
                    <div class="max-h-96 overflow-y-auto space-y-2 pr-2">
                        <?php 
                        mysqli_data_seek($result_users, 0);
                        $current_type = '';
                        while ($user = mysqli_fetch_assoc($result_users)): 
                            if ($current_type != $user['jenis_user']) {
                                $current_type = $user['jenis_user'];
                                $icon = $current_type == 'pengurus' ? '👨‍💼' : '🎓';
                                $color = $current_type == 'pengurus' ? 'from-green-100 to-emerald-100' : 'from-blue-100 to-cyan-100';
                                echo '<div class="mt-4 mb-2 pt-4 border-t-2 border-gray-200"><h4 class="font-bold text-gray-700 uppercase text-sm bg-gradient-to-r ' . $color . ' px-3 py-2 rounded-lg inline-flex items-center">' . $icon . ' <span class="ml-2">' . ucfirst($current_type) . '</span></h4></div>';
                            }
                        ?>
                        <div class="flex items-center justify-between p-4 bg-gradient-to-r from-gray-50 to-gray-100 rounded-xl hover:from-purple-50 hover:to-pink-50 transition border-2 border-transparent hover:border-purple-200">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 rounded-full <?php echo $user['jenis_user'] == 'pengurus' ? 'bg-gradient-to-br from-green-400 to-emerald-500' : 'bg-gradient-to-br from-blue-400 to-cyan-500'; ?> flex items-center justify-center text-white font-bold shadow-md">
                                    <?php echo substr($user['nama'], 0, 1); ?>
                                </div>
                                <div>
                                    <p class="font-bold text-gray-800"><?php echo $user['nama']; ?></p>
                                    <p class="text-xs text-gray-600"><?php echo ucfirst($user['jenis_user']); ?></p>
                                </div>
                            </div>
                            <a 
                                href="?hapus_user=<?php echo $user['id']; ?>" 
                                onclick="return confirm('⚠️ PERINGATAN!\n\nMenghapus user <?php echo $user['nama']; ?> akan juga menghapus:\n• Semua jadwal kebersihan\n• Semua jadwal laundry\n• Semua jadwal masak\n• Semua jadwal adzan/imam/khutbah\n\nData yang dihapus TIDAK DAPAT dikembalikan!\n\nApakah Anda YAKIN?')"
                                class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white text-sm font-bold rounded-lg transition shadow-md hover:shadow-lg"
                            >
                                🗑️ Hapus
                            </a>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>

            <!-- Kelola Bagian Kebersihan -->
            <div class="bg-white rounded-2xl shadow-lg p-6 card-hover">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-500 to-red-500 flex items-center justify-center text-white text-2xl shadow-lg mr-4">
                        🧹
                    </div>
                    <h2 class="text-2xl font-bold text-gray-800">Kelola Bagian Kebersihan</h2>
                </div>
                
                <!-- Form Tambah Bagian -->
                <form method="POST" class="mb-6 p-5 bg-gradient-to-br from-orange-50 to-red-50 rounded-xl border-2 border-orange-200">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                        <span class="w-8 h-8 bg-orange-200 rounded-lg flex items-center justify-center mr-2 text-lg">
                            ➕
                        </span>
                        Tambah Bagian Baru
                    </h3>
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Nama Bagian</label>
                        <input 
                            type="text" 
                            name="nama_bagian" 
                            required
                            class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition"
                            placeholder="Contoh: Living Room, Kitchen"
                        >
                    </div>
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-semibold mb-2">Urutan</label>
                        <input 
                            type="number" 
                            name="urutan" 
                            required
                            class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition"
                            placeholder="1, 2, 3, ..."
                        >
                    </div>
                    <button 
                        type="submit" 
                        name="tambah_bagian"
                        class="w-full bg-gradient-to-r from-orange-600 to-red-600 hover:from-orange-700 hover:to-red-700 text-white font-bold py-3 rounded-xl transition shadow-lg hover:shadow-xl"
                    >
                        ➕ Tambah Bagian
                    </button>
                </form>

                <!-- List Bagian dengan 3 Opsi Tombol -->
                <div class="space-y-2">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                        <span class="w-8 h-8 bg-orange-100 rounded-lg flex items-center justify-center mr-2 text-lg">
                            📋
                        </span>
                        Daftar Bagian (<?php echo $count_bagian; ?>)
                    </h3>
                    <div class="max-h-96 overflow-y-auto space-y-3 pr-2">
                        <?php while ($bagian = mysqli_fetch_assoc($result_bagian)): ?>
                        <div class="p-4 bg-gradient-to-r from-gray-50 to-gray-100 rounded-xl hover:from-orange-50 hover:to-red-50 transition border-2 border-transparent hover:border-orange-200">
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center space-x-3">
                                    <div class="w-10 h-10 rounded-full bg-gradient-to-br from-orange-400 to-red-500 flex items-center justify-center text-white font-bold shadow-md">
                                        <?php echo $bagian['urutan']; ?>
                                    </div>
                                    <div>
                                        <p class="font-bold text-gray-800"><?php echo $bagian['nama_bagian']; ?></p>
                                        <p class="text-xs text-gray-600">Urutan: <?php echo $bagian['urutan']; ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Info penggunaan & Tombol aksi -->
                            <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-200">
                                <?php if ($bagian['jumlah_jadwal'] > 0): ?>
                                    <!-- SKENARIO 1: Bagian masih digunakan -->
                                    <div class="text-xs">
                                        <span class="bg-red-100 text-red-700 px-2 py-1 rounded-lg font-semibold">
                                            ⚠️ Digunakan di <?php echo $bagian['jumlah_jadwal']; ?> jadwal
                                        </span>
                                    </div>
                                    <div class="flex space-x-2">
                                        <!-- Tombol CEK -->
                                        <a 
                                            href="?cek_bagian=<?php echo $bagian['id']; ?>" 
                                            class="px-3 py-2 bg-yellow-500 hover:bg-yellow-600 text-white text-xs font-bold rounded-lg transition shadow-md hover:shadow-lg"
                                            title="Lihat informasi detail tanpa menghapus"
                                        >
                                            ⚠️ Cek
                                        </a>
                                        <!-- Tombol HAPUS PAKSA -->
                                        <a 
                                            href="?hapus_paksa_bagian=<?php echo $bagian['id']; ?>" 
                                            onclick="return confirm('⚠️ PERINGATAN KERAS! ⚠️\n\nAnda akan menghapus:\n• Bagian: <?php echo $bagian['nama_bagian']; ?>\n• SEMUA <?php echo $bagian['jumlah_jadwal']; ?> jadwal yang menggunakan bagian ini\n\nData yang dihapus TIDAK DAPAT dikembalikan!\n\nApakah Anda YAKIN untuk melanjutkan?')"
                                            class="px-3 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-lg transition shadow-md hover:shadow-lg btn-danger-pulse"
                                            title="Hapus bagian DAN semua jadwal terkait"
                                        >
                                            🗑️ Hapus Paksa
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <!-- SKENARIO 2: Bagian tidak digunakan -->
                                    <div class="text-xs">
                                        <span class="bg-green-100 text-green-700 px-2 py-1 rounded-lg font-semibold">
                                            ✓ Tidak digunakan
                                        </span>
                                    </div>
                                    <div class="flex space-x-2">
                                        <!-- Tombol HAPUS NORMAL -->
                                        <a 
                                            href="?hapus_bagian=<?php echo $bagian['id']; ?>" 
                                            onclick="return confirm('Yakin ingin menghapus bagian <?php echo $bagian['nama_bagian']; ?>?\n\nBagian ini tidak digunakan di jadwal manapun, aman untuk dihapus.')"
                                            class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white text-sm font-bold rounded-lg transition shadow-md hover:shadow-lg"
                                            title="Hapus bagian (aman, tidak ada jadwal terkait)"
                                        >
                                            🗑️ Hapus
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Info Note dengan Penjelasan 3 Opsi -->
        <div class="mt-8 bg-gradient-to-r from-blue-50 to-cyan-50 border-l-4 border-blue-500 p-6 rounded-xl shadow-md">
            <h3 class="font-bold text-blue-800 mb-3 text-lg flex items-center">
                <span class="mr-2">ℹ️</span>
                Catatan Penting
            </h3>
            <div class="space-y-2">
                <ul class="list-disc list-inside text-sm text-blue-700 space-y-2">
                    <li><strong>Pengurus:</strong> Hanya akan muncul di jadwal Adzan, Imam, dan Khutbah Jumat</li>
                    <li><strong>Santri:</strong> Akan muncul di semua jadwal termasuk Kebersihan, Laundry, dan Masak</li>
                    <li><strong>Urutan Bagian:</strong> Pastikan urutan bagian kebersihan sesuai dengan kebutuhan rotasi</li>
                    <li><strong>Backup:</strong> Disarankan untuk backup data secara berkala</li>
                    <li><strong class="text-red-600">⚠️ Penghapusan User:</strong> Menghapus user akan otomatis menghapus SEMUA jadwal yang terkait dengan user tersebut</li>
                </ul>
            </div>
        </div>

        <!-- Penjelasan 3 Opsi Penghapusan -->
        <div class="mt-8 bg-gradient-to-r from-orange-50 to-red-50 border-l-4 border-orange-500 p-6 rounded-xl shadow-md">
            <h3 class="font-bold text-orange-800 mb-3 text-lg flex items-center">
                <span class="mr-2">🔒</span>
                Sistem 3 Opsi Penghapusan Bagian
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                <!-- Opsi 1: Cek -->
                <div class="bg-white p-4 rounded-xl border-2 border-yellow-300">
                    <div class="flex items-center mb-2">
                        <span class="w-8 h-8 bg-yellow-500 rounded-lg flex items-center justify-center text-white font-bold mr-2">
                            ⚠️
                        </span>
                        <h4 class="font-bold text-gray-800">Tombol CEK</h4>
                    </div>
                    <p class="text-xs text-gray-600 mb-2">
                        <strong>Kapan muncul:</strong> Jika bagian masih digunakan di jadwal
                    </p>
                    <p class="text-xs text-gray-600">
                        <strong>Fungsi:</strong> Menampilkan informasi detail tanpa menghapus apapun. Aman untuk dicoba!
                    </p>
                </div>

                <!-- Opsi 2: Hapus Paksa -->
                <div class="bg-white p-4 rounded-xl border-2 border-red-300">
                    <div class="flex items-center mb-2">
                        <span class="w-8 h-8 bg-red-600 rounded-lg flex items-center justify-center text-white font-bold mr-2">
                            🗑️
                        </span>
                        <h4 class="font-bold text-gray-800">Tombol HAPUS PAKSA</h4>
                    </div>
                    <p class="text-xs text-gray-600 mb-2">
                        <strong>Kapan muncul:</strong> Jika bagian masih digunakan di jadwal
                    </p>
                    <p class="text-xs text-gray-600">
                        <strong>Fungsi:</strong> Menghapus bagian BESERTA semua jadwal yang menggunakannya. ⚠️ Berbahaya! Ada konfirmasi ganda.
                    </p>
                </div>

                <!-- Opsi 3: Hapus Normal -->
                <div class="bg-white p-4 rounded-xl border-2 border-green-300">
                    <div class="flex items-center mb-2">
                        <span class="w-8 h-8 bg-green-600 rounded-lg flex items-center justify-center text-white font-bold mr-2">
                            🗑️
                        </span>
                        <h4 class="font-bold text-gray-800">Tombol HAPUS</h4>
                    </div>
                    <p class="text-xs text-gray-600 mb-2">
                        <strong>Kapan muncul:</strong> Jika bagian TIDAK digunakan di jadwal manapun
                    </p>
                    <p class="text-xs text-gray-600">
                        <strong>Fungsi:</strong> Menghapus bagian secara langsung. Aman karena tidak ada data jadwal yang terpengaruh.
                    </p>
                </div>
            </div>

            <!-- Flowchart Visual -->
            <div class="mt-6 bg-white p-4 rounded-xl">
                <h4 class="font-bold text-gray-800 mb-3 text-center">🔄 Alur Kerja Sistem</h4>
                <div class="flex flex-col md:flex-row items-center justify-center space-y-4 md:space-y-0 md:space-x-4">
                    <div class="text-center">
                        <div class="bg-purple-100 px-4 py-3 rounded-xl font-semibold text-sm">
                            📦 Bagian Kebersihan
                        </div>
                    </div>
                    <div class="text-2xl">→</div>
                    <div class="text-center">
                        <div class="bg-blue-100 px-4 py-3 rounded-xl font-semibold text-sm">
                            ❓ Digunakan di Jadwal?
                        </div>
                    </div>
                    <div class="flex flex-col space-y-2">
                        <div class="flex items-center space-x-2">
                            <span class="text-sm">✓ YA →</span>
                            <div class="bg-yellow-100 px-3 py-2 rounded-lg text-xs font-semibold">⚠️ Cek</div>
                            <div class="bg-red-100 px-3 py-2 rounded-lg text-xs font-semibold">🗑️ Hapus Paksa</div>
                        </div>
                        <div class="flex items-center space-x-2">
                            <span class="text-sm">✗ TIDAK →</span>
                            <div class="bg-green-100 px-3 py-2 rounded-lg text-xs font-semibold">🗑️ Hapus</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="mt-8 bg-white rounded-2xl shadow-lg p-6">
            <h3 class="font-bold text-gray-800 mb-4 text-lg flex items-center">
                <span class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center mr-2">
                    ⚡
                </span>
                Aksi Cepat
            </h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <a href="jadwal_kebersihan.php" class="p-4 bg-gradient-to-br from-blue-50 to-cyan-50 hover:from-blue-100 hover:to-cyan-100 rounded-xl border-2 border-blue-200 transition text-center">
                    <div class="text-3xl mb-2">🧹</div>
                    <p class="font-semibold text-gray-800 text-sm">Kebersihan</p>
                </a>
                <a href="jadwal_laundry.php" class="p-4 bg-gradient-to-br from-purple-50 to-pink-50 hover:from-purple-100 hover:to-pink-100 rounded-xl border-2 border-purple-200 transition text-center">
                    <div class="text-3xl mb-2">👕</div>
                    <p class="font-semibold text-gray-800 text-sm">Laundry</p>
                </a>
                <a href="jadwal_masak.php" class="p-4 bg-gradient-to-br from-orange-50 to-red-50 hover:from-orange-100 hover:to-red-100 rounded-xl border-2 border-orange-200 transition text-center">
                    <div class="text-3xl mb-2">🍳</div>
                    <p class="font-semibold text-gray-800 text-sm">Masak</p>
                </a>
                <a href="jadwal_adzan.php" class="p-4 bg-gradient-to-br from-emerald-50 to-teal-50 hover:from-emerald-100 hover:to-teal-100 rounded-xl border-2 border-emerald-200 transition text-center">
                    <div class="text-3xl mb-2">🕌</div>
                    <p class="font-semibold text-gray-800 text-sm">Adzan</p>
                </a>
            </div>
        </div>
    </div>
</body>
</html>                 