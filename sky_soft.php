<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/classes/SkySoftSqlServer.php';
require_once __DIR__ . '/classes/SkySoftImport.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$unlockError = '';
if (isset($_POST['settings_unlock_password'])) {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $unlockError = 'انتهت صلاحية الصفحة، حاول تاني';
    } elseif (Can::unlockSettings((string) $_POST['settings_unlock_password'])) {
        echo '<script>location.replace("sky_soft.php");</script>';
        exit;
    } else {
        $unlockError = 'كلمة المرور غلط';
    }
}

include __DIR__ . '/includes/navbar.php';
include __DIR__ . '/includes/sidebar.php';

if (!Can::settingsUnlocked()):
?>
<div class="content-wrapper">
  <section class="content pt-5">
    <div class="container" style="max-width: 420px;">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="mb-3"><i class="fas fa-lock text-primary ml-2"></i> الإعدادات محمية</h5>
          <?php if ($unlockError !== ''): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($unlockError, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>
          <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="password" name="settings_unlock_password" class="form-control mb-3" placeholder="كلمة المرور" required autofocus>
            <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-unlock ml-1"></i> فتح</button>
          </form>
        </div>
      </div>
    </div>
  </section>
</div>
<?php
    include __DIR__ . '/includes/footer.php';
    exit;
endif;

$tableReady = SkySoftSqlServer::tableReady($conn);
$cfg = $tableReady ? SkySoftSqlServer::load($conn) : SkySoftSqlServer::defaults();
$drivers = SkySoftSqlServer::availableDrivers();
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$hasSaved = trim((string) $cfg['server_name']) !== '' && trim((string) $cfg['database_name']) !== '';
$authLabel = $cfg['auth_type'] === 'sql' ? 'مستخدم SQL Server' : 'حساب ويندوز';
$canImport = Can::any('settings.sky_soft', 'settings.manage', 'system.manage');
$mapReady = SkySoftImport::mapReady($conn);
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'Sky Soft',
      icon: 'fa-database',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الإعدادات' => 'setting.php',
          'Sky Soft' => '',
      ],
      actions: $tableReady ? [[
          'label' => 'اتصال',
          'url' => '#skySoftConnectModal',
          'icon' => 'fa-plug',
          'class' => 'k-btn-primary',
          'attr' => 'data-toggle="modal" data-target="#skySoftConnectModal"',
      ]] : []
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <?php if (!$tableReady): ?>
        <div class="alert alert-warning">جدول الاتصال لسه مش موجود. شغّل تحديث قاعدة البيانات من الإعدادات الأول.</div>
      <?php endif; ?>

      <?php if ($drivers === []): ?>
        <div class="alert alert-danger">مفيش درايفر SQL Server متاح على السيرفر حالياً.</div>
      <?php else: ?>
        <div class="alert alert-light border">طريقة الاتصال المتاحة: <?= $e(implode('، ', $drivers)) ?></div>
      <?php endif; ?>

      <?= kody_card_start('اتصال قاعدة بيانات SQL Server', 'fa-plug') ?>
        <div id="sky-soft-summary">
          <?php if ($hasSaved): ?>
            <div class="mb-2"><strong>السيرفر:</strong> <span id="sky-sum-server"><?= $e($cfg['server_name']) ?></span></div>
            <div class="mb-2"><strong>القاعدة:</strong> <span id="sky-sum-db"><?= $e($cfg['database_name']) ?></span></div>
            <div class="mb-2"><strong>نوع الدخول:</strong> <span id="sky-sum-auth"><?= $e($authLabel) ?></span></div>
            <?php if (!empty($cfg['last_ok_at'])): ?>
              <div class="mb-2 text-success"><strong>آخر اتصال ناجح:</strong> <span id="sky-sum-ok"><?= $e($cfg['last_ok_at']) ?></span></div>
            <?php endif; ?>
            <?php if (trim((string) $cfg['last_message']) !== ''): ?>
              <div class="text-muted"><span id="sky-sum-msg"><?= $e($cfg['last_message']) ?></span></div>
            <?php endif; ?>
          <?php else: ?>
            <p class="text-muted mb-0">لسه مفيش بيانات اتصال محفوظة. اضغط اتصال واكتب بيانات SQL Server.</p>
          <?php endif; ?>
        </div>
        <button type="button" class="k-btn k-btn-primary mt-3" data-toggle="modal" data-target="#skySoftConnectModal" <?= $tableReady ? '' : 'disabled' ?>>
          <i class="fas fa-plug"></i> اتصال
        </button>
      <?= kody_card_end() ?>

      <?php if ($canImport): ?>
      <?= kody_card_start('نقل البيانات', 'fa-exchange-alt') ?>
        <p class="text-muted">كل زر بينقل نوع واحد من قاعدة Sky Soft المحفوظة. اللي موجود بنفس الاسم بيتساب زي ما هو.</p>
        <?php if (!$mapReady): ?>
          <div class="alert alert-warning">جدول ربط النقل لسه مش موجود. شغّل تحديث قاعدة البيانات من الإعدادات الأول.</div>
        <?php endif; ?>
        <input type="hidden" id="sky-soft-csrf" value="<?= $e($_SESSION['csrf_token']) ?>">
        <div class="d-flex flex-wrap" id="sky-soft-import-actions">
          <button type="button" class="k-btn k-btn-primary ml-2 mb-2" data-sky-import="groups" <?= ($tableReady && $hasSaved && $mapReady) ? '' : 'disabled' ?>>
            <i class="fas fa-layer-group"></i> نقل المجموعات
          </button>
          <button type="button" class="k-btn k-btn-primary ml-2 mb-2" data-sky-import="items" <?= ($tableReady && $hasSaved && $mapReady) ? '' : 'disabled' ?>>
            <i class="fas fa-boxes"></i> نقل الاصناف
          </button>
          <button type="button" class="k-btn k-btn-primary ml-2 mb-2" data-sky-import="suppliers" <?= ($tableReady && $hasSaved && $mapReady) ? '' : 'disabled' ?>>
            <i class="fas fa-truck"></i> نقل الموردين
          </button>
          <button type="button" class="k-btn k-btn-primary ml-2 mb-2" data-sky-import="customers" <?= ($tableReady && $hasSaved && $mapReady) ? '' : 'disabled' ?>>
            <i class="fas fa-users"></i> نقل العملاء
          </button>
        </div>
        <div id="sky-soft-import-result" class="mt-2 d-none"></div>
      <?= kody_card_end() ?>
      <?php endif; ?>
    </div>
  </section>
</div>

<style>
  #skySoftConnectModal .modal-content {
    max-height: calc(100vh - 2rem);
  }
  #skySoftConnectModal form {
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    flex: 1 1 auto;
  }
  #skySoftConnectModal .modal-body {
    overflow-y: auto;
    min-height: 0;
  }
  #skySoftConnectModal .modal-footer {
    flex-shrink: 0;
  }
</style>

<div class="modal fade" id="skySoftConnectModal" tabindex="-1" role="dialog" aria-labelledby="skySoftConnectModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-primary text-white py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0" id="skySoftConnectModalTitle">
          <i class="fas fa-database ml-2"></i> اتصال SQL Server
        </h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form id="sky-soft-form" autocomplete="off">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="k-label required" for="server_name">السيرفر</label>
              <input type="text" class="form-control" id="server_name" name="server_name" value="<?= $e($cfg['server_name']) ?>" placeholder="localhost\HADI" required>
              <small class="text-muted">مثال: localhost أو localhost\SQLEXPRESS</small>
            </div>
            <div class="col-md-3 mb-3">
              <label class="k-label" for="port">المنفذ</label>
              <input type="number" class="form-control" id="port" name="port" value="<?= $e($cfg['port']) ?>" min="1" max="65535" placeholder="اختياري">
              <small class="text-muted">سيبه فاضي مع السيرفر المسمّى</small>
            </div>
            <div class="col-md-3 mb-3">
              <label class="k-label required" for="database_name">قاعدة البيانات</label>
              <input type="text" class="form-control" id="database_name" name="database_name" value="<?= $e($cfg['database_name']) ?>" placeholder="SkySoft" required>
            </div>
          </div>

          <div class="row">
            <div class="col-md-4 mb-3">
              <label class="k-label" for="auth_type">نوع الدخول</label>
              <select class="form-control" id="auth_type" name="auth_type">
                <option value="windows" <?= $cfg['auth_type'] === 'windows' ? 'selected' : '' ?>>حساب ويندوز</option>
                <option value="sql" <?= $cfg['auth_type'] === 'sql' ? 'selected' : '' ?>>مستخدم SQL Server</option>
              </select>
            </div>
            <div class="col-md-4 mb-3 sky-sql-auth">
              <label class="k-label required" for="username">اسم المستخدم</label>
              <input type="text" class="form-control" id="username" name="username" value="<?= $e($cfg['username']) ?>" autocomplete="off">
            </div>
            <div class="col-md-4 mb-3 sky-sql-auth">
              <label class="k-label required" for="password">كلمة المرور</label>
              <input type="password" class="form-control" id="password" name="password" value="" placeholder="<?= !empty($cfg['has_password']) ? 'محفوظة — سيبه فاضي لو مش هتتغير' : '' ?>" autocomplete="new-password">
            </div>
          </div>

          <div id="sky-soft-result" class="d-none"></div>
        </div>
        <div class="modal-footer py-2">
          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">إغلاق</button>
          <button type="submit" class="btn btn-primary" id="sky-soft-connect" <?= $tableReady ? '' : 'disabled' ?>>
            <i class="fas fa-link ml-1"></i> اتصال
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
(function () {
  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function boot() {
    var form = document.getElementById('sky-soft-form');
    var auth = document.getElementById('auth_type');
    var resultBox = document.getElementById('sky-soft-result');
    var btn = document.getElementById('sky-soft-connect');
    if (!form || !auth || !resultBox || !btn) {
      return;
    }

    function toggleAuth() {
      var sql = auth.value === 'sql';
      document.querySelectorAll('.sky-sql-auth').forEach(function (el) {
        el.style.display = sql ? '' : 'none';
      });
      document.getElementById('username').required = sql;
    }

    function showResult(ok, html) {
      resultBox.classList.remove('d-none');
      resultBox.innerHTML = '<div class="alert ' + (ok ? 'alert-success' : 'alert-danger') + '">' + html + '</div>';
    }

    auth.addEventListener('change', toggleAuth);
    toggleAuth();

    var importLabels = {
      groups: 'نقل المجموعات',
      items: 'نقل الاصناف',
      suppliers: 'نقل الموردين',
      customers: 'نقل العملاء'
    };
    var importBox = document.getElementById('sky-soft-import-result');
    var importButtons = document.querySelectorAll('[data-sky-import]');

    function showImport(ok, html) {
      if (!importBox) {
        return;
      }
      importBox.classList.remove('d-none');
      importBox.innerHTML = '<div class="alert ' + (ok ? 'alert-success' : 'alert-warning') + '">' + html + '</div>';
    }

    importButtons.forEach(function (importBtn) {
      importBtn.addEventListener('click', function () {
        var kind = importBtn.getAttribute('data-sky-import');
        var label = importLabels[kind] || 'النقل';
        if (!window.confirm(label + '؟ الحاجات الموجودة بنفس الاسم هتتساب زي ما هي.')) {
          return;
        }
        var csrf = document.getElementById('sky-soft-csrf');
        var body = new FormData();
        body.append('csrf_token', csrf ? csrf.value : '');
        body.append('kind', kind);
        importButtons.forEach(function (btn) { btn.disabled = true; });
        var oldHtml = importBtn.innerHTML;
        importBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري النقل...';
        if (importBox) {
          importBox.classList.add('d-none');
        }

        fetch('ajax/sky_soft_import.php', {
          method: 'POST',
          body: body,
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (res) {
          return res.json();
        }).then(function (json) {
          json = json || {};
          var notes = (json.notes || []).map(function (note) {
            return '<div class="small">' + esc(note) + '</div>';
          }).join('');
          var html = '<strong>' + esc(json.message || (json.ok ? 'تم النقل' : 'فشل النقل')) + '</strong>' + notes;
          showImport(!!json.ok, html);
        }).catch(function () {
          showImport(false, 'تعذّر تنفيذ طلب النقل');
        }).finally(function () {
          importButtons.forEach(function (btn) { btn.disabled = false; });
          importBtn.innerHTML = oldHtml;
        });
      });
    });

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      btn.disabled = true;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الاتصال...';
      resultBox.classList.add('d-none');

      fetch('ajax/sky_soft_connect.php', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      }).then(function (res) {
        return res.json();
      }).then(function (json) {
        json = json || {};
        if (!json.ok) {
          showResult(false, esc(json.message || 'فشل الاتصال'));
          return;
        }
        var tables = (json.tables || []).map(function (name) {
          return '<span class="badge badge-light border ml-1 mb-1">' + esc(name) + '</span>';
        }).join('');
        var html = '<strong>' + esc(json.message || 'تم الاتصال') + '</strong>'
          + '<div class="mt-2">السيرفر: ' + esc(json.server || '') + '</div>'
          + '<div>القاعدة: ' + esc(json.database || '') + '</div>'
          + '<div>عدد الجداول: ' + esc(String(json.table_count || 0)) + '</div>'
          + '<div class="small mt-1">' + esc(json.version || '') + '</div>';
        if (tables) {
          html += '<div class="mt-2">' + tables + '</div>';
        }
        showResult(true, html);
        document.querySelectorAll('[data-sky-import]').forEach(function (btn) {
          btn.disabled = false;
        });
        var summary = document.getElementById('sky-soft-summary');
        if (summary) {
          summary.innerHTML = '<div class="mb-2"><strong>السيرفر:</strong> <span id="sky-sum-server">' + esc(document.getElementById('server_name').value) + '</span></div>'
            + '<div class="mb-2"><strong>القاعدة:</strong> <span id="sky-sum-db">' + esc(json.database || document.getElementById('database_name').value) + '</span></div>'
            + '<div class="mb-2"><strong>نوع الدخول:</strong> <span id="sky-sum-auth">' + esc(auth.value === 'sql' ? 'مستخدم SQL Server' : 'حساب ويندوز') + '</span></div>'
            + '<div class="text-success"><strong>آخر اتصال:</strong> ناجح</div>';
        }
      }).catch(function () {
        showResult(false, 'تعذّر تنفيذ طلب الاتصال');
      }).finally(function () {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-link ml-1"></i> اتصال';
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
