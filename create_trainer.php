<?php
require_once __DIR__ . '/backend/config.php';

// Simple check to ensure only an admin can access this page
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    die('Access Denied. You must be an administrator to create a trainer account.');
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = getDbConnection();
    $fullname = $_POST['fullname'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $specialty = $_POST['specialty'] ?? '';
    $bio = $_POST['bio'] ?? ''; // NEW: Get bio
    $picture_path = null; // NEW: For the image path

    if (empty($fullname) || empty($email) || empty($password) || empty($specialty)) {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {
        // NEW: Handle file upload
        if (isset($_FILES['picture']) && $_FILES['picture']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['picture'];
            $upload_dir = __DIR__ . '/img/'; // Store images in the main 'img' directory
            $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (isset($allowed_mimes[$mime])) {
                // Create a safe filename and move the file
                $ext = $allowed_mimes[$mime];
                $filename = 'trainer-' . uniqid() . '.' . $ext;
                $destination = $upload_dir . $filename;

                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    $picture_path = 'img/' . $filename; // Store the web-accessible path
                } else {
                    $error = "Failed to move uploaded file.";
                }
            } else {
                $error = "Invalid file type. Please upload a JPG, PNG, or WEBP image.";
            }
        }

        if (!$error) {
        $conn->begin_transaction();
        try {
            // 1. Create the user record for login
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'trainer';
            // Also save the picture to the users table for consistency
            $user_stmt = $conn->prepare("INSERT INTO users (fullname, email, password, role, picture, email_verified, account_status) VALUES (?, ?, ?, ?, ?, 1, 'active')");
            $user_stmt->bind_param('sssss', $fullname, $email, $hashed_password, $role, $picture_path);
            $user_stmt->execute();
            $new_user_id = $user_stmt->insert_id;
            $user_stmt->close();

            if ($new_user_id > 0) {
                // 2. Create the corresponding trainer profile and link it
                $trainer_stmt = $conn->prepare("INSERT INTO trainers (user_id, name, specialty, bio, picture) VALUES (?, ?, ?, ?, ?)");
                $trainer_stmt->bind_param('issss', $new_user_id, $fullname, $specialty, $bio, $picture_path);
                $trainer_stmt->execute();
                $trainer_stmt->close();

                $conn->commit();
                $message = "Trainer account for '{$fullname}' created successfully!";
            } else {
                throw new Exception("Failed to create user record.");
            }
        } catch (Exception $e) {
            $conn->rollback();
            // Check for duplicate email error
            if ($conn->errno === 1062) {
                $error = "An account with this email already exists.";
            } else {
                $error = "Database error: " . $e->getMessage();
            }
        }
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Create Trainer Account</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        html, body { height: 100%; margin: 0; overflow-y: auto; background-color: #0c0a09; }
        body { font-family: 'Inter', sans-serif; }
        .spotlight-bg { background-color: #0c0a09; position: relative; overflow: visible; }
        .spotlight-bg::before { content: ''; position: absolute; top: 0; left: 50%; width: 100%; height: 100%; background: radial-gradient(ellipse at center top, rgba(249, 115, 22, 0.15) 0%, rgba(249, 115, 22, 0) 70%); transform: translateX(-50%); pointer-events: none; }
        .spotlight-border { position: relative; border-radius: 1rem; overflow: hidden; background-color: transparent; padding: 1px; border: 1px solid rgba(255, 255, 255, 0.1); }
        .spotlight-border::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; border-radius: inherit; background: radial-gradient(circle at var(--x, 0px) var(--y, 0px), rgba(249, 115, 22, 0.4), transparent 40%); opacity: 0; transition: opacity 0.3s; }
        .spotlight-border:hover::before { opacity: 1; }
        .spotlight-border > div { border-radius: calc(1rem - 1px); }
        .glassmorphism { background: rgba(23, 23, 23, 0.6); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); }
        .spotlight-input { position: relative; background-color: #171717; border-radius: 0.375rem; overflow: hidden; }
        .spotlight-input::before, .spotlight-input::after { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; border-radius: inherit; opacity: 0; transition: opacity 0.3s ease; }
        .spotlight-input::before { background: radial-gradient(400px circle at var(--x), transparent, rgba(249, 115, 22, 0.4), transparent); z-index: 1; }
        .spotlight-input::after { background: radial-gradient(600px circle at var(--x), transparent, rgba(249, 115, 22, 0.4), transparent); z-index: 1; }
        .spotlight-input:hover::before, .spotlight-input:hover::after, .spotlight-input:focus-within::before, .spotlight-input:focus-within::after { opacity: 1; }
        .spotlight-input > div { position: relative; z-index: 2; background-color: #171717; margin: 1px; border-radius: calc(0.375rem - 1px); }
        .spotlight-input > div > input, .spotlight-input > div > textarea { background-color: transparent !important; border: none !important; width: 100%; color: white; outline: none; padding: 0.75rem; font-size: 0.875rem; }
        .spotlight-input > div > input::placeholder, .spotlight-input > div > textarea::placeholder { color: #6b7280; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    </style>
</head>
<body class="font-sans spotlight-bg text-white">
    <a class="absolute top-4 left-4 text-white bg-gray-800/50 hover:bg-gray-700/70 font-medium rounded-lg text-sm px-5 py-2.5 text-center inline-flex items-center backdrop-blur-sm border border-gray-600 z-20" href="admindash.php">
        <span class="material-symbols-outlined mr-2">arrow_back</span>
        Back to Dashboard
    </a>

    <div class="flex flex-col items-center justify-center min-h-screen px-4 py-8 max-w-3xl mx-auto w-full">
        <div class="spotlight-border w-full mx-auto">
            <div class="relative flex flex-col m-0 bg-black/50 shadow-2xl rounded-[calc(1rem-1px)] overflow-visible glassmorphism">
                <div class="w-full p-8 md:p-12 bg-gray-900/80 backdrop-blur-sm">
                    <h2 class="text-3xl font-bold text-white mb-2">Create New Trainer</h2>
                    <p class="text-gray-400 mb-8">Fill in the details to create a new trainer account and profile.</p>

                    <?php if ($message): ?>
                        <div class="mb-6 p-4 text-sm text-green-300 bg-green-900/50 rounded-lg border border-green-700/50" role="alert">
                            <span class="font-bold">Success!</span> <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($error): ?>
                        <div class="mb-6 p-4 text-sm text-red-300 bg-red-900/50 rounded-lg border border-red-700/50" role="alert">
                            <span class="font-bold">Error!</span> <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="create_trainer.php" class="space-y-6" enctype="multipart/form-data">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="fullname" class="block text-sm font-medium text-gray-300 mb-1">Full Name</label>
                                <div class="spotlight-input"><div><input type="text" name="fullname" id="fullname" required placeholder="Enter trainer's full name"></div></div>
                            </div>
                            <div>
                                <label for="email" class="block text-sm font-medium text-gray-300 mb-1">Email Address</label>
                                <div class="spotlight-input"><div><input type="email" name="email" id="email" required placeholder="trainer@example.com"></div></div>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="password" class="block text-sm font-medium text-gray-300 mb-1">Password</label>
                                <div class="spotlight-input"><div><input type="password" name="password" id="password" required placeholder="Enter a secure password"></div></div>
                            </div>
                            <div>
                                <label for="specialty" class="block text-sm font-medium text-gray-300 mb-1">Specialty</label>
                                <div class="spotlight-input"><div><input type="text" name="specialty" id="specialty" required placeholder="e.g., Strength Training, Yoga"></div></div>
                            </div>
                        </div>
                        <div>
                            <label for="bio" class="block text-sm font-medium text-gray-300 mb-1">Bio (Optional)</label>
                            <div class="spotlight-input"><div><textarea name="bio" id="bio" rows="3" placeholder="A short description of the trainer..."></textarea></div></div>
                        </div>
                        <div>
                            <label for="picture" class="block text-sm font-medium text-gray-300 mb-1">Profile Picture (Optional)</label>
                            <input type="file" name="picture" id="picture" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-orange-600/20 file:text-orange-400 hover:file:bg-orange-600/30 border border-gray-600 rounded-lg cursor-pointer bg-gray-700/50 focus:outline-none p-2">
                        </div>
                        <div>
                            <button type="submit" class="w-full px-4 py-3 font-bold text-white bg-orange-600 rounded-lg hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 transition-colors">
                                Create Trainer Account
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Spotlight input mousemove effect
        function addSpotlightEffect() {
            document.querySelectorAll('.spotlight-input').forEach(item => {
                item.addEventListener('mousemove', e => {
                    const rect = item.getBoundingClientRect();
                    const x = e.clientX - rect.left;
                    const y = e.clientY - rect.top;
                    item.style.setProperty('--x', `${x}px`);
                    item.style.setProperty('--y', `${y}px`);
                });
            });
        }
        addSpotlightEffect();

        // Spotlight border mousemove effect
        const spotlightBorder = document.querySelector('.spotlight-border');
        if (spotlightBorder) {
            spotlightBorder.addEventListener('mousemove', e => {
                const rect = e.currentTarget.getBoundingClientRect();
                const x = e.clientX - rect.left;
                const y = e.clientY - rect.top;
                e.currentTarget.style.setProperty('--x', `${x}px`);
                e.currentTarget.style.setProperty('--y', `${y}px`);
            });
        }

        <?php if ($error): ?>
            Swal.fire('Error', '<?= addslashes($error) ?>', 'error');
        <?php endif; ?>
        
        <?php if ($message): ?>
            Swal.fire('Success!', '<?= addslashes($message) ?>', 'success');
        <?php endif; ?>
    </script>
</body>
</html>