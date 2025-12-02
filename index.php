<?php
session_start();

// Single-file Budget App (Canva-style UI)
// Drop this file into your XAMPP folder (e.g. C:\xampp\htdocs\budget-app\index.php)
// It uses SQLite (data/db.sqlite) and Tailwind Play CDN for styling (soft pink/purple aesthetic).

$dbDir = __DIR__ . '/data';
if (!is_dir($dbDir)) mkdir($dbDir, 0755, true);
$dbFile = $dbDir . '/db.sqlite';
$init = !file_exists($dbFile);
$db = new PDO('sqlite:' . $dbFile);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($init) {
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE, password TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE records (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, type TEXT, category TEXT, amount REAL, note TEXT, recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, monthly_budget REAL DEFAULT 0);");
}

function is_logged(){ return isset($_SESSION['user']); }
function e($s){ return htmlspecialchars($s, ENT_QUOTES); }
function redirect($p='index.php'){ header("Location: $p"); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    if ($action === 'register') {
        $u = trim($_POST['username']); $p = $_POST['password'];
        if ($u === '' || $p === '') $error = 'Enter username & password.';
        else {
            $hash = password_hash($p, PASSWORD_DEFAULT);
            $stmt = $db->prepare('INSERT INTO users (username,password) VALUES (?,?)');
            try { $stmt->execute([$u,$hash]); $uid = $db->lastInsertId(); $db->prepare('INSERT INTO settings (user_id,monthly_budget) VALUES (?,0)')->execute([$uid]); $_SESSION['user']=['id'=>$uid,'username'=>$u]; redirect(); }
            catch(Exception $e){ $error='Username already taken.'; }
        }
    } elseif ($action === 'login') {
        $u = trim($_POST['username']); $p = $_POST['password'];
        $stmt = $db->prepare('SELECT * FROM users WHERE username=?'); $stmt->execute([$u]); $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($p,$user['password'])){ $_SESSION['user']=['id'=>$user['id'],'username'=>$user['username']]; redirect(); }
        else $error='Invalid credentials.';
    } elseif ($action === 'logout'){ session_destroy(); redirect(); }
    elseif (is_logged()){
        $uid = $_SESSION['user']['id'];
        if ($action === 'add_record'){
            $type = $_POST['type']==='income'?'income':'expense'; $cat = substr(trim($_POST['category']),0,100); $amt = floatval($_POST['amount']); $note = substr(trim($_POST['note']),0,255);
            if ($amt <= 0) $error = 'Amount must be > 0.'; else { $db->prepare('INSERT INTO records (user_id,type,category,amount,note) VALUES (?,?,?,?,?)')->execute([$uid,$type,$cat,$amt,$note]); redirect(); }
        } elseif ($action === 'delete'){
            $rid = intval($_POST['rid']); $db->prepare('DELETE FROM records WHERE id=? AND user_id=?')->execute([$rid,$uid]); redirect();
        } elseif ($action === 'set_budget'){
            $b = floatval($_POST['monthly_budget']); $db->prepare('UPDATE settings SET monthly_budget=? WHERE user_id=?')->execute([$b,$uid]); redirect();
        } elseif ($action === 'edit_record'){
            $rid = intval($_POST['rid']); $type = $_POST['type']==='income'?'income':'expense'; $cat = substr(trim($_POST['category']),0,100); $amt = floatval($_POST['amount']); $note = substr(trim($_POST['note']),0,255);
            $db->prepare('UPDATE records SET type=?,category=?,amount=?,note=? WHERE id=? AND user_id=?')->execute([$type,$cat,$amt,$note,$rid,$uid]); redirect();
        }
    }
}

$records = []; $summary = ['income'=>0,'expense'=>0,'balance'=>0]; $categories = []; $budget = 0;
if (is_logged()){
    $uid = $_SESSION['user']['id'];
    $stmt = $db->prepare('SELECT * FROM records WHERE user_id=? ORDER BY recorded_at DESC'); $stmt->execute([$uid]); $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $s = $db->prepare("SELECT type, SUM(amount) as total FROM records WHERE user_id = ? GROUP BY type"); $s->execute([$uid]);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r){ if ($r['type']==='income') $summary['income'] = (float)$r['total']; if ($r['type']==='expense') $summary['expense'] = (float)$r['total']; }
    $summary['balance'] = $summary['income'] - $summary['expense'];
    $cstmt = $db->prepare("SELECT category, SUM(amount) as total FROM records WHERE user_id = ? AND type='expense' GROUP BY category"); $cstmt->execute([$uid]); $categories = $cstmt->fetchAll(PDO::FETCH_ASSOC);
    $bstmt = $db->prepare('SELECT monthly_budget FROM settings WHERE user_id=?'); $bstmt->execute([$uid]); $budget = (float)$bstmt->fetchColumn();
}

?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Budget — Soft Canva UI</title>
  <!-- Tailwind Play CDN (fast) -->
  <script src="https://cdn.tailwindcss.com"></script>
  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    /* Soft Canva palette overrides */
    :root{--accent:#d6a4ff;--accent-2:#f7d1ff;--muted:#6b6b6b}
    .soft-bg{background:linear-gradient(120deg,#fff6fb 0%,#fff 100%)}
  </style>
</head>
<body class="soft-bg min-h-screen font-sans text-gray-900">
  <div class="max-w-6xl mx-auto p-6">
    <header class="flex items-center justify-between mb-6">
      <div class="flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-pink-200 to-purple-300 flex items-center justify-center shadow-md">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8c1.657 0 3-1.567 3-3.5S13.657 1 12 1 9 2.567 9 4.5 10.343 8 12 8zM12 14v7"/></svg>
        </div>
        <div>
          <h1 class="text-2xl font-semibold">Budget Buddy</h1>
          <p class="text-sm text-muted">Soft Canva-style dashboard — for students</p>
        </div>
      </div>
      <div>
        <?php if (is_logged()): ?>
          <div class="flex items-center gap-3">
            <div class="text-sm text-gray-700">Hi, <strong><?= e($_SESSION['user']['username']) ?></strong></div>
            <form method="post"><input type="hidden" name="action" value="logout"><button class="px-3 py-1 bg-white rounded-md shadow hover:opacity-90">Sign out</button></form>
          </div>
        <?php endif; ?>
      </div>
    </header>

    <?php if(!is_logged()): ?>
      <section class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl p-6 shadow">
          <h2 class="text-lg font-semibold mb-3">Welcome back</h2>
          <?php if(!empty($error)) echo '<div class="mb-3 text-sm text-red-600">'.e($error).'</div>'; ?>
          <form method="post" class="space-y-3">
            <input name="username" placeholder="Username" class="w-full p-3 border border-gray-200 rounded-lg" required>
            <input name="password" placeholder="Password" type="password" class="w-full p-3 border border-gray-200 rounded-lg" required>
            <input type="hidden" name="action" value="login">
            <button class="w-full py-3 rounded-lg bg-gradient-to-r from-pink-300 to-purple-300 text-white font-medium">Sign In</button>
          </form>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow">
          <h2 class="text-lg font-semibold mb-3">Create an account</h2>
          <form method="post" class="space-y-3">
            <input name="username" placeholder="Choose username" class="w-full p-3 border border-gray-200 rounded-lg" required>
            <input name="password" placeholder="Choose password" type="password" class="w-full p-3 border border-gray-200 rounded-lg" required>
            <input type="hidden" name="action" value="register">
            <button class="w-full py-3 rounded-lg bg-white border border-pink-200 text-pink-600 font-medium">Create account</button>
          </form>
          <p class="mt-3 text-xs text-muted">No data leaves your machine. This uses a local SQLite file <code class="text-xs">data/db.sqlite</code>.</p>
        </div>
      </section>
    <?php else: ?>

    <section class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-2xl p-6 shadow">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-xl font-semibold">Overview</h3>
              <p class="text-sm text-muted">Quick summary of your finances</p>
            </div>
            <div class="text-right">
              <div class="text-sm text-muted">Monthly budget</div>
              <div class="text-lg font-semibold">Rs <?= number_format($budget,2) ?></div>
            </div>
          </div>

          <div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-4 rounded-xl bg-gradient-to-br from-pink-50 to-purple-50 border border-pink-100">
              <div class="text-sm text-muted">Income</div>
              <div class="text-2xl font-bold">Rs <?= number_format($summary['income'],2) ?></div>
            </div>
            <div class="p-4 rounded-xl bg-gradient-to-br from-white to-pink-50 border border-pink-100">
              <div class="text-sm text-muted">Expenses</div>
              <div class="text-2xl font-bold">Rs <?= number_format($summary['expense'],2) ?></div>
            </div>
            <div class="p-4 rounded-xl bg-white border border-pink-100">
              <div class="text-sm text-muted">Balance</div>
              <div class="text-2xl font-bold">Rs <?= number_format($summary['balance'],2) ?></div>
            </div>
          </div>

          <div class="mt-6">
            <?php if($budget>0):
              $p = round(($summary['expense'] / max(0.0001,$budget))*100);
              if ($p >= 100) echo '<div class="p-3 rounded-lg bg-red-50 text-red-700">Budget exceeded — '.$p.'%</div>';
              elseif ($p >= 80) echo '<div class="p-3 rounded-lg bg-yellow-50 text-yellow-700">Caution: used '.$p.'% of budget</div>';
              else echo '<div class="text-sm text-muted">'.$p.'% of monthly budget used</div>';
            endif; ?>
          </div>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow">
          <h3 class="font-semibold mb-4">Add income or expense</h3>
          <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div class="md:col-span-1">
              <label class="text-xs text-muted">Type</label>
              <select name="type" class="w-full p-3 border border-gray-200 rounded-lg">
                <option value="expense">Expense</option>
                <option value="income">Income</option>
              </select>
            </div>
            <div class="md:col-span-1">
              <label class="text-xs text-muted">Category</label>
              <input name="category" required class="w-full p-3 border border-gray-200 rounded-lg" placeholder="Food, Travel...">
            </div>
            <div class="md:col-span-1">
              <label class="text-xs text-muted">Amount (Rs)</label>
              <input name="amount" type="number" step="0.01" required class="w-full p-3 border border-gray-200 rounded-lg">
            </div>
            <div class="md:col-span-1">
              <label class="text-xs text-muted">Note</label>
              <div class="flex gap-2">
                <input name="note" class="w-full p-3 border border-gray-200 rounded-lg" placeholder="Optional">
                <input type="hidden" name="action" value="add_record">
                <button class="px-4 py-3 rounded-lg bg-gradient-to-r from-pink-300 to-purple-300 text-white">Add</button>
              </div>
            </div>
          </form>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow">
          <h3 class="font-semibold mb-4">Recent records</h3>
          <?php if(empty($records)) echo '<div class="text-sm text-muted">No records yet — add your first expense or income.</div>'; ?>
          <div class="space-y-3">
            <?php foreach($records as $r): ?>
              <div class="flex items-start justify-between p-3 border border-gray-50 rounded-lg">
                <div>
                  <div class="text-sm text-muted"><?= e(ucfirst($r['type'])) ?> • <?= e($r['category']) ?></div>
                  <div class="font-medium">Rs <?= number_format($r['amount'],2) ?></div>
                  <div class="text-xs text-muted"><?= e($r['note']) ?> • <?= e($r['recorded_at']) ?></div>
                </div>
                <div class="flex items-center gap-2">
                  <button onclick="toggleEdit(<?= $r['id'] ?>)" class="px-3 py-1 bg-white rounded-md border">Edit</button>
                  <form method="post" onsubmit="return confirm('Delete this record?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="rid" value="<?= $r['id'] ?>"><button class="px-3 py-1 bg-gradient-to-r from-pink-300 to-purple-300 text-white rounded-md">Delete</button></form>
                </div>
              </div>

              <div id="edit-<?= $r['id'] ?>" style="display:none" class="mt-3 p-3 border rounded-lg bg-pink-50">
                <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                  <input name="category" value="<?= e($r['category']) ?>" class="p-2 border rounded-lg">
                  <input name="amount" type="number" step="0.01" value="<?= e($r['amount']) ?>" class="p-2 border rounded-lg">
                  <input name="note" value="<?= e($r['note']) ?>" class="p-2 border rounded-lg">
                  <div class="flex gap-2 items-center">
                    <select name="type" class="p-2 border rounded-lg">
                      <option value="expense" <?= $r['type']==='expense'?'selected':'' ?>>Expense</option>
                      <option value="income" <?= $r['type']==='income'?'selected':'' ?>>Income</option>
                    </select>
                    <input type="hidden" name="action" value="edit_record">
                    <input type="hidden" name="rid" value="<?= $r['id'] ?>">
                    <button class="px-3 py-2 bg-white rounded-md border">Save</button>
                    <button type="button" onclick="toggleEdit(<?= $r['id'] ?>)" class="px-3 py-2 bg-white rounded-md border">Cancel</button>
                  </div>
                </form>
              </div>

            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <aside class="space-y-6">
        <div class="bg-white rounded-2xl p-6 shadow">
          <h3 class="font-semibold">Budget</h3>
          <form method="post" class="mt-3 space-y-3">
            <input name="monthly_budget" type="number" step="0.01" value="<?= e($budget) ?>" class="w-full p-3 border rounded-lg">
            <input type="hidden" name="action" value="set_budget">
            <button class="w-full py-3 rounded-lg bg-gradient-to-r from-white to-pink-50 border border-pink-100">Save budget</button>
          </form>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow">
          <h3 class="font-semibold">Charts</h3>
          <canvas id="expenseChart" class="mt-3"></canvas>
          <canvas id="incomeChart" class="mt-4"></canvas>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow text-sm text-muted">
          <div>Tip: Use categories to group spending (Food, Transport, Study).</div>
        </div>
      </aside>
    </section>

    <footer class="mt-6 text-center text-xs text-muted">Built for quick demos • Local only • SQLite</footer>

    <script>
      function toggleEdit(id){ const el=document.getElementById('edit-'+id); if(!el) return; el.style.display = (el.style.display==='none' || el.style.display==='') ? 'block' : 'none'; }
      const expenseData = <?= json_encode(array_values(array_map(function($c){ return $c['total']; }, $categories))); ?>;
      const expenseLabels = <?= json_encode(array_values(array_map(function($c){ return $c['category']; }, $categories))); ?>;
      const totalIncome = <?= json_encode($summary['income']); ?>;
      const totalExpense = <?= json_encode($summary['expense']); ?>;

      const ctx = document.getElementById('expenseChart');
      if (ctx) new Chart(ctx, { type:'doughnut', data:{ labels: expenseLabels, datasets:[{ data: expenseData }] }, options:{ responsive:true, plugins:{ legend:{ position:'bottom' } } } });

      const ctx2 = document.getElementById('incomeChart');
      if (ctx2) new Chart(ctx2, { type:'bar', data:{ labels:['Income','Expense'], datasets:[{ label:'Rs', data:[totalIncome,totalExpense] }] }, options:{ responsive:true } });
    </script>

    <?php endif; ?>
  </div>
</body>
</html>
