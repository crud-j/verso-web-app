<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../backend/notification_helper.php';

// Check if the user is logged in and is a trainer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'trainer') {
    // Redirect to login page if not authenticated or not a trainer
    header('Location: ../login.php');
    exit();
}

// Fetch trainer's details from session
$trainer_id = $_SESSION['user_id'];
$trainer_fullname = $_SESSION['user_fullname'];
$trainer_email = $_SESSION['user_email'];
$trainer_picture = $_SESSION['user_picture'];
$profile_success_message = $_SESSION['trainer_profile_success'] ?? '';
$profile_error_message = $_SESSION['trainer_profile_error'] ?? '';
unset($_SESSION['trainer_profile_success'], $_SESSION['trainer_profile_error']);

if (!function_exists('trainer_asset_url')) {
    function trainer_asset_url(?string $path): string
    {
        $cleanPath = trim((string)$path);
        if ($cleanPath === '') {
            return '../img/logo.png';
        }

        if (
            str_starts_with($cleanPath, 'http://')
            || str_starts_with($cleanPath, 'https://')
            || str_starts_with($cleanPath, 'data:')
            || str_starts_with($cleanPath, '/')
            || str_starts_with($cleanPath, '../')
        ) {
            return $cleanPath;
        }

        return '../' . ltrim($cleanPath, '/');
    }
}

// You might want to fetch more detailed trainer info from the database here
// For example, specialty, bio, etc.
$conn = getDbConnection(); // Open the connection
$stmt = $conn->prepare("SELECT t.id, t.specialty, t.bio, t.picture FROM trainers t JOIN users u ON t.user_id = u.id WHERE u.id = ?");
$stmt->bind_param('i', $trainer_id);
$stmt->execute();
$result = $stmt->get_result();
$trainer_details = $result->fetch_assoc();
$stmt->close();

if ($trainer_details) {
    $trainer_specialty = $trainer_details['specialty'];
    $trainer_bio = $trainer_details['bio'];
    // Use the picture from the trainers table if available, otherwise fallback to users table
    $trainer_picture = $trainer_details['picture'] ? $trainer_details['picture'] : $trainer_picture;
} else {
    $trainer_specialty = 'N/A';
    $trainer_bio = 'No bio available.';
}

// --- FIX: Create the trainer_blocked_times table if it doesn't exist ---
$create_table_sql = "
CREATE TABLE IF NOT EXISTS `trainer_blocked_times` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trainer_id` int(11) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `trainer_id` (`trainer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";
$conn->query($create_table_sql);
// --- END FIX ---

// Fetch notifications for the trainer
$notifications = [];
$stmt_notif = $conn->prepare("SELECT id, type, message, category, icon, data, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt_notif->bind_param('i', $trainer_id);
$stmt_notif->execute();
$result_notif = $stmt_notif->get_result();
while ($row = $result_notif->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt_notif->close();

$trainer_profile_id = isset($trainer_details['id']) ? (int)$trainer_details['id'] : 0;
$trainer_ratings = [];
$trainer_rating_average = 0.0;
$trainer_rating_count = 0;

if ($trainer_profile_id > 0) {
    $ratings_summary_stmt = $conn->prepare("SELECT AVG(rating) AS avg_rating, COUNT(id) AS review_count FROM trainer_ratings WHERE trainer_id = ?");
    $ratings_summary_stmt->bind_param('i', $trainer_profile_id);
    $ratings_summary_stmt->execute();
    $ratings_summary = $ratings_summary_stmt->get_result()->fetch_assoc();
    $ratings_summary_stmt->close();

    if ($ratings_summary) {
        $trainer_rating_average = (float)($ratings_summary['avg_rating'] ?? 0);
        $trainer_rating_count = (int)($ratings_summary['review_count'] ?? 0);
    }

    $ratings_stmt = $conn->prepare("\n        SELECT r.rating, r.feedback, r.created_at, u.fullname AS customer_name\n        FROM trainer_ratings r\n        JOIN users u ON r.user_id = u.id\n        WHERE r.trainer_id = ?\n        ORDER BY r.created_at DESC\n        LIMIT 10\n    ");
    $ratings_stmt->bind_param('i', $trainer_profile_id);
    $ratings_stmt->execute();
    $trainer_ratings = $ratings_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $ratings_stmt->close();
}

// Handle POST actions for bookings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $booking_id = intval($_POST['booking_id'] ?? 0);

    if ($action === 'save_profile') {
        if ($trainer_profile_id <= 0) {
            $_SESSION['trainer_profile_error'] = 'Trainer profile is not configured yet.';
            header('Location: trainerdashboard.php');
            exit();
        }

        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $specialty = trim((string)($_POST['specialty'] ?? ''));
        $bio = trim((string)($_POST['bio'] ?? ''));

        if ($fullName === '') {
            $_SESSION['trainer_profile_error'] = 'Full name is required.';
            header('Location: trainerdashboard.php');
            exit();
        }

        if (mb_strlen($fullName) > 120) {
            $_SESSION['trainer_profile_error'] = 'Full name is too long.';
            header('Location: trainerdashboard.php');
            exit();
        }

        $newPicturePath = null;

        if (isset($_FILES['profile_picture']) && ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)$_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['trainer_profile_error'] = 'Failed to upload profile image.';
                header('Location: trainerdashboard.php');
                exit();
            }

            $maxBytes = 5 * 1024 * 1024;
            if ((int)($_FILES['profile_picture']['size'] ?? 0) > $maxBytes) {
                $_SESSION['trainer_profile_error'] = 'Profile image must be 5MB or less.';
                header('Location: trainerdashboard.php');
                exit();
            }

            $tmpFile = (string)$_FILES['profile_picture']['tmp_name'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpFile) ?: '';
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedTypes[$mime])) {
                $_SESSION['trainer_profile_error'] = 'Only JPG, PNG, or WEBP images are allowed.';
                header('Location: trainerdashboard.php');
                exit();
            }

            $uploadDir = __DIR__ . '/../uploads/avatars';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                $_SESSION['trainer_profile_error'] = 'Could not prepare upload directory.';
                header('Location: trainerdashboard.php');
                exit();
            }

            $ext = $allowedTypes[$mime];
            $newFilename = 'trainer_' . $trainer_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $targetFile = $uploadDir . '/' . $newFilename;

            if (!move_uploaded_file($tmpFile, $targetFile)) {
                $_SESSION['trainer_profile_error'] = 'Could not save uploaded image.';
                header('Location: trainerdashboard.php');
                exit();
            }

            $newPicturePath = 'uploads/avatars/' . $newFilename;
        }

        $conn->begin_transaction();

        try {
            $updateUserStmt = $conn->prepare("UPDATE users SET fullname = ? WHERE id = ?");
            $updateUserStmt->bind_param('si', $fullName, $trainer_id);
            if (!$updateUserStmt->execute()) {
                throw new Exception('Failed to update user profile.');
            }
            $updateUserStmt->close();

            if ($newPicturePath !== null) {
                $updateTrainerStmt = $conn->prepare("UPDATE trainers SET specialty = ?, bio = ?, picture = ? WHERE id = ?");
                $updateTrainerStmt->bind_param('sssi', $specialty, $bio, $newPicturePath, $trainer_profile_id);
            } else {
                $updateTrainerStmt = $conn->prepare("UPDATE trainers SET specialty = ?, bio = ? WHERE id = ?");
                $updateTrainerStmt->bind_param('ssi', $specialty, $bio, $trainer_profile_id);
            }

            if (!$updateTrainerStmt->execute()) {
                throw new Exception('Failed to update trainer details.');
            }
            $updateTrainerStmt->close();

            $conn->commit();

            $_SESSION['user_fullname'] = $fullName;
            if ($newPicturePath !== null) {
                $_SESSION['user_picture'] = $newPicturePath;
            }

            $_SESSION['trainer_profile_success'] = 'Profile updated successfully.';
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['trainer_profile_error'] = 'Unable to save profile right now. Please try again.';
        }

        header('Location: trainerdashboard.php');
        exit();
    } elseif ($booking_id > 0) {
        // Verify ownership
        $check_stmt = $conn->prepare("SELECT trainer_id, user_id, title, date, time FROM bookings WHERE id = ?");
        $check_stmt->bind_param('i', $booking_id);
        $check_stmt->execute();
        $booking_info = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if ($booking_info && $booking_info['trainer_id'] == $trainer_profile_id) {
            if (in_array($action, ['accept', 'decline', 'cancel'])) {
                $status = ($action == 'accept') ? 'Confirmed' : (($action == 'decline') ? 'Declined' : 'Cancelled');
                $update_stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                $update_stmt->bind_param('si', $status, $booking_id);
                $update_stmt->execute();
                $update_stmt->close();

                // Notify user
                $user_id = $booking_info['user_id'];
                $msg = "Your booking for '{$booking_info['title']}' on {$booking_info['date']} at {$booking_info['time']} has been " . strtolower($status) . ".";
                create_notification($conn, $user_id, 'booking_update', $msg, 'Bookings', 'calendar_today', ['booking_id' => $booking_id]);
            } elseif ($action == 'reschedule') {
                $new_date = $_POST['new_date'] ?? '';
                $new_time = $_POST['new_time'] ?? '';
                if (!empty($new_date) && !empty($new_time)) {
                    $update_stmt = $conn->prepare("UPDATE bookings SET date = ?, time = ? WHERE id = ?");
                    $update_stmt->bind_param('ssi', $new_date, $new_time, $booking_id);
                    $update_stmt->execute();
                    $update_stmt->close();

                    // Notify user
                    $user_id = $booking_info['user_id'];
                    $msg = "Your booking for '{$booking_info['title']}' has been rescheduled to {$new_date} at {$new_time}.";
                    create_notification($conn, $user_id, 'booking_rescheduled', $msg, 'Bookings', 'calendar_today', ['booking_id' => $booking_id, 'new_date' => $new_date, 'new_time' => $new_time]);
                }
            }
        }
    } elseif ($action == 'block_time') {
        if ($trainer_profile_id <= 0) {
            header('Location: trainerdashboard.php');
            exit();
        }
        // Assuming trainer_blocked_times table exists (create if needed)
        // CREATE TABLE IF NOT EXISTS trainer_blocked_times (id INT AUTO_INCREMENT PRIMARY KEY, trainer_id INT, start_datetime DATETIME, end_datetime DATETIME, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
        $date = $_POST['date'] ?? '';
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        if (!empty($date) && !empty($start_time) && !empty($end_time)) {
            $start_datetime = $date . ' ' . $start_time . ':00';
            $end_datetime = $date . ' ' . $end_time . ':00';
            $insert_stmt = $conn->prepare("INSERT INTO trainer_blocked_times (trainer_id, start_datetime, end_datetime) VALUES (?, ?, ?)");
            $insert_stmt->bind_param('iss', $trainer_profile_id, $start_datetime, $end_datetime);
            $insert_stmt->execute();
            $insert_stmt->close();
        }
    }
    // Refresh page after action
    header('Location: trainerdashboard.php');
    exit();
}

$conn->close(); // Close the connection at the end of all DB operations


?>
<!DOCTYPE html>
<html class="dark" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>VersoGym Trainer Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
    <script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/litepicker/dist/litepicker.js"></script>
    <link href="../assets/style.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet"/>
    <script>
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        primary: "#F97316",
                        "background-light": "#FFFFFF",
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    borderRadius: {
                        'xl': '1rem',
                    },
                },
            },
        };

        const REPORT_CHART_COLORS = {
            bookingPrimary: '#38BDF8',
            bookingSecondary: '#818CF8',
            demographics: ['#38BDF8', '#818CF8', '#34D399', '#A78BFA'],
            revenue: '#22D3EE'
        };

        const TRAINER_PHASE2_ENDPOINT = '../api.php?action=get_trainer_phase2_data';
        let trainerPhase2State = {
            templates: [],
            progress_notes: [],
            followup_tasks: [],
            workload_view: [],
            earnings_snapshot: {
                weekly: { gross: 0, estimated_payout: 0, commission_rate: 0 },
                monthly: { gross: 0, estimated_payout: 0, commission_rate: 0 }
            }
        };
        let trainerKnownClients = [];
        let trainerKnownBookings = [];
        let trainerCsrfToken = '<?php echo isset($_SESSION["csrf_token"]) ? $_SESSION["csrf_token"] : "" ?>';

        function refreshTrainerCsrfToken(payload) {
            if (payload && payload.csrf_token) {
                trainerCsrfToken = payload.csrf_token;
            }
        }

        function escapeHtml(value) {
            if (value === null || value === undefined) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function normalizeTrainerClientsAndBookings(bookings) {
            const bookingRows = Array.isArray(bookings) ? bookings : [];
            trainerKnownBookings = bookingRows
                .filter(row => row && row.id)
                .map(row => ({
                    id: Number(row.id),
                    user_id: Number(row.user_id || 0),
                    title: row.title || 'Session',
                    date: row.date || '',
                    time: row.time || '',
                    status: row.status || '',
                    client_name: row.client_name || 'Unknown Client'
                }));

            const dedup = new Map();
            trainerKnownBookings.forEach(row => {
                if (row.user_id > 0 && !dedup.has(row.user_id)) {
                    dedup.set(row.user_id, { id: row.user_id, name: row.client_name });
                }
            });
            trainerKnownClients = Array.from(dedup.values()).sort((a, b) => a.name.localeCompare(b.name));
        }

        function hydrateTrainerPhase2Selectors() {
            const clientSelects = document.querySelectorAll('.trainer-phase2-client-select');
            clientSelects.forEach(select => {
                if (!(select instanceof HTMLSelectElement)) return;
                const currentValue = select.value;
                const options = ['<option value="">Select Client</option>'];
                trainerKnownClients.forEach(client => {
                    options.push(`<option value="${client.id}">${escapeHtml(client.name)}</option>`);
                });
                select.innerHTML = options.join('');
                if (currentValue) select.value = currentValue;
            });

            const bookingSelects = document.querySelectorAll('.trainer-phase2-booking-select');
            bookingSelects.forEach(select => {
                if (!(select instanceof HTMLSelectElement)) return;
                const currentValue = select.value;
                const includeAll = select.dataset.includeAllStatuses === '1';
                const options = ['<option value="">Select Booking</option>'];
                trainerKnownBookings
                    .filter(row => includeAll || ['Pending', 'Confirmed', 'Completed'].includes(row.status))
                    .forEach(row => {
                        const label = `${row.client_name} · ${row.title} · ${row.date} ${row.time}`;
                        options.push(`<option value="${row.id}">${escapeHtml(label)}</option>`);
                    });
                select.innerHTML = options.join('');
                if (currentValue) select.value = currentValue;
            });
        }

        function formatPeso(value) {
            const num = Number(value || 0);
            return `₱${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        function renderTrainerPhase2Earnings(snapshot) {
            const weeklyGross = document.getElementById('trainer-phase2-weekly-gross');
            const weeklyPayout = document.getElementById('trainer-phase2-weekly-payout');
            const monthlyGross = document.getElementById('trainer-phase2-monthly-gross');
            const monthlyPayout = document.getElementById('trainer-phase2-monthly-payout');
            const commissionText = document.getElementById('trainer-phase2-commission-rate');
            if (!weeklyGross || !weeklyPayout || !monthlyGross || !monthlyPayout || !commissionText) return;

            const weekly = snapshot?.weekly || {};
            const monthly = snapshot?.monthly || {};
            weeklyGross.textContent = formatPeso(weekly.gross || 0);
            weeklyPayout.textContent = formatPeso(weekly.estimated_payout || 0);
            monthlyGross.textContent = formatPeso(monthly.gross || 0);
            monthlyPayout.textContent = formatPeso(monthly.estimated_payout || 0);
            const rate = Number((weekly.commission_rate ?? monthly.commission_rate ?? 0) * 100);
            commissionText.textContent = `Commission Rate: ${rate.toFixed(0)}%`;
        }

        function renderTrainerPhase2Templates(templates) {
            const container = document.getElementById('trainer-phase2-template-list');
            if (!container) return;
            const rows = Array.isArray(templates) ? templates : [];
            if (!rows.length) {
                container.innerHTML = '<p class="text-sm text-gray-400">No session templates yet.</p>';
                return;
            }

            container.innerHTML = rows.map(template => {
                const preview = (() => {
                    try {
                        const parsed = JSON.parse(template.workout_plan_json || '{}');
                        return escapeHtml(JSON.stringify(parsed).slice(0, 120)) + (JSON.stringify(parsed).length > 120 ? '...' : '');
                    } catch (error) {
                        return 'Invalid plan JSON';
                    }
                })();
                return `
                    <div class="bg-gray-900/50 border border-gray-700/50 rounded-lg p-3 flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-white">${escapeHtml(template.template_name || 'Untitled Template')}</p>
                            <p class="text-xs text-gray-400 mt-1">${escapeHtml((template.category || 'custom').toUpperCase())} · ${template.is_active == 1 ? 'Active' : 'Inactive'}</p>
                            <p class="text-xs text-gray-500 mt-1">${preview}</p>
                        </div>
                        <button class="px-2 py-1 text-xs rounded bg-red-500/20 text-red-300 hover:bg-red-500/30" onclick="deleteTrainerPhase2Template(${Number(template.id || 0)})">Delete</button>
                    </div>
                `;
            }).join('');
        }

        function renderTrainerPhase2ProgressNotes(notes) {
            const container = document.getElementById('trainer-phase2-progress-list');
            if (!container) return;
            const rows = Array.isArray(notes) ? notes : [];
            if (!rows.length) {
                container.innerHTML = '<p class="text-sm text-gray-400">No progress notes yet.</p>';
                return;
            }

            container.innerHTML = rows.slice(0, 8).map(note => `
                <div class="bg-gray-900/50 border border-gray-700/50 rounded-lg p-3">
                    <div class="flex items-center justify-between">
                        <p class="font-semibold text-white">${escapeHtml(note.client_name || 'Unknown Client')}</p>
                        <p class="text-xs text-gray-400">${escapeHtml(note.session_date || '')}</p>
                    </div>
                    <p class="text-xs text-primary mt-1">Attendance: ${escapeHtml(note.attendance_status || 'Attended')}</p>
                    <p class="text-sm text-gray-300 mt-1">${escapeHtml(note.progress_notes || 'No notes provided.')}</p>
                </div>
            `).join('');
        }

        function renderTrainerPhase2Tasks(tasks) {
            const container = document.getElementById('trainer-phase2-task-list');
            if (!container) return;
            const rows = Array.isArray(tasks) ? tasks : [];
            if (!rows.length) {
                container.innerHTML = '<p class="text-sm text-gray-400">No follow-up tasks yet.</p>';
                return;
            }

            container.innerHTML = rows.slice(0, 10).map(task => `
                <div class="bg-gray-900/50 border border-gray-700/50 rounded-lg p-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-semibold text-white">${escapeHtml(task.title || 'Untitled Task')}</p>
                        <span class="text-xs px-2 py-1 rounded ${task.status === 'Done' ? 'bg-green-500/20 text-green-300' : task.status === 'Cancelled' ? 'bg-red-500/20 text-red-300' : 'bg-yellow-500/20 text-yellow-200'}">${escapeHtml(task.status || 'Open')}</span>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">Client: ${escapeHtml(task.client_name || 'Unknown Client')} ${task.due_date ? `· Due ${escapeHtml(task.due_date)}` : ''}</p>
                    <p class="text-sm text-gray-300 mt-1">${escapeHtml(task.description || 'No description.')}</p>
                </div>
            `).join('');
        }

        function renderTrainerPhase2Workload(workloadRows) {
            const body = document.getElementById('trainer-phase2-workload-body');
            if (!body) return;
            const rows = Array.isArray(workloadRows) ? workloadRows : [];
            if (!rows.length) {
                body.innerHTML = '<tr><td colspan="5" class="text-center text-sm text-gray-400 py-3">No workload records for the next 14 days.</td></tr>';
                return;
            }

            body.innerHTML = rows.map(row => {
                const riskClass = row.risk_level === 'High'
                    ? 'bg-red-500/20 text-red-300'
                    : (row.risk_level === 'Medium' ? 'bg-yellow-500/20 text-yellow-200' : 'bg-emerald-500/20 text-emerald-300');
                return `
                    <tr class="border-b border-gray-800/70">
                        <td class="py-2 text-sm text-gray-300">${escapeHtml(row.date || '')}</td>
                        <td class="py-2 text-sm text-white">${Number(row.total_sessions || 0)}</td>
                        <td class="py-2 text-sm text-gray-300">${Number(row.confirmed_sessions || 0)}</td>
                        <td class="py-2 text-sm text-gray-300">${Number(row.capacity_percent || 0)}%</td>
                        <td class="py-2"><span class="text-xs px-2 py-1 rounded ${riskClass}">${escapeHtml(row.risk_level || 'Low')}</span></td>
                    </tr>
                `;
            }).join('');
        }

        function renderTrainerPhase2Data(payload) {
            trainerPhase2State = {
                templates: Array.isArray(payload.templates) ? payload.templates : [],
                progress_notes: Array.isArray(payload.progress_notes) ? payload.progress_notes : [],
                followup_tasks: Array.isArray(payload.followup_tasks) ? payload.followup_tasks : [],
                workload_view: Array.isArray(payload.workload_view) ? payload.workload_view : [],
                earnings_snapshot: payload.earnings_snapshot || trainerPhase2State.earnings_snapshot
            };

            renderTrainerPhase2Earnings(trainerPhase2State.earnings_snapshot);
            renderTrainerPhase2Templates(trainerPhase2State.templates);
            renderTrainerPhase2ProgressNotes(trainerPhase2State.progress_notes);
            renderTrainerPhase2Tasks(trainerPhase2State.followup_tasks);
            renderTrainerPhase2Workload(trainerPhase2State.workload_view);
        }

        async function loadTrainerPhase2Data() {
            try {
                const response = await fetch(TRAINER_PHASE2_ENDPOINT);
                const payload = await response.json();
                if (!response.ok || payload.error) {
                    throw new Error(payload.error || 'Failed to load trainer phase 2 data.');
                }
                renderTrainerPhase2Data(payload);
            } catch (error) {
                const statusNode = document.getElementById('trainer-phase2-action-status');
                if (statusNode) {
                    statusNode.textContent = error.message || 'Failed to load trainer tools.';
                    statusNode.className = 'text-sm text-red-300';
                }
            }
        }

        async function trainerPhase2Post(action, formData) {
            formData.append('action', action);
            formData.append('csrf_token', trainerCsrfToken);

            const response = await fetch('../api.php', {
                method: 'POST',
                body: formData
            });
            const payload = await response.json();
            refreshTrainerCsrfToken(payload);
            if (!response.ok || payload.error) {
                throw new Error(payload.error || 'Request failed.');
            }
            return payload;
        }

        function setTrainerPhase2Status(message, isError = false) {
            const node = document.getElementById('trainer-phase2-action-status');
            if (!node) return;
            node.textContent = message;
            node.className = isError ? 'text-sm text-red-300' : 'text-sm text-emerald-300';
        }

        async function deleteTrainerPhase2Template(templateId) {
            if (!templateId || !confirm('Delete this template?')) return;
            try {
                const formData = new FormData();
                formData.append('template_id', String(templateId));
                await trainerPhase2Post('trainer_delete_session_template', formData);
                setTrainerPhase2Status('Template deleted.');
                await loadTrainerPhase2Data();
            } catch (error) {
                setTrainerPhase2Status(error.message || 'Failed to delete template.', true);
            }
        }

        function bindTrainerPhase2Forms() {
            const templateForm = document.getElementById('trainer-phase2-template-form');
            if (templateForm) {
                templateForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const formData = new FormData(templateForm);
                    try {
                        await trainerPhase2Post('trainer_save_session_template', formData);
                        templateForm.reset();
                        setTrainerPhase2Status('Template saved successfully.');
                        await loadTrainerPhase2Data();
                    } catch (error) {
                        setTrainerPhase2Status(error.message || 'Failed to save template.', true);
                    }
                });
            }

            const progressForm = document.getElementById('trainer-phase2-progress-form');
            if (progressForm) {
                progressForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const formData = new FormData(progressForm);
                    try {
                        await trainerPhase2Post('trainer_save_client_progress_note', formData);
                        progressForm.reset();
                        hydrateTrainerPhase2Selectors();
                        setTrainerPhase2Status('Progress note saved.');
                        await loadTrainerPhase2Data();
                    } catch (error) {
                        setTrainerPhase2Status(error.message || 'Failed to save progress note.', true);
                    }
                });
            }

            const attendanceForm = document.getElementById('trainer-phase2-attendance-form');
            if (attendanceForm) {
                attendanceForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const formData = new FormData(attendanceForm);
                    try {
                        await trainerPhase2Post('trainer_mark_attendance', formData);
                        attendanceForm.reset();
                        hydrateTrainerPhase2Selectors();
                        setTrainerPhase2Status('Attendance updated.');
                        await loadTrainerPhase2Data();
                    } catch (error) {
                        setTrainerPhase2Status(error.message || 'Failed to update attendance.', true);
                    }
                });
            }

            const followupForm = document.getElementById('trainer-phase2-followup-form');
            if (followupForm) {
                followupForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const formData = new FormData(followupForm);
                    try {
                        await trainerPhase2Post('trainer_save_followup_task', formData);
                        followupForm.reset();
                        hydrateTrainerPhase2Selectors();
                        setTrainerPhase2Status('Follow-up task saved.');
                        await loadTrainerPhase2Data();
                    } catch (error) {
                        setTrainerPhase2Status(error.message || 'Failed to save follow-up task.', true);
                    }
                });
            }
        }

        window.deleteTrainerPhase2Template = deleteTrainerPhase2Template;

        // Search functionality (client-side filter)
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('booking-search');
    if (!searchInput) return;
    searchInput.addEventListener('input', () => {
        const query = searchInput.value.toLowerCase();
        document.querySelectorAll('.booking-item').forEach(item => {
            const name = item.querySelector('h3').innerText.toLowerCase();
            const title = item.querySelector('p.text-sm').innerText.toLowerCase();
            item.style.display = (name.includes(query) || title.includes(query)) ? '' : 'none';
        });
    });
});

// Updated openConfirmationModal
function openConfirmationModal(type, bookingId, client) {
    document.getElementById('confirmation-title').innerText = (type === 'reschedule') ? 'Reschedule Booking' : 'Cancel Booking';
    document.getElementById('confirmation-text').innerText = `Are you sure you want to ${type} the booking with ${client}?` + ((type === 'cancel') ? ' This action cannot be undone.' : '');
    document.getElementById('action-input').value = type;
    document.getElementById('booking_id-input').value = bookingId;
    const fields = document.getElementById('reschedule-fields');
    const button = document.getElementById('confirm-action-button');
    if (type === 'reschedule') {
        fields.classList.remove('hidden');
        button.innerText = 'Reschedule';
        button.classList.add('bg-primary', 'hover:bg-primary/90');
        button.classList.remove('bg-red-500', 'hover:bg-red-600');
    } else {
        fields.classList.add('hidden');
        button.innerText = 'Yes, Cancel';
        button.classList.add('bg-red-500', 'hover:bg-red-600');
        button.classList.remove('bg-primary', 'hover:bg-primary/90');
    }
    document.getElementById('confirmation-modal').style.display = 'flex';
}

// Profile modal population
function openProfileModal(clientId, clientName) {
    fetch(`../api.php?action=get_user_profile&user_id=${clientId}`)
        .then(response => response.json())
        .then(payload => {
            const data = payload.user || {};
            const modal = document.getElementById('profile-modal');
            modal.querySelector('img').src = data.picture || 'img/logo.png';
            modal.querySelector('h3').innerText = data.fullname || clientName;
            modal.querySelector('p.text-gray-400').innerText = '@' + (data.fullname || clientName).toLowerCase().replace(/\s/g, '.');
            const gridItems = modal.querySelectorAll('.grid > div p:nth-child(2)');
            gridItems[0].innerText = data.fullname || 'N/A';
            gridItems[1].innerText = data.created_at ? new Date(data.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';
            gridItems[2].innerText = data.fitness_goals || 'Not set';
            gridItems[3].innerText = (data.membership_status || 'none').charAt(0).toUpperCase() + (data.membership_status || 'none').slice(1);
            gridItems[4].innerText = 'N/A'; // Height
            gridItems[5].innerText = 'N/A'; // Weight
            modal.style.display = 'flex';
        })
        .catch(error => console.error('Error fetching client info:', error));
}

        function toggleTheme() {
            document.documentElement.classList.toggle('dark');
            const lightIcon = document.getElementById('light-icon');
            const darkIcon = document.getElementById('dark-icon');
            if (document.documentElement.classList.contains('dark')) {
                lightIcon.style.display = 'none';
                darkIcon.style.display = 'block';
            } else {
                lightIcon.style.display = 'block';
                darkIcon.style.display = 'none';
            }
        }
        function openModal() {
            document.getElementById('profile-modal').style.display = 'flex';
        }
                function closeModal() {
                    document.getElementById('profile-modal').style.display = 'none';
                }
        function openBlockTimeModal() {
            document.getElementById('block-time-modal').style.display = 'flex';
        }
        function closeBlockTimeModal() {
            document.getElementById('block-time-modal').style.display = 'none';
        }
        function toggleNotifications() {
            const notificationDropdown = document.getElementById('notification-dropdown');
            notificationDropdown.classList.toggle('hidden');
        }
        function toggleAttachmentMenu() {
            const menu = document.getElementById('attachment-menu');
            const emojiPicker = document.getElementById('emoji-picker');
            menu.classList.toggle('hidden');
            if (menu.classList.contains('hidden')) {
                emojiPicker.classList.add('hidden');
            }
        }
        function toggleEmojiPicker() {
            const emojiPicker = document.getElementById('emoji-picker');
            emojiPicker.classList.toggle('hidden');
        }
        function selectEmoji(emoji) {
            const messageInput = document.getElementById('chat-message-input');
            if (!messageInput) return;
            messageInput.value += emoji;
            toggleEmojiPicker();
        }
        function closeConfirmationModal() {
            document.getElementById('confirmation-modal').style.display = 'none';
        }
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('nav a[data-section]').forEach(link => {
                link.addEventListener('click', e => {
                    e.preventDefault();
                    const target = link.getAttribute('data-section');
                    if (!target) return;
                    document.querySelectorAll('main > .section').forEach(sec => sec.classList.add('hidden'));
                    const targetSection = document.querySelector(`#${target}`);
                    if (!targetSection) return;
                    targetSection.classList.remove('hidden');
                    document.querySelectorAll('nav a[data-section]').forEach(l => l.classList.remove('active'));
                    link.classList.add('active');
                });
            });
            const picker = new Litepicker({ 
                element: document.getElementById('custom-date-range'),
                singleMode: false,
                onSelect: function(date1, date2) {
                    const dateRangeText = document.getElementById('date-range-text');
                    dateRangeText.innerText = `${date1.format('MMM D')} - ${date2.format('MMM D, YYYY')}`;
                    const dateRangeDropdown = document.querySelector('[x-data]');
                    if(dateRangeDropdown && dateRangeDropdown.__x) {
                       dateRangeDropdown.__x.data.open = false;
                    }
                }
             });
            const bookingCtx = document.getElementById('bookingChart');
            if (bookingCtx) {
                new Chart(bookingCtx, {
                    type: 'line',
                    data: {
                        labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4', 'Week 5'],
                        datasets: [
                            {
                                label: 'Bookings',
                                data: [65, 59, 80, 81, 56],
                                fill: true,
                                borderColor: REPORT_CHART_COLORS.bookingPrimary,
                                backgroundColor: 'rgba(56, 189, 248, 0.15)',
                                pointBackgroundColor: REPORT_CHART_COLORS.bookingSecondary,
                                pointBorderColor: '#0B1220',
                                pointRadius: 4,
                                pointHoverRadius: 5,
                                tension: 0.35,
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(255, 255, 255, 0.1)' },
                                ticks: { color: '#9CA3AF' }
                            },
                            x: {
                                grid: { color: 'rgba(255, 255, 255, 0.1)' },
                                ticks: { color: '#9CA3AF' }
                            }
                        }
                    }
                });
            }
            const clientCtx = document.getElementById('clientChart');
            if (clientCtx) {
                new Chart(clientCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['18-24', '25-34', '35-44', '45+'],
                        datasets: [{
                            data: [30, 45, 15, 10],
                            backgroundColor: REPORT_CHART_COLORS.demographics,
                            hoverBackgroundColor: REPORT_CHART_COLORS.demographics,
                            borderWidth: 0,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%',
                        plugins: {
                            legend: { display: false },
                            tooltip: { enabled: true },
                        }
                    }
                });
            }
            const monthlyRevenueCtx = document.getElementById('monthlyRevenueChart');
            if (monthlyRevenueCtx) {
                new Chart(monthlyRevenueCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
                        datasets: [{
                            label: 'Revenue',
                            data: [3500, 4200, 3800, 4250.50],
                            backgroundColor: REPORT_CHART_COLORS.revenue,
                            borderColor: REPORT_CHART_COLORS.revenue,
                            borderWidth: 1,
                            borderRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: 'rgba(255, 255, 255, 0.1)'
                                },
                                ticks: {
                                    color: '#9CA3AF',
                                    callback: function(value) {
                                        return '₱' + value;
                                    }
                                }
                            },
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    color: '#9CA3AF'
                                }
                            }
                        }
                    }
                });
            }
            
            // Single fetch for all dashboard data
            fetch('../api.php?action=get_trainer_dashboard')
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error('Error fetching dashboard data:', data.error);
                        return;
                    }

                    // Populate Stats
                    if (document.getElementById('dashboard').classList.contains('section') && !document.getElementById('dashboard').classList.contains('hidden')) {
                        const stats = data.stats;
                        document.getElementById('total-clients-count').innerText = stats.total_clients;
                        document.getElementById('upcoming-sessions-count').innerText = stats.upcoming_sessions;
                        document.getElementById('sessions-today-count').innerText = `${stats.sessions_today} today`;
                        document.getElementById('earnings-this-month').innerText = `₱${stats.earnings_this_month.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                        
                        const satisfactionAvg = stats.satisfaction_avg ? stats.satisfaction_avg.toFixed(1) : '0';
                        const satisfactionCount = stats.satisfaction_count;
                        document.getElementById('client-satisfaction').innerText = `${satisfactionAvg}/5`;
                        document.getElementById('client-satisfaction-reviews').innerText = `Based on ${satisfactionCount} review${satisfactionCount !== 1 ? 's' : ''}`;
                    }

                    // Populate Upcoming Sessions
                    const upcomingSessionsList = document.getElementById('upcoming-sessions-list');
                    const upcomingBookings = data.bookings.filter(b => new Date(b.date) >= new Date() && b.status === 'Confirmed');
                    const pendingBookings = data.bookings.filter(b => b.status === 'Pending');

                    // Populate Booking section
                    const newRequestsContainer = document.getElementById('new-requests-container');
                    const upcomingBookingsContainer = document.getElementById('upcoming-bookings-container');

                    renderBookings(newRequestsContainer, pendingBookings, 'pending');
                    renderBookings(upcomingBookingsContainer, upcomingBookings, 'upcoming');

                    normalizeTrainerClientsAndBookings(data.bookings);
                    hydrateTrainerPhase2Selectors();
                    loadTrainerPhase2Data();

                    // Populate Dashboard Upcoming Sessions (this function now just clears the container)
                    renderDashboardUpcoming(upcomingSessionsList, upcomingBookings.slice(0, 3)); 
                    // The actual rendering logic is now part of the `renderBookings` function,
                    // which is more modular. We can call it for the dashboard list too if we want a consistent look.
                    // For now, we will use the specific dashboard rendering logic inside `renderBookings`.
                    renderBookings(upcomingSessionsList, upcomingBookings.slice(0, 3), 'upcoming');

                    // Populate Notifications
                    const dropdown = document.getElementById('notification-dropdown');
                    const badge = document.getElementById('unread-badge');
                    if (!dropdown || !badge) {
                        console.warn('Notification UI elements are missing.');
                        return;
                    }
                    if (data.notifications.length === 0) {
                        dropdown.innerHTML = `<div class="p-4 text-sm text-gray-400">No new notifications.</div>`;
                        badge.classList.add('hidden');
                    } else {
                        let unreadCount = 0;
                        let notificationHtml = '';
                        data.notifications.forEach(n => {
                            if (!n.is_read) unreadCount++;
                            notificationHtml += `
                                <a href="#" class="flex items-center px-4 py-3 hover:bg-gray-700/50 ${!n.is_read ? 'bg-primary/10' : ''}">
                                    <div class="w-full">
                                        <div class="text-gray-400 text-sm mb-1.5">${n.message}</div>
                                        <div class="text-xs text-gray-500">${new Date(n.created_at).toLocaleString()}</div>
                                    </div>
                                </a>`;
                        });
                        dropdown.innerHTML = notificationHtml;
                        if (unreadCount > 0) {
                            badge.textContent = unreadCount;
                            badge.classList.remove('hidden');
                        } else {
                            badge.classList.add('hidden');
                        }
                    }

                    // Initialize Calendar
                    allBookings = data.bookings;
                    calendarDate = new Date(); // Set to current date
                    updateCalendarWithBookings();

                    // Initialize Chat
                    // chatUsers = data.clients;
                    // renderChatUsers(chatUsers);

                // --- NEW: Fetch and populate Performance Report ---
                fetch('../api.php?action=get_trainer_report_data')
                    .then(response => response.json())
                    .then(reportData => {
                        if (reportData.error) {
                            console.error('Error fetching report data:', reportData.error);
                            return;
                        }

                        // Populate Report Stats
                        document.getElementById('report-total-clients').innerText = reportData.total_clients;
                        document.getElementById('report-sessions-month').innerText = reportData.sessions_this_month;
                        document.getElementById('report-revenue-month').innerText = `₱${(reportData.revenue_this_month || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                        document.getElementById('report-completion-rate').innerText = `${reportData.completion_rate}%`;

                        // Update Bookings Overview Chart
                        const bookingChart = Chart.getChart('bookingChart');
                        if (bookingChart && reportData.bookings_overview) {
                            bookingChart.data.labels = reportData.bookings_overview.map(b => b.title || 'Unknown');
                            bookingChart.data.datasets[0].data = reportData.bookings_overview.map(b => b.count || 0);
                            bookingChart.update(); 
                        }

                        // Update Client Demographics Chart
                        const clientChart = Chart.getChart('clientChart');
                        if (clientChart) {
                            const demoData = reportData.client_demographics;
                            const totalClients = Object.values(demoData).reduce((a, b) => a + b, 0);
                            clientChart.data.labels = Object.keys(demoData);
                            clientChart.data.datasets[0].data = Object.values(demoData);
                            document.getElementById('report-client-demographics-total').innerText = totalClients;
                            // Update legend percentages
                            const legendItems = document.querySelectorAll('#client-demographics-legend li');
                            legendItems.forEach((item, index) => {
                                const label = Object.keys(demoData)[index];
                                const count = demoData[label];
                                const percentage = totalClients > 0 ? ((count / totalClients) * 100).toFixed(0) : 0;
                                const legendDot = item.querySelector('span');
                                if (!legendDot) return;
                                item.innerHTML = `${legendDot.outerHTML}${label || 'N/A'} (${percentage}%)`;
                            });
                            clientChart.update();
                        }

                        // Update Revenue Trend Chart
                        const revenueChart = Chart.getChart('monthlyRevenueChart');
                        if (revenueChart) {
                            const revenueTrend = reportData.revenue_trend;
                            const weekLabels = revenueTrend.map(r => `Week ${r.week}`);
                            const revenueValues = revenueTrend.map(r => r.revenue);
                            
                            revenueChart.data.labels = weekLabels;
                            revenueChart.data.datasets[0].data = revenueValues;
                            revenueChart.update();
                        }
                    }).catch(error => console.error('Error fetching report data:', error));

                })
                .catch(error => console.error('Error fetching dashboard data:', error));

            // Calendar navigation
            document.getElementById('prev-month-btn').addEventListener('click', () => {
                calendarDate.setMonth(calendarDate.getMonth() - 1);
                updateCalendarWithBookings();
            });

            document.getElementById('next-month-btn').addEventListener('click', () => {
                calendarDate.setMonth(calendarDate.getMonth() + 1);
                updateCalendarWithBookings();
            });

            // Attach event listeners for chat here, inside DOMContentLoaded
            const chatSendButton = document.getElementById('chat-send-button');
            if (chatSendButton) chatSendButton.addEventListener('click', sendMessage);

            const chatMessageInput = document.getElementById('chat-message-input');
            if (chatMessageInput) chatMessageInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') { e.preventDefault(); sendMessage(); }
            });

            bindTrainerPhase2Forms();
        });

        // --- NEW: Functions to render booking items ---
        function renderBookings(container, bookings, type) {
            container.innerHTML = ''; // Clear existing content
            if (bookings.length === 0) {
                container.innerHTML = `<p class="text-gray-500 dark:text-gray-400 text-center py-4">No ${type === 'pending' ? 'new requests' : 'upcoming bookings'}.</p>`;
                return;
            }

            bookings.forEach(booking => {
                const bookingDate = new Date(booking.date + 'T' + booking.time);
                const dateDisplay = bookingDate.toLocaleDateString('en-US', { month: 'long', day: 'numeric' });
                const timeDisplay = bookingDate.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });

                const bookingHtml = `
                    <div class="booking-item bg-gray-900/50 p-4 rounded-lg flex items-center justify-between group">
                        <div class="flex items-center space-x-4">
                            <img alt="Client avatar" class="w-12 h-12 rounded-full" src="../${booking.client_picture || 'img/logo.png'}"/>
                            <div>
                                <h3 class="font-semibold text-white">${booking.client_name}</h3>
                                <p class="text-sm text-gray-400">${booking.title}</p>
                                <p class="text-xs text-gray-500 mt-1">${dateDisplay} at ${timeDisplay}</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-2 opacity-0 group-hover:opacity-100 transition-opacity">
                            ${type === 'pending' ? `
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="accept">
                                <input type="hidden" name="booking_id" value="${booking.id}">
                                <button type="submit" class="p-2 rounded-full bg-green-500/20 text-green-400 hover:bg-green-500/40" title="Accept">
                                    <span class="material-icons text-xl">check</span>
                                </button>
                            </form>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="decline">
                                <input type="hidden" name="booking_id" value="${booking.id}">
                                <button type="submit" class="p-2 rounded-full bg-red-500/20 text-red-400 hover:bg-red-500/40" title="Decline">
                                    <span class="material-icons text-xl">close</span>
                                </button>
                            </form>
                            ` : `
                            <button class="p-2 rounded-full bg-blue-500/20 text-blue-400 hover:bg-blue-500/40" onclick="openConfirmationModal('reschedule', ${booking.id}, '${booking.client_name}')" title="Reschedule">
                                <span class="material-icons text-xl">edit_calendar</span>
                            </button>
                            <button class="p-2 rounded-full bg-red-500/20 text-red-400 hover:bg-red-500/40" onclick="openConfirmationModal('cancel', ${booking.id}, '${booking.client_name}')" title="Cancel">
                                <span class="material-icons text-xl">cancel</span>
                            </button>
                            `}
                        </div>
                    </div>
                `;
                container.insertAdjacentHTML('beforeend', bookingHtml);
            });
        }

        function renderDashboardUpcoming(container, bookings) {
            container.innerHTML = ''; // Clear static content
            if (bookings.length === 0) {
                container.innerHTML = '<p class="text-gray-500 dark:text-gray-400">No upcoming sessions.</p>';
                return;
            }
            // The logic to create and append sessionHtml is now handled inside the main fetch block
            // to avoid duplicating code. This function now just serves as a clear placeholder.
        }
        // --- END NEW ---

        // Calendar navigation
        const prevMonthBtn = document.getElementById('prev-month-btn');
        if (prevMonthBtn) {
            prevMonthBtn.addEventListener('click', () => {
                calendarDate.setMonth(calendarDate.getMonth() - 1);
                updateCalendarWithBookings();
            });
        }
        const nextMonthBtn = document.getElementById('next-month-btn');
        if (nextMonthBtn) {
            nextMonthBtn.addEventListener('click', () => {
                calendarDate.setMonth(calendarDate.getMonth() + 1);
                updateCalendarWithBookings();
            });
        }
        function setDateRange(range) {
            const dateRangeText = document.getElementById('date-range-text');
            if (range === 'daily') {
                dateRangeText.innerText = 'Today';
            } else if (range === 'weekly') {
                dateRangeText.innerText = 'This Week';
            } else if (range === 'monthly') {
                dateRangeText.innerText = 'This Month';
            }
        }

        function renderCalendar(bookedDates = []) {
            const calendarContainer = document.querySelector('#calendar-container');
            const monthYearEl = document.getElementById('calendar-month-year');
            if (!calendarContainer || !monthYearEl) return;
        
            const month = calendarDate.getMonth();
            const year = calendarDate.getFullYear();
        
            monthYearEl.textContent = `${calendarDate.toLocaleString('default', { month: 'long' })} ${year}`;
        
            const firstDayOfMonth = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();
        
            calendarContainer.innerHTML = '';
        
            // Add empty cells for days before the 1st of the month
            for (let i = 0; i < firstDayOfMonth; i++) {
                calendarContainer.insertAdjacentHTML('beforeend', '<div></div>');
            }
        
            // Add day cells
            for (let day = 1; day <= daysInMonth; day++) {
                const today = new Date();
                const isToday = today.getDate() === day && today.getMonth() === month && today.getFullYear() === year;
                const hasBooking = bookedDates.includes(day);
        
                let dayClass = 'h-10 w-10 flex items-center justify-center rounded-full text-sm relative transition-colors duration-300';
        
                if (isToday) {
                    dayClass += ' bg-primary text-white font-bold';
                } else if (hasBooking) {
                    dayClass += ' bg-primary/20 text-white hover:bg-primary/40';
                } else {
                    dayClass += ' text-gray-900 dark:text-white hover:bg-gray-700/50';
                }
        
                // Add a dot for bookings if it's not today's date
                const bookingIndicator = hasBooking && !isToday ? '<div class="absolute bottom-1.5 w-1.5 h-1.5 bg-primary rounded-full"></div>' : '';
        
                calendarContainer.insertAdjacentHTML('beforeend', `<div class="${dayClass}">${day}${bookingIndicator}</div>`);
            }
        }

        function updateCalendarWithBookings() {
            const currentMonth = calendarDate.getMonth();
            const currentYear = calendarDate.getFullYear();
            const bookedDatesForMonth = allBookings
                .filter(b => {
                    if (b.status !== 'Confirmed') return false;
                    const bookingDate = new Date(b.date);
                    return bookingDate.getFullYear() === currentYear && bookingDate.getMonth() === currentMonth;
                })
                .map(b => new Date(b.date).getDate());
            
            const uniqueBookedDates = [...new Set(bookedDatesForMonth)];
            renderCalendar(uniqueBookedDates);
        }

        let chatUsers = [];
        let activeChatUserId = null;

        function resolveAvatar(path) {
            if (!path) return '../img/logo.png';
            if (path.startsWith('http://') || path.startsWith('https://')) return path;
            if (path.startsWith('../')) return path;
            return `../${path}`;
        }

        function getRolePill(user) {
            const role = (user.role || user.user_role || '').toLowerCase();
            if (role === 'admin') {
                return '<span class="text-[10px] uppercase tracking-wide px-2 py-0.5 rounded-full bg-red-500/20 text-red-300 border border-red-500/30">Admin</span>';
            }
            if (role === 'trainer') {
                return '<span class="text-[10px] uppercase tracking-wide px-2 py-0.5 rounded-full bg-blue-500/20 text-blue-300 border border-blue-500/30">Trainer</span>';
            }
            return '<span class="text-[10px] uppercase tracking-wide px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">Customer</span>';
        }

        function renderChatUsers(users) {
            const chatUsersList = document.getElementById('chat-users-list');
            if (!chatUsersList) return;
            chatUsersList.innerHTML = '';

            const sortedUsers = [...users].sort((a, b) => {
                const aTime = a.last_message_time ? new Date(a.last_message_time).getTime() : 0;
                const bTime = b.last_message_time ? new Date(b.last_message_time).getTime() : 0;
                return bTime - aTime;
            });

            sortedUsers.forEach(user => {
                const userElement = document.createElement('div');
                userElement.className = `flex items-center gap-3 p-3 rounded-xl cursor-pointer border transition ${user.id == activeChatUserId ? 'bg-primary/20 border-primary/50' : 'bg-gray-900/40 border-gray-700/40 hover:bg-gray-800/60'}`;
                userElement.dataset.userId = user.id;

                const lastMessage = user.last_message ? user.last_message : 'No messages yet.';
                const lastMessageTime = user.last_message_time ? new Date(user.last_message_time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
                const unreadCount = user.unread_count > 0 ? `<span class="bg-primary text-white text-xs font-bold rounded-full min-w-5 h-5 px-1 flex items-center justify-center">${user.unread_count}</span>` : '';
                const isOnline = user.last_seen && (Date.now() - new Date(user.last_seen).getTime() < 300000);

                userElement.innerHTML = `
                    <div class="relative shrink-0">
                        <img alt="User avatar" class="w-11 h-11 rounded-full object-cover ring-2 ring-primary/20" src="${resolveAvatar(user.picture)}"/>
                        ${isOnline ? '<span class="absolute bottom-0 right-0 block h-3 w-3 rounded-full bg-green-500 border-2 border-gray-900"></span>' : ''}
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="font-semibold text-white truncate">${user.fullname}</h4>
                            <span class="text-xs text-gray-400">${lastMessageTime}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 mt-1">
                            <p class="text-sm text-gray-400 truncate">${lastMessage}</p>
                            ${unreadCount}
                        </div>
                        <div class="mt-1">${getRolePill(user)}</div>
                    </div>
                `;

                userElement.addEventListener('click', () => selectChatUser(user));
                chatUsersList.appendChild(userElement);
            });
        }

        function selectChatUser(user) {
            if (!user) return;
            activeChatUserId = user.id;

            document.getElementById('chat-placeholder').classList.add('hidden');
            const chatConversation = document.getElementById('chat-conversation');
            chatConversation.classList.remove('hidden');

            const chatHeader = document.getElementById('chat-header');
            const isOnline = user.last_seen && (new Date().getTime() - new Date(user.last_seen).getTime() < 300000);
            chatHeader.innerHTML = `
                <div class="flex items-center space-x-3">
                    <img alt="User avatar" class="w-10 h-10 rounded-full object-cover ring-2 ring-primary/20" src="${resolveAvatar(user.picture)}"/>
                    <div>
                        <h4 class="font-semibold text-white">${user.fullname}</h4>
                        <div class="flex items-center gap-2">
                            <p class="text-xs ${isOnline ? 'text-green-400' : 'text-gray-500'}">${isOnline ? 'Online' : 'Offline'}</p>
                            ${getRolePill(user)}
                        </div>
                    </div>
                </div>
            `;

            // Re-render user list to highlight the active one
            renderChatUsers(chatUsers);
            fetchAndRenderMessages(user.id);

            // Mark messages as read
            if (user.unread_count > 0) {
                markMessagesAsRead(user.id);
            }
        }
        
        function markMessagesAsRead(fromUserId) {
            const payload = new FormData();
            payload.append('action', 'mark_chat_read');
            payload.append('from_user_id', fromUserId);
            payload.append('csrf_token', '<?php echo isset($_SESSION["csrf_token"]) ? $_SESSION["csrf_token"] : "" ?>');
    
            fetch('../api.php', {
                method: 'POST',
                body: payload
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Visually update the unread count in the UI
                    const userInList = chatUsers.find(u => u.id == fromUserId);
                    if (userInList) {
                        userInList.unread_count = 0;
                        renderChatUsers(chatUsers);
                    }
                }
            })
            .catch(error => console.error('Error marking messages as read:', error));
        }

        function fetchAndRenderMessages(userId) {
            fetch(`../api.php?action=get_chat_messages_for_user&user_id=${userId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error('Error fetching messages:', data.error);
                        return;
                    }
                    renderChatMessages(data.messages);
                })
                .catch(error => console.error('Error fetching messages:', error));
        }

        function renderChatMessages(messages) {
            const messagesContainer = document.getElementById('chat-messages');
            if (!messagesContainer) return;
            messagesContainer.innerHTML = '';
            const currentUserId = <?php echo $trainer_id; ?>;

            messages.forEach(msg => {
                const messageElement = document.createElement('div');
                const isMine = msg.from_user_id == currentUserId;
                const msgTime = new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                
                let content = '';
                if (isMine) {
                    content = `
                        <div class="flex items-end justify-end gap-2">
                            <span class="text-xs text-gray-500">${msgTime}</span>
                            <div class="bg-primary p-3 rounded-2xl rounded-br-md max-w-xs shadow-lg shadow-primary/20">
                                <p class="text-white">${msg.message}</p>
                            </div>
                        </div>
                    `;
                } else {
                    const user = chatUsers.find(u => u.id == msg.from_user_id);
                    content = `
                        <div class="flex items-end gap-2">
                            <img alt="User avatar" class="w-8 h-8 rounded-full object-cover" src="${resolveAvatar(user ? user.picture : '')}"/>
                            <div class="bg-gray-800 p-3 rounded-2xl rounded-bl-md max-w-xs border border-gray-700/70">
                                <p class="text-white text-sm">${msg.message}</p>
                            </div>
                            <span class="text-xs text-gray-500">${msgTime}</span>
                        </div>
                    `;
                }
                messageElement.innerHTML = content;
                messagesContainer.appendChild(messageElement);
            });
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }

        function sendMessage() {
            const input = document.getElementById('chat-message-input');
            const message = input.value.trim();
            if (!message || !activeChatUserId) return;

            const payload = new FormData();
            payload.append('action', 'send_message');
            payload.append('to_user_id', activeChatUserId);
            payload.append('message', message);
            payload.append('csrf_token', '<?php echo isset($_SESSION["csrf_token"]) ? $_SESSION["csrf_token"] : "" ?>');


            fetch('../api.php', {
                method: 'POST',
                body: payload
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    input.value = '';
                    // Add message to UI immediately for better UX
                    const messagesContainer = document.getElementById('chat-messages');
                    const messageElement = document.createElement('div');
                    messageElement.innerHTML = `
                        <div class="flex items-end justify-end gap-2">
                            <span class="text-xs text-gray-500">${new Date(data.message.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</span>
                            <div class="bg-primary p-3 rounded-2xl rounded-br-md max-w-xs shadow-lg shadow-primary/20">
                                <p class="text-white">${data.message.message}</p>
                            </div>
                        </div>
                    `;
                    messagesContainer.appendChild(messageElement);
                    messagesContainer.scrollTop = messagesContainer.scrollHeight;

                    // Also update the contact list with the new last message
                    const contact = chatUsers.find(u => u.id == activeChatUserId);
                    if(contact) {
                        contact.last_message = data.message.message;
                        contact.last_message_time = data.message.created_at;
                        // Move contact to top
                        chatUsers = chatUsers.filter(u => u.id != activeChatUserId);
                        chatUsers.unshift(contact);
                        renderChatUsers(chatUsers);
                    }

                } else {
                    console.error('Failed to send message:', data.error);
                    // Optionally show an error to the user
                }
            })
            .catch(error => console.error('Error sending message:', error));
        }
        
        function loadChatContacts() {
            fetch('../api.php?action=get_chat_contacts')
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error('Error fetching chat contacts:', data.error);
                        return;
                    }
                    chatUsers = Array.isArray(data.contacts) ? data.contacts : [];
                    renderChatUsers(chatUsers);
                })
                .catch(error => console.error('Error fetching chat contacts:', error));
        }

        function filterChatContacts(query) {
            const normalized = (query || '').trim().toLowerCase();
            if (!normalized) {
                renderChatUsers(chatUsers);
                return;
            }

            const filtered = chatUsers.filter(user => {
                const name = (user.fullname || '').toLowerCase();
                const role = (user.role || user.user_role || '').toLowerCase();
                const lastMessage = (user.last_message || '').toLowerCase();
                return name.includes(normalized) || role.includes(normalized) || lastMessage.includes(normalized);
            });

            renderChatUsers(filtered);
        }

        let lastNotificationSoundAt = 0;
        const notificationSoundCooldownMs = 3000;

        function playNotificationSound() {
            const now = Date.now();
            if (now - lastNotificationSoundAt < notificationSoundCooldownMs) return;
            try {
                const audio = new Audio('../assets/sounds/notification.mp3');
                audio.volume = 0.7;
                audio.play().then(() => {
                    lastNotificationSoundAt = now;
                }).catch(() => {
                    // Autoplay may be blocked before user interaction.
                });
            } catch (e) {
                console.error('Notification sound error:', e);
            }
        }

        window.playTrainerNotificationSound = playNotificationSound;

        document.addEventListener('DOMContentLoaded', function () {
            loadChatContacts();

            const chatSearchInput = document.getElementById('chat-search-input');
            if (chatSearchInput) {
                chatSearchInput.addEventListener('input', (e) => filterChatContacts(e.target.value));
            }
            
            // Setup SSE for real-time updates
            const sse = new EventSource(`../api.php?action=sse_stream&last_chat_id=0&last_notif_id=0`);

            sse.addEventListener('new_chat_message', function(event) {
                const message = JSON.parse(event.data);
                
                // If the message is for the currently active chat, append it
                if (message.from_user_id == activeChatUserId) {
                    const messagesContainer = document.getElementById('chat-messages');
                    const messageElement = document.createElement('div');
                    const user = chatUsers.find(u => u.id == message.from_user_id);
                    messageElement.innerHTML = `
                        <div class="flex items-end gap-2">
                            <img alt="User avatar" class="w-8 h-8 rounded-full object-cover" src="${resolveAvatar(user ? user.picture : '')}"/>
                            <div class="bg-gray-800 p-3 rounded-2xl rounded-bl-md max-w-xs border border-gray-700/70">
                                <p class="text-white text-sm">${message.message}</p>
                            </div>
                            <span class="text-xs text-gray-500">${new Date(message.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</span>
                        </div>
                    `;
                    messagesContainer.appendChild(messageElement);
                    messagesContainer.scrollTop = messagesContainer.scrollHeight;
                    // Mark as read since user is viewing the chat
                    markMessagesAsRead(message.from_user_id);
                }

                // Update the contact list
                const contact = chatUsers.find(u => u.id == message.from_user_id);
                if (contact) {
                    contact.last_message = message.message;
                    contact.last_message_time = message.created_at;
                    if (message.from_user_id != activeChatUserId) {
                        contact.unread_count = (contact.unread_count || 0) + 1;
                        playNotificationSound();
                    }
                    // Move contact to top
                    chatUsers = chatUsers.filter(u => u.id != message.from_user_id);
                    chatUsers.unshift(contact);
                    renderChatUsers(chatUsers);
                }
            });

            sse.addEventListener('new_notification', function() {
                playNotificationSound();
                if (typeof window.refreshTrainerNotifications === 'function') {
                    window.refreshTrainerNotifications();
                }
            });

            sse.addEventListener('error', function(event) {
                console.error('SSE Error:', event);
                sse.close();
            });

        });

        

    </script>
    <style>
        /* Custom styles from customerdash.php are now in assets/style.css */
        /* Keeping some specific styles for the trainer dashboard if needed */
        .section {
            /* Styles for section if any */
        }

        /* The main glassmorphism and background styles are now in style.css */
        /* We can override or add trainer-specific styles here */
        .glassmorphism {
            /* The base is in style.css, but we can tweak it. */
            /* For example, a slightly different color for the trainer dash */
            background-color: rgba(28, 25, 23, 0.6);
        }

        .typing-indicator span {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #9CA3AF;
            animation: typing 1.2s infinite;
        }
        .typing-indicator span:nth-child(2) {
            animation-delay: 0.2s;
        }
        .typing-indicator span:nth-child(3) {
            animation-delay: 0.4s;
        }
        @keyframes typing {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-5px);
            }
        }
        #emoji-picker {
            bottom: 6rem;
            left: 1rem;
        }
        .chart-legend li span {
            display: inline-block;
            width: 12px;
            height: 12px;
            margin-right: 8px;
            border-radius: 2px;
        }

        .trainer-shell {
            min-height: 100vh;
            background:
                radial-gradient(1200px 600px at 0% 0%, rgba(249, 115, 22, 0.08), transparent 60%),
                radial-gradient(900px 500px at 100% 0%, rgba(234, 88, 12, 0.07), transparent 60%),
                #050505;
        }

        .trainer-sidebar {
            background: linear-gradient(180deg, rgba(58, 16, 0, 0.95), rgba(21, 5, 0, 0.95), rgba(0, 0, 0, 0.95));
            border-right: 1px solid rgba(249, 115, 22, 0.2);
            box-shadow: 10px 0 40px -10px rgba(234, 88, 12, 0.15);
        }

        .trainer-nav-link {
            color: #a8a29e;
            border: 1px solid transparent;
            transition: all 0.25s ease;
        }

        .trainer-nav-link:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.04);
        }

        .trainer-nav-link.active {
            color: #fff;
            background: rgba(249, 115, 22, 0.10);
            border-color: rgba(249, 115, 22, 0.22);
            box-shadow: 0 0 20px -8px rgba(249, 115, 22, 0.25);
        }

        .trainer-card {
            border: 1px solid rgba(249, 115, 22, 0.16);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }

        .trainer-panel {
            background: linear-gradient(180deg, rgba(10, 10, 10, 0.92), rgba(5, 5, 5, 0.92));
            box-shadow: 0 24px 50px -30px rgba(0, 0, 0, 0.8);
        }

        .trainer-panel h2 {
            letter-spacing: -0.02em;
        }

        .trainer-panel input,
        .trainer-panel textarea,
        .trainer-panel select {
            border-color: rgba(255, 255, 255, 0.08);
            background-color: rgba(255, 255, 255, 0.03);
        }

        .trainer-panel button:hover {
            transition: all 0.2s ease;
        }

        .trainer-panel [class*='bg-gray-900/50'] {
            border: 1px solid rgba(255, 255, 255, 0.06);
            background: linear-gradient(180deg, rgba(20, 20, 20, 0.7), rgba(12, 12, 12, 0.7));
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
    const bell = document.getElementById('notification-bell');
    const dropdown = document.getElementById('notification-dropdown');
    const list = document.getElementById('notification-list');
    const badge = document.getElementById('unread-badge');
    let previousUnreadCount = null;
    if (!bell || !dropdown || !list || !badge) return;

    // Toggle dropdown on click
    bell.addEventListener('click', function() {
        dropdown.classList.toggle('hidden');
        if (!dropdown.classList.contains('hidden')) {
            fetchNotifications();
        }
    });

    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
        if (!bell.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });

    function fetchNotifications() {
        fetch('get_trainer_notifications.php')
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    list.innerHTML = '<li class="p-4 text-gray-400">Error loading notifications.</li>';
                    return;
                }
                renderNotifications(data.notifications);
            })
            .catch(err => console.error('Fetch error:', err));
    }

            window.refreshTrainerNotifications = fetchNotifications;

    function renderNotifications(notifications) {
        list.innerHTML = '';
        let unreadCount = 0;
        notifications.forEach(notif => {
            const isRead = notif.is_read ? 'bg-gray-800' : 'bg-gray-700';
            unreadCount += notif.is_read ? 0 : 1;
            list.innerHTML += `
                <li class="${isRead} p-4 border-b border-gray-700 cursor-pointer hover:bg-gray-600">
                    <p class="text-sm">${notif.message}</p>
                    <span class="text-xs text-gray-400">${new Date(notif.created_at).toLocaleString()}</span>
                </li>
            `;
        });
        badge.textContent = unreadCount;
        badge.classList.toggle('hidden', unreadCount === 0);

        if (previousUnreadCount !== null && unreadCount > previousUnreadCount && typeof window.playTrainerNotificationSound === 'function') {
            window.playTrainerNotificationSound();
        }
        previousUnreadCount = unreadCount;
    }

    // Initial fetch
    fetchNotifications();

    // Poll every 30 seconds for new notifications
    setInterval(fetchNotifications, 30000);
});
    </script>    
</head>
<body class="font-sans spotlight-bg">
    <div class="flex h-screen trainer-shell">
        <aside class="w-64 p-6 flex flex-col justify-between h-screen sticky top-0 overflow-y-auto trainer-sidebar">
            <div>
                <div class="flex items-center mb-10">
                    <img src="../img/logo.png" alt="Verso Gym Logo" class="w-12 h-12 inline-block">
                    <h1 class="text-2xl font-bold text-white ml-3">Verso Gym</h1>
                </div>
                <nav class="space-y-3">
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl active" href="#" data-section="dashboard">
                        <span class="material-icons">dashboard</span>
                        <span class="ml-4">Dashboard</span>
                    </a>
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="#" data-section="chat">
                        <span class="material-icons">chat</span>
                        <span class="ml-4">Chat</span>
                    </a>
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="#" data-section="booking">
                        <span class="material-icons">book_online</span>
                        <span class="ml-4">Booking</span>
                    </a>
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="#" data-section="notification">
                        <span class="material-icons">notifications</span>
                        <span class="ml-4">Notification</span>
                    </a>
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="#" data-section="admin-report">
                        <span class="material-icons">admin_panel_settings</span>
                        <span class="ml-4">Admin Report</span>
                    </a>
                    <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="#" data-section="profile">
                        <span class="material-icons">person</span>
                        <span class="ml-4">Profile</span>
                    </a>
                </nav>
            </div>
            <div>
                <a class="nav-link trainer-nav-link flex items-center p-3 rounded-xl" href="../backend/trainerdashbackend/logout.php">
                    <span class="material-icons">logout</span>
                    <span class="ml-4">Logout</span>
                </a>
            </div>
        </aside>
        <main class="flex-1 p-8 overflow-y-auto">
            <section id="dashboard" class="section">
                <header class="flex justify-between items-center mb-8">
                    <h2 class="text-3xl font-bold text-white">Welcome, Trainer!</h2>
                    <div class="flex items-center space-x-4">
                        <div class="relative">
                            <span class="material-icons absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                            <input class="bg-stone-800/50 border-none rounded-full pl-10 pr-4 py-2 text-white focus:ring-primary focus:ring-2" placeholder="Search..." type="text"/>
                        </div>
                        <div class="relative">
    <button id="notification-bell" class="text-gray-400 hover:text-white relative">
        <span class="material-icons">notifications</span>
        <span id="unread-badge" class="absolute top-0 right-0 bg-red-500 text-white text-xs rounded-full px-1 hidden">0</span>
    </button>
    <div id="notification-dropdown" class="absolute right-0 mt-2 w-80 bg-gray-800 rounded-lg shadow-lg overflow-hidden z-50 hidden">
        <div class="p-4 border-b border-gray-700">
            <h3 class="text-lg font-semibold">Notifications</h3>
        </div>
        <ul id="notification-list" class="max-h-96 overflow-y-auto"></ul>
        <div class="p-4 border-t border-gray-700 text-center">
            <a href="#" class="text-primary hover:underline">View All</a>
        </div>
    </div>
</div>
                        <button class="p-2 text-gray-400 hover:text-primary" onclick="toggleTheme()">
                            <span class="material-icons" id="light-icon" style="display: none;">light_mode</span>
                            <span class="material-icons" id="dark-icon">dark_mode</span>
                        </button>
                        <div class="flex items-center space-x-2">
                            <img alt="Trainer avatar" class="w-10 h-10 rounded-full" src="<?php echo htmlspecialchars(trainer_asset_url($trainer_picture)); ?>"/>
                            <div class="text-right hidden md:block">
                                <p class="text-sm font-semibold text-white"><?php echo htmlspecialchars($trainer_fullname); ?></p>
                                <p class="text-xs text-gray-400">Trainer</p>
                            </div>
                        </div>
                    </div>
                </header>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-white">Total Clients</h3>
                            <span class="material-icons text-primary">people</span>
                        </div>
                        <p class="text-3xl font-bold text-white" id="total-clients-count">0</p>
                        <p class="text-sm text-gray-400">Confirmed clients</p>
                    </div>
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Upcoming Sessions</h3>
                            <span class="material-icons text-primary">event</span>
                        </div>
                        <p class="text-3xl font-bold text-gray-900 dark:text-white" id="upcoming-sessions-count">0</p>
                        <p class="text-sm text-yellow-500" id="sessions-today-count">0 today</p>
                    </div>
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Earnings This Month</h3>
                            <span class="material-icons text-primary">attach_money</span>
                        </div>
                        <p class="text-3xl font-bold text-gray-900 dark:text-white" id="earnings-this-month">₱0.00</p>
                        <p class="text-sm text-gray-400">Based on completed bookings</p>
                    </div>
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Client Satisfaction</h3>
                            <span class="material-icons text-primary">star</span>
                        </div>
                        <p class="text-3xl font-bold text-gray-900 dark:text-white" id="client-satisfaction">0/5</p>
                        <p class="text-sm text-blue-500" id="client-satisfaction-reviews">Based on 0 reviews</p>
                    </div>
                </div>
                <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20 mb-8">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h3 class="text-xl font-semibold text-white">Phase 2 Trainer Tools</h3>
                        <p id="trainer-phase2-action-status" class="text-sm text-gray-400">Manage templates, progress, attendance, and follow-ups.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                        <div class="bg-gray-900/50 rounded-lg p-4 border border-white/10">
                            <p class="text-sm text-gray-400">Weekly Gross</p>
                            <p id="trainer-phase2-weekly-gross" class="text-2xl font-bold text-white">₱0.00</p>
                        </div>
                        <div class="bg-gray-900/50 rounded-lg p-4 border border-white/10">
                            <p class="text-sm text-gray-400">Weekly Est. Payout</p>
                            <p id="trainer-phase2-weekly-payout" class="text-2xl font-bold text-white">₱0.00</p>
                        </div>
                        <div class="bg-gray-900/50 rounded-lg p-4 border border-white/10">
                            <p class="text-sm text-gray-400">Monthly Gross</p>
                            <p id="trainer-phase2-monthly-gross" class="text-2xl font-bold text-white">₱0.00</p>
                        </div>
                        <div class="bg-gray-900/50 rounded-lg p-4 border border-white/10">
                            <p class="text-sm text-gray-400">Monthly Est. Payout</p>
                            <p id="trainer-phase2-monthly-payout" class="text-2xl font-bold text-white">₱0.00</p>
                        </div>
                    </div>
                    <p id="trainer-phase2-commission-rate" class="text-xs text-gray-500 mb-6">Commission Rate: 0%</p>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
                        <div class="bg-gray-900/40 rounded-lg p-4 border border-white/10">
                            <h4 class="text-lg font-semibold text-white mb-3">Session Templates</h4>
                            <form id="trainer-phase2-template-form" class="space-y-3 mb-4">
                                <input type="hidden" name="template_id" value="0" />
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <input name="template_name" type="text" placeholder="Template name" class="bg-gray-800 border-gray-700 rounded-lg text-white" required />
                                    <select name="category" class="bg-gray-800 border-gray-700 rounded-lg text-white">
                                        <option value="strength">Strength</option>
                                        <option value="cardio">Cardio</option>
                                        <option value="rehab">Rehab</option>
                                        <option value="custom" selected>Custom</option>
                                    </select>
                                </div>
                                <textarea name="workout_plan_json" rows="4" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder='Workout plan JSON (example: {"warmup":["5 min walk"]})' required></textarea>
                                <div class="flex items-center justify-between">
                                    <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-gray-600 bg-gray-700" />
                                        Active
                                    </label>
                                    <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90">Save Template</button>
                                </div>
                            </form>
                            <div id="trainer-phase2-template-list" class="space-y-2 max-h-56 overflow-y-auto"></div>
                        </div>

                        <div class="bg-gray-900/40 rounded-lg p-4 border border-white/10">
                            <h4 class="text-lg font-semibold text-white mb-3">Workload (Next 14 Days)</h4>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left">
                                    <thead>
                                        <tr class="text-xs text-gray-400 border-b border-gray-800">
                                            <th class="py-2">Date</th>
                                            <th class="py-2">Total</th>
                                            <th class="py-2">Confirmed</th>
                                            <th class="py-2">Capacity</th>
                                            <th class="py-2">Risk</th>
                                        </tr>
                                    </thead>
                                    <tbody id="trainer-phase2-workload-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                        <div class="bg-gray-900/40 rounded-lg p-4 border border-white/10">
                            <h4 class="text-lg font-semibold text-white mb-3">Add Progress Note</h4>
                            <form id="trainer-phase2-progress-form" class="space-y-3 mb-4">
                                <input type="hidden" name="note_id" value="0" />
                                <select name="client_user_id" class="trainer-phase2-client-select w-full bg-gray-800 border-gray-700 rounded-lg text-white" required></select>
                                <select name="booking_id" class="trainer-phase2-booking-select w-full bg-gray-800 border-gray-700 rounded-lg text-white" data-include-all-statuses="1"></select>
                                <input name="session_date" type="date" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" required />
                                <select name="attendance_status" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white">
                                    <option value="Attended">Attended</option>
                                    <option value="NoShow">No Show</option>
                                    <option value="Rescheduled">Rescheduled</option>
                                </select>
                                <textarea name="progress_notes" rows="3" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder="Progress notes"></textarea>
                                <textarea name="before_metrics_json" rows="2" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder='Before metrics JSON (example: {"weight":70})'>{}</textarea>
                                <textarea name="after_metrics_json" rows="2" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder='After metrics JSON (example: {"weight":69.5})'>{}</textarea>
                                <button type="submit" class="w-full px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90">Save Note</button>
                            </form>
                            <div id="trainer-phase2-progress-list" class="space-y-2 max-h-56 overflow-y-auto"></div>
                        </div>

                        <div class="bg-gray-900/40 rounded-lg p-4 border border-white/10">
                            <h4 class="text-lg font-semibold text-white mb-3">Mark Attendance</h4>
                            <form id="trainer-phase2-attendance-form" class="space-y-3 mb-4">
                                <select name="booking_id" class="trainer-phase2-booking-select w-full bg-gray-800 border-gray-700 rounded-lg text-white" data-include-all-statuses="0" required></select>
                                <select name="attendance_status" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white">
                                    <option value="Attended">Attended</option>
                                    <option value="NoShow">No Show</option>
                                    <option value="Rescheduled">Rescheduled</option>
                                </select>
                                <textarea name="progress_notes" rows="4" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder="Optional attendance note"></textarea>
                                <button type="submit" class="w-full px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90">Update Attendance</button>
                            </form>
                            <p class="text-xs text-gray-500">Attended sessions will auto-create a follow-up task.</p>
                        </div>

                        <div class="bg-gray-900/40 rounded-lg p-4 border border-white/10">
                            <h4 class="text-lg font-semibold text-white mb-3">Create Follow-up Task</h4>
                            <form id="trainer-phase2-followup-form" class="space-y-3 mb-4">
                                <input type="hidden" name="task_id" value="0" />
                                <select name="client_user_id" class="trainer-phase2-client-select w-full bg-gray-800 border-gray-700 rounded-lg text-white" required></select>
                                <select name="booking_id" class="trainer-phase2-booking-select w-full bg-gray-800 border-gray-700 rounded-lg text-white" data-include-all-statuses="1"></select>
                                <input name="title" type="text" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder="Task title" required />
                                <textarea name="description" rows="3" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" placeholder="Description"></textarea>
                                <input name="due_date" type="date" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white" />
                                <select name="status" class="w-full bg-gray-800 border-gray-700 rounded-lg text-white">
                                    <option value="Open">Open</option>
                                    <option value="Done">Done</option>
                                    <option value="Cancelled">Cancelled</option>
                                </select>
                                <button type="submit" class="w-full px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90">Save Task</button>
                            </form>
                            <div id="trainer-phase2-task-list" class="space-y-2 max-h-56 overflow-y-auto"></div>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="glassmorphism trainer-card p-6 rounded-xl lg:col-span-2 border-2 border-orange-500/20">
                        <h3 class="text-xl font-semibold mb-4 text-gray-900 dark:text-white">Upcoming Sessions</h3>
                        <div class="space-y-4" id="upcoming-sessions-list">
                            <div class="flex items-center justify-between p-4 bg-gray-200 dark:bg-gray-800 rounded-lg">
                                <div class="flex items-center space-x-4">
                                    <img alt="Client avatar" class="w-12 h-12 rounded-full" src="https://lh3.googleusercontent.com/aida-public/AB6AXuBIKhOpo092OI-vqEg2XaqPz4R3evrLyheh67Oj1Bztml5mhZL_JC54rR9psvqqtVOgMl6nisczGMwfwZxyskE1lIFms4W--UdEVpPK1BCrjiOXh9s7Sk_f604y7gy6RDiEp1upjrUuYGw08Ns5vMnz0QXn99RE7PC5EqBld7zORmRJM6xo9EgXvgOjLNufAiymhJ9m9V9ltdIdGtxZ31vUOomdhLQeblHKHkXUJ0YI3OgigLbXoGcF528xyY9oNkQA4YtNSR2U7FM"/>
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-white">Justine Soliman</p>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Weight Training</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Today</p>
                                    <p class="font-semibold text-gray-900 dark:text-white">10:00 AM</p>
                                </div>
                                <button class="p-2 text-primary hover:text-primary/80" onclick="openModal()">
                                    <span class="material-icons">info</span>
                                </button>
                            </div>
                            <div class="flex items-center justify-between p-4 bg-gray-200 dark:bg-gray-800 rounded-lg">
                                <div class="flex items-center space-x-4">
                                    <img alt="Client avatar" class="w-12 h-12 rounded-full" src="https://lh3.googleusercontent.com/aida-public/AB6AXuBIKhOpo092OI-vqEg2XaqPz4R3evrLyheh67Oj1Bztml5mhZL_JC54rR9psvqqtVOgMl6nisczGMwfwZxyskE1lIFms4W--UdEVpPK1BCrjiOXh9s7Sk_f604y7gy6RDiEp1upjrUuYGw08Ns5vMnz0QXn99RE7PC5EqBld7zORmRJM6xo9EgXvgOjLNufAiymhJ9m9V9ltdIdGtxZ31vUOomdhLQeblHKHkXUJ0YI3OgigLbXoGcF528xyY9oNkQA4YtNSR2U7FM"/>
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-white">Mark Johnson</p>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Cardio Session</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Tomorrow</p>
                                    <p class="font-semibold text-gray-900 dark:text-white">2:00 PM</p>
                                </div>
                                <button class="p-2 text-primary hover:text-primary/80" onclick="openModal()">
                                    <span class="material-icons">info</span>
                                </button>
                            </div>
                            <div class="flex items-center justify-between p-4 bg-gray-200 dark:bg-gray-800 rounded-lg">
                                <div class="flex items-center space-x-4">
                                    <img alt="Client avatar" class="w-12 h-12 rounded-full" src="https://lh3.googleusercontent.com/aida-public/AB6AXuBIKhOpo092OI-vqEg2XaqPz4R3evrLyheh67Oj1Bztml5mhZL_JC54rR9psvqqtVOgMl6nisczGMwfwZxyskE1lIFms4W--UdEVpPK1BCrjiOXh9s7Sk_f604y7gy6RDiEp1upjrUuYGw08Ns5vMnz0QXn99RE7PC5EqBld7zORmRJM6xo9EgXvgOjLNufAiymhJ9m9V9ltdIdGtxZ31vUOomdhLQeblHKHkXUJ0YI3OgigLbXoGcF528xyY9oNkQA4YtNSR2U7FM"/>
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-white">Sarah Lee</p>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Yoga Class</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Oct 25</p>
                                    <p class="font-semibold text-gray-900 dark:text-white">9:00 AM</p>
                                </div>
                                <button class="p-2 text-primary hover:text-primary/80" onclick="openModal()">
                                    <span class="material-icons">info</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xl font-semibold text-gray-900 dark:text-white" id="calendar-month-year"></h3>
                            <div class="flex items-center gap-2">
                                <button id="prev-month-btn" class="p-2 rounded-full hover:bg-gray-700/50 transition-colors">
                                    <span class="material-icons">chevron_left</span>
                                </button>
                                <button id="next-month-btn" class="p-2 rounded-full hover:bg-gray-700/50 transition-colors">
                                    <span class="material-icons">chevron_right</span>
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-7 gap-2 text-center mb-2">
                            <div class="text-gray-600 dark:text-gray-500">Sun</div>
                            <div class="text-gray-600 dark:text-gray-500">Mon</div>
                            <div class="text-gray-600 dark:text-gray-500">T</div>
                            <div class="text-gray-600 dark:text-gray-500">W</div>
                            <div class="text-gray-600 dark:text-gray-500">T</div>
                            <div class="text-gray-600 dark:text-gray-500">F</div>
                            <div class="text-gray-600 dark:text-gray-500">S</div>
                        </div>
                        <div id="calendar-container" class="grid grid-cols-7 gap-2 text-center"></div>
                        <div class="mt-4">
                            <button class="w-full flex items-center justify-center p-3 bg-primary text-white rounded-lg hover:bg-primary/90" onclick="openBlockTimeModal()">
                                <span class="material-icons mr-2">block</span>
                                <span>Block Unavailable Time</span>
                            </button>
                        </div>
                    </div>
                    <div class="glassmorphism trainer-card p-6 rounded-xl border-2 border-orange-500/20">
                        <h3 class="text-xl font-semibold mb-4 text-gray-900 dark:text-white">Recent Activity</h3>
                        <div class="space-y-3">
                            <div class="flex items-start space-x-3">
                                <span class="material-icons text-green-500 mt-1">check_circle</span>
                                <div>
                                    <p class="text-gray-900 dark:text-white">You completed a session with <span class="font-semibold">Justine Soliman</span>.</p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">2 hours ago</p>
                                </div>
                            </div>
                            <div class="flex items-start space-x-3">
                                <span class="material-icons text-blue-500 mt-1">person_add</span>
                                <div>
                                    <p class="text-gray-900 dark:text-white">New client request from <span class="font-semibold">Emily White</span>.</p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">1 day ago</p>
                                </div>
                            </div>
                            <div class="flex items-start space-x-3">
                                <span class="material-icons text-yellow-500 mt-1">rate_review</span>
                                <div>
                                    <p class="text-gray-900 dark:text-white"><span class="font-semibold">Mark Johnson</span> left a review.</p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">3 days ago</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section id="chat" class="section hidden h-full">
                <div class="glassmorphism trainer-card trainer-panel rounded-xl p-6 h-full flex flex-col border-2 border-orange-500/20">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-white">Chat</h2>
                        <div class="flex items-center space-x-4">
                            <div class="relative">
                                <span class="material-icons absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                                <input id="chat-search-input" class="bg-gray-800 border-none rounded-full pl-10 pr-4 py-2 text-white placeholder-gray-400 focus:ring-primary focus:ring-2 w-64" placeholder="Search chats..." type="text"/>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-1 overflow-hidden">
                        <div id="chat-users-list" class="w-1/3 bg-gray-900/50 rounded-l-xl overflow-y-auto p-4 space-y-2">
                            <!-- Chat users will be dynamically inserted here -->
                        </div>
                        <div id="chat-conversation" class="flex-1 bg-gray-900/30 rounded-r-xl flex flex-col hidden">
                            <div id="chat-header" class="p-4 border-b border-gray-700 flex items-center justify-between">
                                <!-- Chat header will be dynamically inserted here -->
                            </div>
                            <div id="chat-messages" class="flex-1 overflow-y-auto p-4 space-y-4">
                                <!-- Chat messages will be dynamically inserted here -->
                            </div>
                            <div class="p-4 border-t border-gray-700">
                                <div class="relative">
                                    <div class="flex items-center space-x-3">
                                        <div class="relative flex-1">
                                            <input id="chat-message-input" class="w-full bg-gray-800 border-none rounded-full pl-12 pr-20 py-3 text-white placeholder-gray-400 focus:ring-primary focus:ring-2" placeholder="Type a message..." type="text"/>
                                            <div class="absolute left-4 top-1/2 -translate-y-1/2">
                                                <button class="text-gray-400 hover:text-white" onclick="toggleAttachmentMenu()">
                                                    <span class="material-icons">attachment</span>
                                                </button>
                                            </div>
                                        </div>
                                        <button id="chat-send-button" class="p-3 bg-primary text-white rounded-full hover:bg-primary/90">
                                            <span class="material-icons">send</span>
                                        </button>
                                    </div>
                                    <div class="absolute bottom-full left-0 mb-2 hidden" id="attachment-menu">
                                        <div class="flex items-center space-x-2 bg-gray-700 p-2 rounded-full">
                                            <button class="p-2 text-gray-300 hover:text-white hover:bg-gray-600 rounded-full" title="Attach Image">
                                                <span class="material-icons">image</span>
                                            </button>
                                            <button class="p-2 text-gray-300 hover:text-white hover:bg-gray-600 rounded-full" title="Attach Document">
                                                <span class="material-icons">description</span>
                                            </button>
                                            <button class="p-2 text-gray-300 hover:text-white hover:bg-gray-600 rounded-full" onclick="toggleEmojiPicker()" title="Insert Emoji">
                                                <span class="material-icons">mood</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="absolute bottom-full left-0 mb-2 hidden bg-gray-800 rounded-lg p-2 w-64 h-48 overflow-y-auto" id="emoji-picker">
                                        <div class="grid grid-cols-8 gap-1">
                                            <span class="cursor-pointer p-1 text-xl hover:bg-gray-700 rounded" onclick="selectEmoji('😊')">😊</span>
                                            <span class="cursor-pointer p-1 text-xl hover:bg-gray-700 rounded" onclick="selectEmoji('😂')">😂</span>
                                            <span class="cursor-pointer p-1 text-xl hover:bg-gray-700 rounded" onclick="selectEmoji('👍')">👍</span>
                                            <span class="cursor-pointer p-1 text-xl hover:bg-gray-700 rounded" onclick="selectEmoji('💪')">💪</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="chat-placeholder" class="flex-1 bg-gray-900/30 rounded-r-xl flex flex-col items-center justify-center text-gray-400">
                            <span class="material-icons text-6xl">chat</span>
                            <p class="mt-4 text-lg">Select a conversation to start chatting</p>
                        </div>
                    </div>
                </div>
            </section>

            
         <section id="booking" class="section hidden">
    <div class="glassmorphism trainer-card trainer-panel rounded-xl p-6 h-full flex flex-col border-2 border-orange-500/20">
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-bold text-white">Bookings</h2>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <span class="material-icons absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                    <input id="booking-search" class="bg-gray-800 border-none rounded-full pl-10 pr-4 py-2 text-white placeholder-gray-400 focus:ring-primary focus:ring-2 w-64" placeholder="Search bookings..." type="text"/>
                </div>
                <button class="p-2 text-gray-400 hover:text-white" onclick="openBlockTimeModal()">
                    <span class="material-icons">block</span>
                </button>
            </div>
        </div>
        <div class="flex-1 overflow-y-auto space-y-6">
            <div>
                <h3 class="text-xl font-semibold mb-4 text-white">New Requests</h3>
                <div id="new-requests-container" class="space-y-4"></div>
            </div>
            <div>
                <h3 class="text-xl font-semibold mb-4 text-white">Upcoming Bookings</h3>
                <div id="upcoming-bookings-container" class="space-y-4"></div>
            </div>
        </div>
    </div>
</section>


<!-- Updated Block Time Modal with Form -->
<div class="fixed inset-0 bg-black bg-opacity-75 items-center justify-center p-4 z-50" id="block-time-modal" style="display: none;">
    <div class="glassmorphism p-8 rounded-xl w-full max-w-md mx-auto relative text-white border-2 border-orange-500/30">
        <button class="absolute top-4 right-4 text-gray-400 hover:text-white" onclick="closeBlockTimeModal()">
            <span class="material-icons">close</span>
        </button>
        <h3 class="text-2xl font-bold mb-6 text-center">Block Unavailable Time</h3>
        <form method="POST" class="space-y-6">
            <input type="hidden" name="action" value="block_time">
            <div>
                <label class="block text-sm font-medium text-gray-300" for="block-date">Date</label>
                <input class="w-full mt-1 bg-gray-900/50 border border-gray-700 rounded-lg px-3 py-2 focus:ring-primary focus:border-primary" id="block-date" name="date" type="date" required/>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-300" for="start-time">Start Time</label>
                <input class="w-full mt-1 bg-gray-900/50 border border-gray-700 rounded-lg px-3 py-2 focus:ring-primary focus:border-primary" id="start-time" name="start_time" type="time" required/>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-300" for="end-time">End Time</label>
                <input class="w-full mt-1 bg-gray-900/50 border border-gray-700 rounded-lg px-3 py-2 focus:ring-primary focus:border-primary" id="end-time" name="end_time" type="time" required/>
            </div>
            <div class="flex justify-end space-x-4 pt-4">
                <button class="px-6 py-2 bg-gray-700 text-white rounded-lg hover:bg-gray-600" onclick="closeBlockTimeModal()" type="button">Cancel</button>
                <button class="px-6 py-2 bg-primary text-white rounded-lg hover:bg-primary/90" type="submit">Block Time</button>
            </div>
        </form>
    </div>
</div>

<!-- Updated Confirmation Modal with Form for Reschedule/Cancel -->
<div class="fixed inset-0 bg-black bg-opacity-75 items-center justify-center p-4 z-50" id="confirmation-modal" style="display: none;">
    <div class="glassmorphism p-8 rounded-xl w-full max-w-md mx-auto relative text-white text-center border-2 border-orange-500/30">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-orange-100 dark:bg-orange-900/50 mb-4">
            <span class="material-icons text-primary text-2xl">warning_amber</span>
        </div>
        <h3 class="text-xl font-bold mb-2" id="confirmation-title">Confirmation</h3>
        <p class="text-gray-300 mb-6" id="confirmation-text">Are you sure?</p>
        <form method="POST" id="confirmation-form">
            <input type="hidden" name="action" id="action-input" value="">
            <input type="hidden" name="booking_id" id="booking_id-input" value="">
            <div id="reschedule-fields" class="space-y-4 mb-6 hidden">
                <label class="block text-sm font-medium text-gray-300" for="new-date">New Date</label>
                <input class="w-full bg-gray-900/50 border border-gray-700 rounded-lg px-3 py-2 focus:ring-primary focus:border-primary" id="new-date" name="new_date" type="date" />
                <label class="block text-sm font-medium text-gray-300" for="new-time">New Time</label>
                <input class="w-full bg-gray-900/50 border border-gray-700 rounded-lg px-3 py-2 focus:ring-primary focus:border-primary" id="new-time" name="new_time" type="time" />
            </div>
            <div class="flex justify-center space-x-4">
                <button type="button" class="px-6 py-2 bg-gray-700 text-white rounded-lg hover:bg-gray-600" onclick="closeConfirmationModal()">
                    <span id="cancel-text">No, Keep It</span>
                </button>
                <button type="submit" class="px-6 py-2 text-white rounded-lg" id="confirm-action-button">Confirm</button>
            </div>
        </form>
    </div>
</div>

            <section id="notification" class="section hidden">
                <div class="glassmorphism trainer-card trainer-panel rounded-xl flex flex-col p-6 h-full border-2 border-orange-500/20">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-white">Notifications</h2>
                        <div class="flex items-center space-x-4">
                            <div class="relative">
                                <span class="material-icons absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                                <input class="bg-gray-800 border-none rounded-full pl-10 pr-4 py-2 text-white placeholder-gray-400 focus:ring-primary focus:ring-2 w-64" placeholder="Search notifications..." type="text"/>
                            </div>
                            <button class="p-2 text-gray-400 hover:text-white">
                                <span class="material-icons">filter_list</span>
                            </button>
                        </div>
                    </div>
                    <div id="notification-list-container" class="flex-1 overflow-y-auto space-y-4">
                        <?php if (empty($notifications)): ?>
                            <div class="text-center py-12 text-gray-500">
                                <span class="material-icons text-6xl">notifications_off</span>
                                <p class="mt-4">No notifications yet.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <?php
                                    // Default values
                                    $icon = 'notifications';
                                    $icon_color = 'text-gray-400';
                                    $bg_color = 'bg-gray-500/20';
                                    $title = ucfirst(str_replace('_', ' ', $notification['type']));

                                    // Customize based on notification type/category
                                    switch ($notification['category']) {
                                        case 'Bookings':
                                            $icon = 'book_online';
                                            $icon_color = 'text-blue-400';
                                            $bg_color = 'bg-blue-500/20';
                                            if (str_contains($notification['message'], 'cancelled')) {
                                                $icon = 'event_busy';
                                                $icon_color = 'text-red-400';
                                                $bg_color = 'bg-red-500/20';
                                                $title = 'Booking Cancelled';
                                            } elseif (str_contains($notification['message'], 'requested')) {
                                                $title = 'New Booking Request';
                                            }
                                            break;
                                        case 'System':
                                            $icon = 'campaign';
                                            $icon_color = 'text-orange-400';
                                            $bg_color = 'bg-orange-500/20';
                                            $title = 'System Announcement';
                                            break;
                                    }
                                ?>
                                <div class="bg-gray-900/50 p-4 rounded-lg flex items-center justify-between group <?= $notification['is_read'] ? 'opacity-60' : '' ?>">
                                    <div class="flex items-center space-x-4">
                                        <div class="w-12 h-12 rounded-full <?= $bg_color ?> flex items-center justify-center">
                                            <span class="material-icons <?= $icon_color ?>"><?= htmlspecialchars($notification['icon'] ?: $icon) ?></span>
                                        </div>
                                        <div>
                                            <h3 class="font-semibold text-white"><?= htmlspecialchars($title) ?></h3>
                                            <p class="text-sm text-gray-400"><?= htmlspecialchars($notification['message']) ?></p>
                                            <p class="text-xs text-gray-500 mt-1"><?= date('M d, Y \a\t h:i A', strtotime($notification['created_at'])) ?></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center space-x-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                        <button class="p-2 rounded-full hover:bg-gray-700" title="Mark as read">
                                            <span class="material-icons text-gray-400 text-xl">done</span>
                                        </button>
                                        <button class="p-2 rounded-full hover:bg-gray-700" title="Dismiss">
                                            <span class="material-icons text-gray-400 text-xl">close</span>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            
            <section id="admin-report" class="section hidden">
                <div class="glassmorphism trainer-card trainer-panel rounded-xl flex flex-col p-6 h-full border-2 border-orange-500/20">
                    <div class="border-b border-white/10 pb-6">
                        <div class="flex flex-wrap justify-between items-center gap-4">
                        <div id="performance-report-header">
                                <h2 class="text-2xl font-bold text-white">Performance Report</h2>
                                <p class="text-gray-400">Your performance metrics and client overview.</p>
                            </div>
                            <div class="flex items-center space-x-4">
                                <div class="relative" x-data="{ open: false }">
                                    <button @click="open = !open" class="flex items-center space-x-2 bg-gray-700/50 text-white px-4 py-2 rounded-lg text-sm hover:bg-gray-700">
                                        <span class="material-icons text-base">calendar_today</span>
                                        <span id="date-range-text">Last 30 days</span>
                                        <span class="material-icons text-base">expand_more</span>
                                    </button>
                                    <div @click.away="open = false" class="absolute right-0 mt-2 w-72 bg-gray-800 border border-gray-700 rounded-lg shadow-lg z-10 p-4" x-cloak="" x-show="open">
                                        <div class="space-y-2">
                                            <button @click="setDateRange('daily'); open=false" class="w-full text-left px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 rounded">Daily</button>
                                            <button @click="setDateRange('weekly'); open=false" class="w-full text-left px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 rounded">Weekly</button>
                                            <button @click="setDateRange('monthly'); open=false" class="w-full text-left px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 rounded">Monthly</button>
                                            <div class="border-t border-gray-700 my-2"></div>
                                            <p class="px-4 py-2 text-sm text-gray-400">Custom Range</p>
                                            <input class="w-full bg-gray-900 text-white border-gray-600 rounded p-2 text-sm" id="custom-date-range" placeholder="Select date range"/>
                                        </div>
                                    </div>
                                </div>
                                <div class="relative" x-data="{ open: false }">
                                    <button @click="open = !open" class="flex items-center space-x-2 bg-primary text-white px-4 py-2 rounded-lg text-sm hover:bg-primary/90">
                                        <span class="material-icons text-base">download</span>
                                        <span>Export</span>
                                    </button>
                                    <div @click.away="open = false" class="absolute right-0 mt-2 w-48 bg-gray-800 border border-gray-700 rounded-lg shadow-lg z-10" x-cloak="" x-show="open">
                                        <a class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700" href="#">PDF</a>
                                        <a class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700" href="#">CSV</a>
                                        <a class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700" href="#">Excel</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex-1 overflow-y-auto pr-2">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 my-6">
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <div class="flex justify-between items-center mb-4">
                                    <h4 class="text-white font-semibold">My Total Clients</h4>
                                    <span class="material-icons text-primary">people</span>
                                </div>
                                <p id="report-total-clients" class="text-3xl font-bold text-white">0</p>
                                <p class="text-sm text-gray-400">All-time confirmed clients</p>
                            </div>
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <div class="flex justify-between items-center mb-4">
                                    <h4 class="text-white font-semibold">Sessions This Month</h4>
                                    <span class="material-icons text-primary">fitness_center</span>
                                </div>
                                <p id="report-sessions-month" class="text-3xl font-bold text-white">0</p>
                                <p class="text-sm text-gray-400">Completed sessions</p>
                            </div>
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <div class="flex justify-between items-center mb-4">
                                    <h4 class="text-white font-semibold">My Revenue (Month)</h4>
                                    <span class="material-icons text-primary">attach_money</span>
                                </div>
                                <p id="report-revenue-month" class="text-3xl font-bold text-white">₱0.00</p>
                                <p class="text-sm text-gray-400">From completed sessions</p>
                            </div>
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <div class="flex justify-between items-center mb-4">
                                    <h4 class="text-white font-semibold">Completion Rate</h4>
                                    <span class="material-icons text-primary">trending_up</span>
                                </div>
                                <p id="report-completion-rate" class="text-3xl font-bold text-white">0%</p>
                                <p class="text-sm text-gray-400">Completed vs. Cancelled</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <h4 class="text-white font-semibold mb-4">Bookings Overview</h4>
                                <div class="h-64">
                                    <canvas id="bookingChart"></canvas>
                                </div>
                                <ul class="chart-legend flex justify-center space-x-6 mt-4 text-sm">
                                    <!-- Legend will be dynamically updated if needed -->
                                </ul>
                            </div>
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <h4 class="text-white font-semibold mb-4">Client Demographics</h4>
                                <div class="h-64 relative">
                                    <canvas id="clientChart"></canvas>
                                    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 text-center">
                                        <p id="report-client-demographics-total" class="text-3xl font-bold text-white">0</p>
                                        <p class="text-sm text-gray-400">Total Clients</p>
                                    </div>
                                </div>
                                <ul id="client-demographics-legend" class="chart-legend grid grid-cols-2 gap-2 mt-4 text-sm">
                                    <li><span style="background-color: #38BDF8"></span>18-24 (30%)</li>
                                    <li><span style="background-color: #818CF8"></span>25-34 (45%)</li>
                                    <li><span style="background-color: #34D399"></span>35-44 (15%)</li>
                                    <li><span style="background-color: #A78BFA"></span>45+ (10%)</li>
                                </ul>
                            </div>
                            <div class="bg-gray-900/50 p-6 rounded-xl">
                                <h4 class="text-white font-semibold mb-4">My Revenue Trend (Last 4 Weeks)</h4>
                                <div class="h-64">
                                    <canvas id="monthlyRevenueChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section id="profile" class="section hidden">
                <form method="POST" enctype="multipart/form-data" class="glassmorphism trainer-card trainer-panel rounded-xl flex flex-col p-6 h-full border-2 border-orange-500/20" x-data="{ profileImage: '<?php echo htmlspecialchars(trainer_asset_url($trainer_picture), ENT_QUOTES, 'UTF-8'); ?>' }">
                    <input type="hidden" name="action" value="save_profile" />

                    <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                        <div>
                            <h2 class="text-2xl font-bold text-white">Profile Settings</h2>
                            <p class="text-gray-400">Update your public trainer profile and keep your details fresh.</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <button type="reset" class="bg-gray-700/50 text-white px-4 py-2 rounded-lg text-sm hover:bg-gray-700">Reset</button>
                            <button type="submit" class="bg-primary text-white px-4 py-2 rounded-lg text-sm hover:bg-primary/90">Save Changes</button>
                        </div>
                    </div>

                    <?php if (!empty($profile_success_message)): ?>
                        <div class="mb-6 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
                            <?php echo htmlspecialchars($profile_success_message); ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($profile_error_message)): ?>
                        <div class="mb-6 rounded-lg border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm text-red-300">
                            <?php echo htmlspecialchars($profile_error_message); ?>
                        </div>
                    <?php endif; ?>

                    <div class="flex-1 overflow-y-auto pr-2">
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                            <div class="space-y-6">
                                <div class="bg-gray-900/50 p-6 rounded-xl text-center border border-white/10">
                                    <div class="relative w-32 h-32 mx-auto mb-4">
                                        <img :src="profileImage" alt="Profile Picture" class="w-32 h-32 rounded-full object-cover border-2 border-primary/40"/>
                                        <label class="absolute bottom-0 right-0 bg-primary h-8 w-8 rounded-full flex items-center justify-center text-white hover:bg-primary/90 cursor-pointer" for="profile-picture-upload">
                                            <span class="material-icons text-base">edit</span>
                                        </label>
                                    </div>
                                    <input name="profile_picture" @change="if ($event.target.files[0]) { profileImage = URL.createObjectURL($event.target.files[0]); }" accept="image/jpeg,image/png,image/webp" class="hidden" id="profile-picture-upload" type="file"/>
                                    <h3 class="text-xl font-bold text-white"><?php echo htmlspecialchars($trainer_fullname); ?></h3>
                                    <p class="text-sm text-gray-400 mt-1"><?php echo htmlspecialchars($trainer_email); ?></p>
                                    <p class="text-xs text-gray-500 mt-3">Supported formats: JPG, PNG, WEBP (max 5MB)</p>
                                </div>

                                <div class="bg-gray-900/50 p-6 rounded-xl border border-white/10">
                                    <h3 class="text-lg font-semibold text-white mb-4">Client Ratings</h3>
                                    <div class="flex items-center justify-between mb-4">
                                        <div>
                                            <p class="text-3xl font-bold text-white"><?php echo number_format($trainer_rating_average, 1); ?><span class="text-base text-gray-400">/5</span></p>
                                            <p class="text-sm text-gray-400">From <?php echo (int)$trainer_rating_count; ?> review<?php echo $trainer_rating_count === 1 ? '' : 's'; ?></p>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <span class="material-icons text-base <?php echo $i <= (int)round($trainer_rating_average) ? 'text-yellow-400' : 'text-gray-600'; ?>">star</span>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                    <div class="space-y-3 max-h-64 overflow-y-auto pr-1">
                                        <?php if (empty($trainer_ratings)): ?>
                                            <p class="text-sm text-gray-400">No ratings yet.</p>
                                        <?php else: ?>
                                            <?php foreach ($trainer_ratings as $review): ?>
                                                <div class="bg-gray-800/60 border border-gray-700 rounded-lg p-3">
                                                    <div class="flex items-center justify-between">
                                                        <p class="text-sm font-semibold text-white"><?php echo htmlspecialchars($review['customer_name']); ?></p>
                                                        <div class="flex items-center gap-1">
                                                            <?php $reviewRating = (int)($review['rating'] ?? 0); ?>
                                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                <span class="material-icons text-sm <?php echo $i <= $reviewRating ? 'text-yellow-400' : 'text-gray-600'; ?>">star</span>
                                                            <?php endfor; ?>
                                                        </div>
                                                    </div>
                                                    <p class="text-xs text-gray-500 mt-1"><?php echo date('M d, Y', strtotime($review['created_at'])); ?></p>
                                                    <p class="text-sm text-gray-300 mt-2"><?php echo htmlspecialchars($review['feedback'] ?: 'No written feedback.'); ?></p>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="lg:col-span-2 space-y-6">
                                <div class="bg-gray-900/50 p-6 rounded-xl border border-white/10">
                                    <h3 class="text-lg font-semibold text-white mb-4">Personal Information</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <div class="md:col-span-2">
                                            <label class="block text-sm font-medium text-gray-400" for="full-name">Full Name</label>
                                            <input name="full_name" class="mt-1 block w-full bg-gray-800 border-gray-700 rounded-md shadow-sm text-white focus:ring-primary focus:border-primary sm:text-sm" id="full-name" type="text" value="<?php echo htmlspecialchars($trainer_fullname); ?>" required maxlength="120"/>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-400" for="email">Email Address</label>
                                            <input class="mt-1 block w-full bg-gray-800 border-gray-700 rounded-md shadow-sm text-gray-300 sm:text-sm" id="email" type="email" value="<?php echo htmlspecialchars($trainer_email); ?>" readonly/>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-400" for="specialty">Primary Specialty</label>
                                            <input name="specialty" class="mt-1 block w-full bg-gray-800 border-gray-700 rounded-md shadow-sm text-white focus:ring-primary focus:border-primary sm:text-sm" id="specialty" type="text" value="<?php echo htmlspecialchars($trainer_specialty); ?>" maxlength="120" placeholder="e.g., Strength & Conditioning"/>
                                        </div>
                                        <div class="md:col-span-2">
                                            <label class="block text-sm font-medium text-gray-400" for="public-bio">Public Bio</label>
                                            <textarea name="bio" class="mt-1 block w-full bg-gray-800 border-gray-700 rounded-md shadow-sm text-white focus:ring-primary focus:border-primary sm:text-sm" id="public-bio" rows="6" maxlength="1000" placeholder="Tell clients about your coaching style, certifications, and focus."><?php echo htmlspecialchars($trainer_bio); ?></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="bg-gray-900/50 p-6 rounded-xl border border-white/10">
                                    <h3 class="text-lg font-semibold text-white mb-3">Current Profile Snapshot</h3>
                                    <div class="flex flex-wrap gap-2 mb-3">
                                        <span class="bg-primary/20 text-primary text-sm font-medium px-3 py-1 rounded-full"><?php echo htmlspecialchars($trainer_specialty ?: 'No specialty set'); ?></span>
                                    </div>
                                    <p class="text-sm text-gray-400">Your updates are reflected across trainer-facing and client-facing areas after saving.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </section>
        </main>
    </div>
    <div class="fixed inset-0 bg-black bg-opacity-75 items-center justify-center p-4 z-50" id="profile-modal" style="display: none;">
        <div class="glassmorphism p-8 rounded-xl w-full max-w-2xl mx-auto relative text-white border-2 border-orange-500/30" @click.away="closeModal()">
            <button class="absolute top-4 right-4 text-gray-400 hover:text-white" @click="closeModal()">
                <span class="material-icons">close</span>
            </button>
            <div class="flex flex-col md:flex-row items-center gap-8">
                <div class="flex-shrink-0 text-center">
                    <img alt="Client avatar" class="w-32 h-32 rounded-full mx-auto" src="https://lh3.googleusercontent.com/aida-public/AB6AXuBIKhOpo092OI-vqEg2XaqPz4R3evrLyheh67Oj1Bztml5mhZL_JC54rR9psvqqtVOgMl6nisczGMwfwZxyskE1lIFms4W--UdEVpPK1BCrjiOXh9s7Sk_f604y7gy6RDiEp1upjrUuYGw08Ns5vMnz0QXn99RE7PC5EqBld7zORmRJM6xo9EgXvgOjLNufAiymhJ9m9V9ltdIdGtxZ31vUOomdhLQeblHKHkXUJ0YI3OgigLbXoGcF528xyY9oNkQA4YtNSR2U7FM"/>
                    <h3 class="text-2xl font-bold mt-4">Justine Soliman</h3>
                    <p class="text-gray-400">@justine.s</p>
                </div>
                <div class="flex-grow">
                    <h4 class="text-xl font-semibold mb-4 text-primary">Client Profile</h4>
                    <div class="grid grid-cols-2 gap-y-4 gap-x-8 text-sm">
                        <div>
                            <p class="text-gray-400">Full Name</p>
                            <p class="font-medium">Justine Soliman</p>
                        </div>
                        <div>
                            <p class="text-gray-400">Member Since</p>
                            <p class="font-medium">Jan 15, 2022</p>
                        </div>
                        <div>
                            <p class="text-gray-400">Fitness Goal</p>
                            <p class="font-medium">Weight Loss, Muscle Gain</p>
                        </div>
                        <div>
                            <p class="text-gray-400">Current Plan</p>
                            <p class="font-medium">Premium Monthly</p>
                        </div>
                        <div>
                            <p class="text-gray-400">Height</p>
                            <p class="font-medium">5' 8"</p>
                        </div>
                        <div>
                            <p class="text-gray-400">Weight</p>
                            <p class="font-medium">150 lbs</p>
                        </div>
                    </div>
                    <div class="mt-6 border-t border-gray-700 pt-4">
                        <p class="text-gray-400 text-sm">Notes</p>
                        <p class="mt-1">Client has a previous knee injury. Be cautious with leg exercises.</p>
                    </div>
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-4">
                <button class="px-6 py-2 bg-gray-700 text-white rounded-lg hover:bg-gray-600" @click="closeModal()">Decline</button>
                <button class="px-6 py-2 bg-primary text-white rounded-lg hover:bg-primary/90" @click="closeModal()">Accept</button>
            </div>
        </div>
    </div>
    <script defer="" src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</body>
</html>