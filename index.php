<?php
// index.php — Ứng dụng ghi chú 1 file (PHP thuần)
// Lưu dữ liệu vào file data.json cùng thư mục
// Chạy nhanh: php -S localhost:8000 (PHP >= 8.0)

// ---------------- Cấu hình đơn giản ----------------
$DATA_FILE = __DIR__ . '/data.json';
$APP_NAME  = 'Ghi chú đơn giản';

// Tạo file dữ liệu nếu chưa có
if (!file_exists($DATA_FILE)) {
    file_put_contents($DATA_FILE, json_encode(["notes" => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
// test
// Đọc dữ liệu
function load_data(string $path): array {
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') return ["notes" => []];
    $json = json_decode($raw, true);
    return is_array($json) ? $json : ["notes" => []];
}

// Ghi dữ liệu an toàn
function save_data(string $path, array $data): bool {
    $tmp = $path . '.tmp';
    $ok  = (bool)file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if ($ok) {
        return rename($tmp, $path);
    }
    return false;
}

// Tạo CSRF token đơn giản (sessionless: lưu trong cookie)
function csrf_token(): string {
    if (!isset($_COOKIE['csrf'])) {
        $t = bin2hex(random_bytes(16));
        setcookie('csrf', $t, [
            'expires'  => time()+86400*7,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $t;
    }
    return (string)$_COOKIE['csrf'];
}

function check_csrf(): bool {
    $cookie = $_COOKIE['csrf'] ?? '';
    $post   = $_POST['csrf']   ?? '';
    return $cookie !== '' && hash_equals($cookie, $post);
}

// Tạo id ngắn
function uid(): string { return substr(bin2hex(random_bytes(6)), 0, 12); }

// Xử lý hành động (add/update/delete/clear)
$data = load_data($DATA_FILE);
$notes = $data['notes'] ?? [];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

$flash = '';

if ($method === 'POST') {
    if (!check_csrf()) {
        http_response_code(400);
        $flash = 'CSRF không hợp lệ. Vui lòng thử lại!';
    } else {
        if ($action === 'add') {
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            if ($title === '' && $content === '') {
                $flash = 'Vui lòng nhập tiêu đề hoặc nội dung.';
            } else {
                $notes[] = [
                    'id'      => uid(),
                    'title'   => $title,
                    'content' => $content,
                    'created' => date('c'),
                    'updated' => date('c'),
                    'done'    => false,
                ];
                $data['notes'] = $notes;
                save_data($DATA_FILE, $data);
                header('Location: ?flash=' . urlencode('Đã thêm ghi chú.'));
                exit;
            }
        }
        if ($action === 'update') {
            $id = $_POST['id'] ?? '';
            foreach ($notes as &$n) {
                if ($n['id'] === $id) {
                    $n['title']   = trim($_POST['title'] ?? $n['title']);
                    $n['content'] = trim($_POST['content'] ?? $n['content']);
                    $n['done']    = isset($_POST['done']);
                    $n['updated'] = date('c');
                    $data['notes'] = $notes;
                    save_data($DATA_FILE, $data);
                    header('Location: ?flash=' . urlencode('Đã cập nhật ghi chú.'));
                    exit;
                }
            }
            unset($n);
            $flash = 'Không tìm thấy ghi chú để cập nhật.';
        }
        if ($action === 'delete') {
            $id = $_POST['id'] ?? '';
            $before = count($notes);
            $notes = array_values(array_filter($notes, fn($n) => $n['id'] !== $id));
            $data['notes'] = $notes;
            save_data($DATA_FILE, $data);
            header('Location: ?flash=' . urlencode($before === count($notes) ? 'Không tìm thấy ghi chú.' : 'Đã xóa ghi chú.'));
            exit;
        }
        if ($action === 'clear_all') {
            $data['notes'] = [];
            save_data($DATA_FILE, $data);
            header('Location: ?flash=' . urlencode('Đã xóa tất cả ghi chú.'));
            exit;
        }
    }
}

// Lấy flash qua query
if (isset($_GET['flash'])) { $flash = (string)$_GET['flash']; }

// Tìm ghi chú theo id (cho trang edit)
$editNote = null;
if ($action === 'edit') {
    $id = $_GET['id'] ?? '';
    foreach ($notes as $n) if ($n['id'] === $id) { $editNote = $n; break; }
}

// Sắp xếp: ghi chú chưa xong lên trước, rồi mới theo thời gian cập nhật
usort($notes, function($a, $b) {
    if ($a['done'] !== $b['done']) return $a['done'] <=> $b['done']; // false trước
    return strcmp($b['updated'], $a['updated']); // mới nhất trước
});

$csrf = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');

// ---------------- Giao diện ----------------
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($APP_NAME) ?></title>
  <style>
    :root { --bg:#0f172a; --card:#111827; --muted:#94a3b8; --fg:#e5e7eb; --pri:#22c55e; --bad:#ef4444; }
    *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu; background:linear-gradient(160deg,#0b1020,#0f172a);} 
    .wrap{max-width:900px;margin:24px auto;padding:16px}
    .card{background:rgba(255,255,255,0.04);backdrop-filter: blur(8px); border:1px solid rgba(255,255,255,0.08); border-radius:16px; padding:16px; color:var(--fg); box-shadow:0 10px 30px rgba(0,0,0,.25)}
    h1{margin:0 0 8px;font-size:24px}
    .muted{color:var(--muted);font-size:14px}
    .row{display:flex;gap:12px;flex-wrap:wrap}
    .col{flex:1 1 280px}
    input,textarea{width:100%;padding:10px 12px;border-radius:12px;border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.06);color:var(--fg)}
    textarea{min-height:80px;resize:vertical}
    button{padding:10px 14px;border:0;border-radius:12px;background:var(--pri);color:#04210f;font-weight:700;cursor:pointer}
    .btn-sec{background:transparent;color:var(--fg);border:1px solid rgba(255,255,255,0.16)}
    .btn-bad{background:var(--bad);color:white}
    .list{margin-top:16px;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px}
    .note{border:1px solid rgba(255,255,255,0.12);border-radius:16px;padding:12px;background:rgba(17,24,39,.6)}
    .note h3{margin:0 0 6px;font-size:18px}
    .note .meta{font-size:12px;color:var(--muted)}
    .topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
    .flash{margin:12px 0;padding:10px 12px;border-radius:12px;background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.35);color:#d1fae5}
    .actions{display:flex;gap:8px;margin-top:8px}
    a{color:#86efac;text-decoration:none}
    .checkbox{display:inline-flex;align-items:center;gap:6px}
  </style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="topbar">
      <div>
        <h1><?= htmlspecialchars($APP_NAME) ?></h1>
        <div class="muted">1 file PHP · Lưu vào <code>data.json</code></div>
      </div>
      <form method="post" onsubmit="return confirm('Xóa toàn bộ ghi chú?');">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="clear_all">
        <button class="btn-bad" title="Xóa tất cả">Xóa tất cả</button>
      </form>
    </div>

    <?php if ($flash): ?>
      <div class="flash"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>

    <?php if ($action === 'edit' && $editNote): ?>
      <h2>Chỉnh sửa ghi chú</h2>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= htmlspecialchars($editNote['id']) ?>">
        <div class="row">
          <div class="col"><input name="title" placeholder="Tiêu đề" value="<?= htmlspecialchars($editNote['title']) ?>"></div>
        </div>
        <div class="row">
          <div class="col"><textarea name="content" placeholder="Nội dung"><?= htmlspecialchars($editNote['content']) ?></textarea></div>
        </div>
        <label class="checkbox"><input type="checkbox" name="done" <?= $editNote['done'] ? 'checked' : '' ?>> Hoàn thành</label>
        <div class="actions">
          <button>Cập nhật</button>
          <a class="btn-sec" href="?">Hủy</a>
        </div>
      </form>
      <hr style="margin:16px -16px;border:none;border-top:1px solid rgba(255,255,255,0.12)">
    <?php endif; ?>

    <h2>Thêm ghi chú mới</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="add">
      <div class="row">
        <div class="col"><input name="title" placeholder="Tiêu đề"></div>
      </div>
      <div class="row">
        <div class="col"><textarea name="content" placeholder="Nội dung..."></textarea></div>
      </div>
      <button>Thêm</button>
    </form>

    <div class="topbar" style="margin-top:16px">
      <h2>Danh sách ghi chú (<?= count($notes) ?>)</h2>
      <form>
        <input name="q" placeholder="Tìm kiếm..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
      </form>
    </div>

    <?php
      // Tìm kiếm đơn giản
      $q = trim($_GET['q'] ?? '');
      $viewNotes = $notes;
      if ($q !== '') {
          $viewNotes = array_values(array_filter($notes, function($n) use ($q) {
              return str_contains(mb_strtolower($n['title']), mb_strtolower($q)) ||
                     str_contains(mb_strtolower($n['content']), mb_strtolower($q));
          }));
      }
    ?>

    <div class="list">
      <?php if (empty($viewNotes)): ?>
        <div class="muted">Chưa có ghi chú nào.</div>
      <?php else: foreach ($viewNotes as $n): ?>
        <div class="note">
          <h3><?= htmlspecialchars($n['title'] ?: '(Không tiêu đề)') ?></h3>
          <div class="meta">
            <?= $n['done'] ? '✅ Đã hoàn thành · ' : '' ?>
            Tạo: <?= date('d/m/Y H:i', strtotime($n['created'])) ?> · Cập nhật: <?= date('d/m/Y H:i', strtotime($n['updated'])) ?>
          </div>
          <div style="margin-top:8px; white-space:pre-wrap;"><?= nl2br(htmlspecialchars($n['content'])) ?></div>
          <div class="actions">
            <a class="btn-sec" href="?action=edit&id=<?= urlencode($n['id']) ?>">Sửa</a>
            <form method="post" onsubmit="return confirm('Xóa ghi chú này?');">
              <input type="hidden" name="csrf" value="<?= $csrf ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= htmlspecialchars($n['id']) ?>">
              <button class="btn-bad">Xóa</button>
            </form>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <div class="muted" style="margin-top:12px;text-align:center">
    PHP <?= phpversion() ?> · Lưu ý: cần quyền ghi thư mục hiện tại để tạo/ghi <code>data.json</code>.
  </div>
</div>
</body>
</html>
