<?php
require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = clean_input($_POST['nama']);
    $password = clean_input($_POST['password']);
    
    $query = "SELECT * FROM users WHERE nama = '$nama'";
    $result = mysqli_query($conn, $query);
    
    if (mysqli_num_rows($result) > 0) {
        $user = mysqli_fetch_assoc($result);
        
        // Cek password untuk admin
        if ($user['role'] === 'admin') {
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['jenis_user'] = $user['jenis_user'];
                redirect('dashboard.php');
            } else {
                $error = 'Password salah!';
            }
        } else {
            // User publik tidak perlu password
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['jenis_user'] = $user['jenis_user'];
            redirect('dashboard.php');
        }
    } else {
        $error = 'Nama tidak ditemukan!';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Jadwal Piket</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .float-animation {
            animation: float 6s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
        }
        
        .glow {
            box-shadow: 0 0 40px rgba(102, 126, 234, 0.6);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 relative overflow-hidden">
    <!-- Decorative Background Elements -->
    <div class="absolute top-0 left-0 w-64 h-64 bg-white opacity-10 rounded-full -ml-32 -mt-32"></div>
    <div class="absolute bottom-0 right-0 w-96 h-96 bg-white opacity-10 rounded-full -mr-48 -mb-48"></div>
    <div class="absolute top-1/2 left-1/4 w-32 h-32 bg-white opacity-5 rounded-full"></div>
    
    <div class="glass-effect rounded-3xl shadow-2xl p-10 w-full max-w-md relative z-10 glow">
        <!-- Logo/Icon -->
        <div class="text-center mb-8 float-animation">
            <div class="w-20 h-20 bg-gradient-to-br from-purple-500 to-pink-500 rounded-2xl flex items-center justify-center text-white mx-auto mb-4 shadow-lg">
                <span class="text-4xl">📋</span>
            </div>
            <h1 class="text-4xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent mb-2">
                Jadwal Piket
            </h1>
            <p class="text-gray-600 text-sm">Sistem Manajemen Jadwal Piket Qodr</p>
        </div>

        <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-xl">
            <div class="flex items-center">
                <span class="text-xl mr-2">⚠️</span>
                <p class="font-semibold"><?php echo $error; ?></p>
            </div>
        </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-6">
                <label class="block text-gray-700 text-sm font-bold mb-3" for="nama">
                    Username
                </label>
                <input 
                    type="text" 
                    id="nama" 
                    name="nama" 
                    required
                    class="w-full px-5 py-4 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                    placeholder="Masukkan nama Anda"
                >
            </div>

            <div class="mb-6" id="password-field" style="display: none;">
                <label class="block text-gray-700 text-sm font-bold mb-3" for="password">
                    Password <span class="text-purple-600">(Khusus Admin)</span>
                </label>
                <input 
                    type="password" 
                    id="password" 
                    name="password"
                    class="w-full px-5 py-4 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                    placeholder="Masukkan password"
                >
            </div>

            <button 
                type="submit"
                class="w-full bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white font-bold py-4 rounded-xl transition duration-200 shadow-lg hover:shadow-xl transform hover:scale-105"
            >
                <span class="text-lg">🔐 Login Sekarang</span>
            </button>
        </form>

        <div class="mt-8 text-center">
            <div class="bg-gradient-to-r from-purple-50 to-pink-50 p-4 rounded-xl">
                <p class="text-sm text-gray-700 mb-2 font-semibold">💡 Informasi Login:</p>
                <ul class="text-xs text-gray-600 space-y-1 text-left">
                    <li>• User publik: <strong>Tidak perlu password</strong></li>
                    <li>• Admin: <strong>Perlu password</strong></li>
                    <li>• Ketik "Admin" untuk login sebagai admin</li>
                </ul>
            </div>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center">
            <p class="text-xs text-gray-500">
                © 2025 Jadwal Piket Qodr • Developed by Humam Iskandar
            </p>
        </div>
    </div>

    <script>
        // Show password field if user types "Admin"
        document.getElementById('nama').addEventListener('input', function(e) {
            const passwordField = document.getElementById('password-field');
            if (e.target.value.toLowerCase().includes('admin')) {
                passwordField.style.display = 'block';
                document.getElementById('password').required = true;
            } else {
                passwordField.style.display = 'none';
                document.getElementById('password').required = false;
            }
        });
    </script>
</body>
</html>