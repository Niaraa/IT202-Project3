<?php
header('Cache-Control: no-store');

function jsonResponse($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$action = $_GET['action'] ?? '';
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    if (!is_file(__DIR__ . '/db.local.php')) {
        throw new RuntimeException('Missing database connection file');
    }
    ob_start();
    require __DIR__ . '/db.local.php';
    ob_end_clean();
    $conn->set_charset('utf8mb4');

    if ($action === 'listen') {
        $username = trim((string) ($_GET['username'] ?? ''));
        $stmt = $conn->prepare('SELECT chat_message FROM project3_chat WHERE username = ?');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->bind_result($message);
        if (!$stmt->fetch()) {
            jsonResponse(['error' => 'Username not found.'], 404);
        }
        jsonResponse(['message' => $message]);
    }

    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $message = (string) ($_POST['message'] ?? '');
        if (strlen($message) > 8000) {
            jsonResponse(['error' => 'Message is too long.'], 400);
        }

        $stmt = $conn->prepare('SELECT password_hash FROM project3_chat WHERE username = ?');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->bind_result($hash);
        $found = $stmt->fetch();
        $stmt->close();
        if (!$found || !password_verify($password, $hash)) {
            jsonResponse(['error' => 'Check your username and password.'], 403);
        }

        $stmt = $conn->prepare('UPDATE project3_chat SET chat_message = ? WHERE username = ?');
        $stmt->bind_param('ss', $message, $username);
        $stmt->execute();
        jsonResponse(['saved' => true]);
    }

    if ($action !== '') {
        jsonResponse(['error' => 'Invalid request.'], 400);
    }

    $conn->query(file_get_contents(__DIR__ . '/setup.sql'));
    $users = $conn->query('SELECT username FROM project3_chat ORDER BY username')
        ->fetch_all(MYSQLI_NUM);
    $names = array_column($users, 0);
    $demoUsers = ['alice' => 'AliceChat3!', 'bob' => 'BobChat3!'];
    foreach ($demoUsers as $username => $password) {
        if (in_array($username, $names, true)) {
            continue;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT IGNORE INTO project3_chat VALUES (?, ?, '')");
        $stmt->bind_param('ss', $username, $hash);
        $stmt->execute();
    }
    $users = $conn->query('SELECT username FROM project3_chat ORDER BY username')
        ->fetch_all(MYSQLI_NUM);
} catch (Throwable $error) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    if ($action !== '') {
        jsonResponse(['error' => 'Database unavailable.'], 500);
    }
    http_response_code(500);
    echo 'Could not initialize chat. Check that db.local.php creates $conn and setup.sql is in the same folder as index.php.';
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>IT 202 Project 3 Chat</title>
<style>
body { font: 1rem system-ui, sans-serif; margin: 0; background: #f5f7fa; color: #182536; }
main { max-width: 38rem; margin: auto; padding: 1.5rem; }
section { background: white; padding: 1.25rem; margin: 1rem 0; border: 1px solid #d8e0e9; border-radius: .65rem; }
h2 { margin-top: 0; }
label { display: block; margin: .75rem 0 .25rem; }
input, textarea, button { font: inherit; }
input, textarea { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #7b8998; border-radius: .3rem; }
textarea { min-height: 6rem; }
button { background: #184b7b; color: white; border: 0; border-radius: .3rem; padding: .55rem 1rem; margin-top: .6rem; cursor: pointer; }
.status { min-height: 1.4em; margin-bottom: 0; }
</style>
</head>
<body>
<main>
<h1>Project 3 Chat</h1>
<p><strong>Users:</strong>
<?= implode(', ', array_map(function ($row) {
    return htmlspecialchars($row[0], ENT_QUOTES, 'UTF-8');
}, $users)) ?>
</p>
<section aria-labelledby="write-title">
<h2 id="write-title">Write a message</h2>
<label for="username">Your username</label>
<input id="username" maxlength="50" autocomplete="username">
<label for="password">Your chat password</label>
<input id="password" type="password" autocomplete="current-password">
<label for="message">Your message (saves as you type)</label>
<textarea id="message" maxlength="2000"></textarea>
<p id="send-status" class="status" role="status"></p>
</section>
<section aria-labelledby="listen-title">
<h2 id="listen-title">Listen</h2>
<form id="listen-form">
<label for="partner">Other username</label>
<input id="partner" maxlength="50" required>
<button type="submit">Listen</button>
</form>
<label for="received">Latest message</label>
<textarea id="received" readonly></textarea>
<p id="listen-status" class="status" role="status"></p>
</section>
</main>
<script>
const username = document.getElementById('username');
const password = document.getElementById('password');
const message = document.getElementById('message');
const sendStatus = document.getElementById('send-status');
let saveTimer;
let pendingSave = Promise.resolve();

async function request(url, options) {
    const response = await fetch(url, options);
    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.error || 'Request failed.');
    }
    return data;
}

message.addEventListener('input', () => {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        if (!username.value.trim() || !password.value) {
            sendStatus.textContent = 'Enter your username and chat password, then edit your message.';
            return;
        }
        const body = new URLSearchParams({
            username: username.value.trim(),
            password: password.value,
            message: message.value
        });
        pendingSave = pendingSave.then(async () => {
            try {
                await request('?action=save', {method: 'POST', body});
                sendStatus.textContent = 'Message saved.';
            } catch (error) {
                sendStatus.textContent = 'Could not save. ' + error.message;
            }
        });
    }, 250);
});

const partner = document.getElementById('partner');
const received = document.getElementById('received');
const listenStatus = document.getElementById('listen-status');
let listenTimer;
let listenVersion = 0;

document.getElementById('listen-form').addEventListener('submit', event => {
    event.preventDefault();
    clearTimeout(listenTimer);
    const version = ++listenVersion;
    const name = partner.value.trim();
    received.value = '';
    if (!name) {
        listenStatus.textContent = 'Enter a username.';
        return;
    }

    async function poll() {
        try {
            const data = await request('?action=listen&username=' + encodeURIComponent(name));
            if (version === listenVersion) {
                received.value = data.message;
                listenStatus.textContent = 'Listening to ' + name + '.';
            }
        } catch (error) {
            if (version === listenVersion) {
                listenStatus.textContent = error.message;
            }
        }
        if (version === listenVersion) {
            listenTimer = setTimeout(poll, 1000);
        }
    }

    poll();
});
</script>
</body>
</html>
