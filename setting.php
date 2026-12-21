<?php include('includes/header.php'); ?>


<?php
require_once __DIR__ . '/includes/license.php';
$licenseStatus = kody_license_status();
$licenseMac = (string) ($licenseStatus['mac'] ?? '');
$licenseOk = !empty($licenseStatus['licensed']);
?>

<?php include('includes/navbar.php'); ?>
<?php include('includes/sidebar.php'); ?>

<?php
// الإعدادات بباسورد ثابت، وبتفضل مفتوحة نص ساعة
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}
$unlockError = '';
if (isset($_POST['settings_unlock_password'])) {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $unlockError = 'انتهت صلاحية الصفحة، حاول تاني';
    } elseif (Can::unlockSettings((string) $_POST['settings_unlock_password'])) {
        echo '<script>location.replace("setting.php");</script>';
        exit;
    } else {
        $unlockError = 'كلمة المرور غلط';
    }
}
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
    include('includes/footer.php');
    exit;
endif;
?>

<style>
  .settings-vertical-pills .nav-link {
    color: var(--text-secondary) !important;
    background-color: transparent;
    border-right: 4px solid transparent;
  }
  .settings-vertical-pills .nav-link.active {
    color: var(--accent-color) !important;
    background-color: var(--bg-surface) !important;
    box-shadow: var(--shadow-sm);
    border-right: 4px solid var(--accent-color) !important;
  }
  .settings-vertical-pills .nav-link:hover:not(.active) {
    background-color: var(--bg-hover) !important;
    color: var(--text-main) !important;
  }
</style>

<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2 align-items-center">
        <div class="col-sm-6">
          <h1 class="m-0 text-dark"><i class="fas fa-sliders-h text-primary ml-2"></i> الإعدادات العامة</h1>
        </div>
        <div class="col-sm-6">
          <ol class="breadcrumb float-sm-left m-0 bg-transparent p-0">
            <li class="breadcrumb-item"><a href="dashboard.php">الرئيسية</a></li>
            <li class="breadcrumb-item active">الإعدادات</li>
          </ol>
        </div>
      </div>
      <?php if ($licenseOk): ?>
      <div class="alert alert-success border-0 shadow-sm mb-3">
        <i class="fas fa-check-circle ml-2"></i>
        <strong>النسخة مرخصة</strong>
        <span class="mr-2">— <?= htmlspecialchars($licenseMac, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <?php else: ?>
      <div class="alert alert-danger border-0 shadow-sm mb-3">
        <i class="fas fa-times-circle ml-2"></i>
        <strong>النسخة غير مرخصة</strong>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="content">
    <div class="container-fluid">

      <form action="do/doedit_settings.php" method="post" id="settings-main-form" enctype="multipart/form-data">

        <div class="row">
          <!-- قائمة التبويبات الجانبية (شبه تطبيقات سطح المكتب) -->
          <div class="col-md-3 mb-4">
            <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
              <div class="card-header bg-dark text-white border-0 py-3 text-center" style="background-color: #1a202c !important;">
                <h5 class="mb-0 fw-bold"><i class="fas fa-cog fa-spin ml-2"></i> لوحة الإعدادات</h5>
              </div>
              <div class="card-body p-2 bg-light">
                <div class="nav flex-column nav-pills settings-vertical-pills" id="settingsTabs" role="tablist" aria-orientation="vertical">
                  <a class="nav-link active py-3 px-4 mb-2 d-flex align-items-center" id="company-tab" data-toggle="pill" href="#tab-company" role="tab" aria-controls="tab-company" aria-selected="true" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-building ml-3" style="font-size: 1.1rem; width: 20px;"></i> الشركة واللغة
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="invoices-tab" data-toggle="pill" href="#tab-invoices" role="tab" aria-controls="tab-invoices" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-file-invoice-dollar ml-3" style="font-size: 1.1rem; width: 20px;"></i> فواتير البيع والشراء
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="manufacturing-tab" data-toggle="pill" href="#tab-manufacturing" role="tab" aria-controls="tab-manufacturing" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-industry ml-3" style="font-size: 1.1rem; width: 20px;"></i> التصنيع
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="pos-tab" data-toggle="pill" href="#tab-pos" role="tab" aria-controls="tab-pos" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-cash-register ml-3" style="font-size: 1.1rem; width: 20px;"></i> نقطة البيع (POS)
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="themes-tab" data-toggle="pill" href="#tab-themes" role="tab" aria-controls="tab-themes" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-palette ml-3" style="font-size: 1.1rem; width: 20px;"></i> سمة النظام (Themes)
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="commissions-tab" data-toggle="pill" href="#tab-commissions" role="tab" aria-controls="tab-commissions" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-percent ml-3" style="font-size: 1.1rem; width: 20px;"></i> إعدادات العمولات
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="sidebar-tab" data-toggle="pill" href="#tab-sidebar" role="tab" aria-controls="tab-sidebar" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-eye ml-3" style="font-size: 1.1rem; width: 20px;"></i> الشريط الجانبي
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="print-tab" data-toggle="pill" href="#tab-print" role="tab" aria-controls="tab-print" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-print ml-3" style="font-size: 1.1rem; width: 20px;"></i> إعدادات الطباعة
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="barcode-tab" data-toggle="pill" href="#tab-barcode" role="tab" aria-controls="tab-barcode" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-barcode ml-3" style="font-size: 1.1rem; width: 20px;"></i> تصميم الباركود
                  </a>
                  <?php if (Can::check('system.manage')): ?>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="license-tab" data-toggle="pill" href="#tab-license" role="tab" aria-controls="tab-license" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-key ml-3" style="font-size: 1.1rem; width: 20px;"></i> الترخيص
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="database-tab" data-toggle="pill" href="#tab-database" role="tab" aria-controls="tab-database" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fas fa-database ml-3" style="font-size: 1.1rem; width: 20px;"></i> قاعدة البيانات
                  </a>
                  <a class="nav-link py-3 px-4 mb-2 d-flex align-items-center" id="system-tab" data-toggle="pill" href="#tab-system" role="tab" aria-controls="tab-system" aria-selected="false" style="border-radius: 8px; font-weight: 600; transition: all 0.2s ease;">
                    <i class="fab fa-git-alt ml-3" style="font-size: 1.1rem; width: 20px;"></i> تحديث النظام (Git)
                  </a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <!-- محتوى التبويبات الفعلي -->
          <div class="col-md-9">
            <div class="tab-content" id="settingsTabsContent">
              
              <!-- 1. الشركة واللغة -->
              <div class="tab-pane fade show active" id="tab-company" role="tabpanel" aria-labelledby="company-tab">
                <div class="card card-primary card-outline shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-primary font-weight-bold mb-0"><i class="fas fa-building ml-2"></i> بيانات الشركة واللغة</h3>
                  </div>
                  <div class="card-body">
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="companyname">اسم الشركة</label>
                          <input type="text" class="form-control" id="companyname" name="companyname"
                                 value="<?= htmlspecialchars($rowstg['company_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="companytel">هاتف الشركة</label>
                          <input type="text" class="form-control" id="companytel" name="companytel"
                                 value="<?= htmlspecialchars($rowstg['company_tel'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-12">
                        <div class="form-group">
                          <label for="companyadd">عنوان الشركة</label>
                          <input type="text" class="form-control" id="companyadd" name="companyadd"
                                 value="<?= htmlspecialchars($rowstg['company_add'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <!-- حقل رفع لوجو الشركة -->
                      <div class="col-12">
                        <div class="form-group">
                          <label>شعار الشركة (اللوجو)</label>
                          <div class="d-flex align-items-center flex-wrap" style="gap: 16px;">
                            <?php
                              $current_logo = $rowstg['company_logo'] ?? '';
                              $logo_src = '';
                              if (!empty($current_logo) && file_exists(__DIR__ . '/assets/logo/' . $current_logo)) {
                                  $logo_src = 'assets/logo/' . htmlspecialchars($current_logo, ENT_QUOTES, 'UTF-8');
                              } elseif (file_exists(__DIR__ . '/assets/logo/logo.jpg')) {
                                  $logo_src = 'assets/logo/logo.jpg';
                              }
                            ?>
                            <?php if ($logo_src): ?>
                              <img id="logo-preview" src="<?= $logo_src ?>?v=<?= time() ?>" alt="لوجو الشركة"
                                style="height: 70px; width: auto; max-width: 200px; border-radius: 8px; border: 2px solid #dee2e6; object-fit: contain; background: #f8f9fa; padding: 4px;">
                            <?php else: ?>
                              <div id="logo-preview-placeholder" style="height: 70px; width: 120px; border-radius: 8px; border: 2px dashed #dee2e6; display: flex; align-items: center; justify-content: center; background: #f8f9fa; color: #adb5bd; font-size: 0.8rem;">
                                <i class="fas fa-image fa-2x"></i>
                              </div>
                            <?php endif; ?>
                            <div>
                              <div class="custom-file" style="width: 280px;">
                                <input type="file" class="custom-file-input" id="company_logo" name="company_logo" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
                                <label class="custom-file-label text-right" for="company_logo">اختر صورة اللوجو...</label>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="lang-select">لغة الواجهة</label>
                          <select class="form-control" id="lang-select" name="lang">
                            <option value="ar" <?= (($rowstg['lang'] ?? '') === 'ar') ? 'selected' : '' ?>>العربية</option>
                            <option value="en" <?= (($rowstg['lang'] ?? '') === 'en') ? 'selected' : '' ?>>English</option>
                            <option value="fr" <?= (($rowstg['lang'] ?? '') === 'fr') ? 'selected' : '' ?>>Français</option>
                            <option value="gr" <?= (($rowstg['lang'] ?? '') === 'gr') ? 'selected' : '' ?>>Deutsch</option>
                            <option value="sp" <?= (($rowstg['lang'] ?? '') === 'sp') ? 'selected' : '' ?>>Español</option>
                            <option value="trk" <?= (($rowstg['lang'] ?? '') === 'trk') ? 'selected' : '' ?>>Türkçe</option>
                            <option value="ch" <?= (($rowstg['lang'] ?? '') === 'ch') ? 'selected' : '' ?>>中文</option>
                            <option value="hn" <?= (($rowstg['lang'] ?? '') === 'hn') ? 'selected' : '' ?>>हिन्दी</option>
                            <option value="urd" <?= (($rowstg['lang'] ?? '') === 'urd') ? 'selected' : '' ?>>اردو</option>
                          </select>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="edit_pass">كلمة مرور حماية التعديل داخل النظام</label>
                          <input type="text" class="form-control" id="edit_pass" name="edit_pass"
                                 value="<?= htmlspecialchars($rowstg['edit_pass'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="generalMac">عنوان MAC للسيرفر</label>
                          <input type="text" class="form-control" id="generalMac" readonly
                                 value="<?= htmlspecialchars($licenseMac !== '' ? $licenseMac : 'تعذر قراءة MAC', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="generalLicenseKey">مفتاح الترخيص</label>
                          <div class="input-group">
                            <input type="text" class="form-control" id="generalLicenseKey" autocomplete="off" placeholder="XXXX-XXXX-XXXX-XXXX"
                                   value="<?= htmlspecialchars((string) ($licenseStatus['key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="input-group-append">
                              <button type="button" class="btn btn-primary js-save-license" data-input="generalLicenseKey" data-msg="generalLicenseMsg">حفظ</button>
                            </div>
                          </div>
                          <div id="generalLicenseMsg" class="mt-2"></div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- فواتير البيع والشراء -->
              <div class="tab-pane fade" id="tab-invoices" role="tabpanel" aria-labelledby="invoices-tab">
                <div class="card card-outline card-primary shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-primary font-weight-bold mb-0">
                      <i class="fas fa-file-invoice-dollar ml-2"></i> إعدادات فواتير البيع والشراء
                    </h3>
                  </div>
                  <div class="card-body">
                    <div class="card bg-light border p-3 mb-3" style="border-radius: 10px;">
                      <div class="d-flex align-items-center justify-content-between flex-wrap">
                        <div class="pr-3 mb-2 mb-md-0" style="max-width: 80%;">
                          <label for="allow_all_accounts" class="h6 font-weight-bold mb-0 text-dark d-block">
                            <i class="fas fa-users-cog text-primary ml-1"></i> البيع والشراء لجميع الحسابات (عملاء وموردين)
                          </label>
                        </div>
                        <div class="custom-control custom-switch custom-switch-lg pt-1">
                          <input type="checkbox" class="custom-control-input" id="allow_all_accounts" name="allow_all_accounts" value="1"
                                 <?= (!empty($rowstg['allow_all_accounts'])) ? 'checked' : '' ?>>
                          <label class="custom-control-label" for="allow_all_accounts" style="cursor: pointer; font-size: 1.1rem;"></label>
                        </div>
                      </div>
                    </div>
                    <?php
                    $valueAffectsOptions = ['price' => 'السعر', 'qty' => 'الكمية'];
                    $valueAffectsFields = [
                        'sales_value_affects'    => 'تغيير القيمة في فواتير المبيعات والكاشير يؤثر على',
                        'purchase_value_affects' => 'تغيير القيمة في فواتير المشتريات يؤثر على',
                    ];
                    foreach ($valueAffectsFields as $vaField => $vaLabel) {
                        $vaCurrent = ($rowstg[$vaField] ?? 'price') === 'qty' ? 'qty' : 'price';
                    ?>
                    <div class="card bg-light border p-3 mb-3" style="border-radius: 10px;">
                      <div class="d-flex align-items-center justify-content-between flex-wrap">
                        <div class="pr-3 mb-2 mb-md-0" style="max-width: 70%;">
                          <label for="<?= $vaField ?>" class="h6 font-weight-bold mb-0 text-dark d-block">
                            <i class="fas fa-calculator text-primary ml-1"></i> <?= $vaLabel ?>
                          </label>
                        </div>
                        <select class="form-control" id="<?= $vaField ?>" name="<?= $vaField ?>" style="max-width: 160px;">
                          <?php foreach ($valueAffectsOptions as $vaKey => $vaText) { ?>
                            <option value="<?= $vaKey ?>" <?= $vaCurrent === $vaKey ? 'selected' : '' ?>><?= $vaText ?></option>
                          <?php } ?>
                        </select>
                      </div>
                    </div>
                    <?php } ?>
                  </div>
                </div>
              </div>

              <div class="tab-pane fade" id="tab-manufacturing" role="tabpanel" aria-labelledby="manufacturing-tab">
                <div class="card card-outline card-primary shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-primary font-weight-bold mb-0">
                      <i class="fas fa-industry ml-2"></i> التصنيع
                    </h3>
                  </div>
                  <div class="card-body">
                    <div class="card bg-light border p-3 mb-0" style="border-radius: 10px;">
                      <div class="d-flex align-items-center justify-content-between flex-wrap">
                        <div class="pr-3 mb-2 mb-md-0" style="max-width: 80%;">
                          <label for="mfg_shift_batch" class="h6 font-weight-bold mb-0 text-dark d-block">
                            التصنيع من الشيفت
                          </label>
                        </div>
                        <div class="custom-control custom-switch custom-switch-lg pt-1">
                          <input type="checkbox" class="custom-control-input" id="mfg_shift_batch" name="mfg_shift_batch" value="1"
                                 <?= (!empty($rowstg['mfg_shift_batch'])) ? 'checked' : '' ?>>
                          <label class="custom-control-label" for="mfg_shift_batch" style="cursor: pointer; font-size: 1.1rem;"></label>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 2. نقطة البيع -->
              <div class="tab-pane fade" id="tab-pos" role="tabpanel" aria-labelledby="pos-tab">
                <div class="card card-outline card-info shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-info font-weight-bold mb-0"><i class="fas fa-cash-register ml-2"></i> إعدادات نقطة البيع (POS)</h3>
                  </div>
                  <div class="card-body">
                    <div class="row">
                      <div class="col-lg-6">
                        <div class="form-group">
                          <label for="pos_type">نوع نظام POS</label>
                          <select class="form-control" id="pos_type" name="pos_type">
                            <option value="barcode" <?= (($rowstg['pos_type'] ?? 'barcode') === 'barcode') ? 'selected' : '' ?>>POS عادي (باركود)</option>
                            <option value="clothes" <?= (($rowstg['pos_type'] ?? 'barcode') === 'clothes') ? 'selected' : '' ?>>POS ملابس</option>
                            <option value="market" <?= (($rowstg['pos_type'] ?? 'barcode') === 'market' || ($rowstg['pos_type'] ?? '') === 'supermarket') ? 'selected' : '' ?>>POS ماركت</option>
                          </select>
                        </div>
                      </div>
                      <div class="col-lg-6">
                        <div class="form-group">
                          <label for="pos_icon_size_barcode">حجم أيقونات باركود المطعم</label>
                          <select class="form-control" id="pos_icon_size_barcode" name="pos_icon_size_barcode">
                            <?php
                            $posIconSizeOptions = ['small' => 'صغير', 'medium' => 'متوسط', 'large' => 'كبير', 'xlarge' => 'كبير جداً'];
                            $posIconBarcode = (string) ($rowstg['pos_icon_size_barcode'] ?? 'medium');
                            if (!isset($posIconSizeOptions[$posIconBarcode])) {
                                $posIconBarcode = 'medium';
                            }
                            foreach ($posIconSizeOptions as $posIconVal => $posIconLabel) {
                                $posIconSel = ($posIconBarcode === $posIconVal) ? 'selected' : '';
                                echo '<option value="' . $posIconVal . '" ' . $posIconSel . '>' . $posIconLabel . '</option>';
                            }
                            ?>
                          </select>
                        </div>
                      </div>
                      <div class="col-lg-6">
                        <div class="form-group">
                          <label for="pos_icon_size_clothes">حجم أيقونات الملابس</label>
                          <select class="form-control" id="pos_icon_size_clothes" name="pos_icon_size_clothes">
                            <?php
                            $posIconClothes = (string) ($rowstg['pos_icon_size_clothes'] ?? 'medium');
                            if (!isset($posIconSizeOptions[$posIconClothes])) {
                                $posIconClothes = 'medium';
                            }
                            foreach ($posIconSizeOptions as $posIconVal => $posIconLabel) {
                                $posIconSel = ($posIconClothes === $posIconVal) ? 'selected' : '';
                                echo '<option value="' . $posIconVal . '" ' . $posIconSel . '>' . $posIconLabel . '</option>';
                            }
                            ?>
                          </select>
                        </div>
                      </div>
                       <div class="col-lg-6">
                         <div class="form-group">
                           <label for="pos_cat_size_tables">حجم أزرار التصنيفات</label>
                           <select class="form-control" id="pos_cat_size_tables" name="pos_cat_size_tables">
                             <?php
                             $posCatSizeTables = (string) ($rowstg['pos_cat_size_tables'] ?? 'medium');
                             if (!isset($posIconSizeOptions[$posCatSizeTables])) {
                                 $posCatSizeTables = 'medium';
                             }
                             foreach ($posIconSizeOptions as $posIconVal => $posIconLabel) {
                                 $posIconSel = ($posCatSizeTables === $posIconVal) ? 'selected' : '';
                                 echo '<option value="' . $posIconVal . '" ' . $posIconSel . '>' . $posIconLabel . '</option>';
                             }
                             ?>
                           </select>
                         </div>
                       </div>
                      <div class="col-lg-6">
                        <div class="form-group">
                          <label class="d-block">حماية POS بكلمة مرور</label>
                          <div class="custom-control custom-switch pt-1">
                            <input type="checkbox" class="custom-control-input" id="pos_has_password" name="pos_has_password" value="1"
                                   <?= (!empty($rowstg['pos_has_password'])) ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="pos_has_password">طلب مسح باركود قبل فتح POS</label>
                          </div>
                        </div>
                      </div>
                      <div class="col-lg-6">
                        <div class="form-group">
                          <label class="d-block">جرد أعمى عند تقفيل الشيفت</label>
                          <div class="custom-control custom-switch pt-1">
                            <input type="checkbox" class="custom-control-input" id="pos_blind_close" name="pos_blind_close" value="1"
                                   <?= (!empty($rowstg['pos_blind_close'])) ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="pos_blind_close">الكاشير ميشوفش المبلغ المتوقع قبل ما يدخل الجرد</label>
                          </div>
                        </div>
                      </div>
                      <?php
                      require_once __DIR__ . '/includes/scale_barcode.php';
                      $scaleCfg = kody_scale_config($rowstg);
                      $scaleReady = array_key_exists('scale_enabled', $rowstg);
                      ?>
                      <?php if (!$scaleReady) { ?>
                      <div class="col-12">
                        <div class="alert alert-warning">
                          <i class="fas fa-weight ml-1"></i> إعدادات أصناف الميزان محتاجة تحديث قاعدة البيانات:
                          شغّل الملف <code>071_scale_items_settings.sql</code> من تاب "قاعدة البيانات" وبعدين افتح الصفحة تاني.
                        </div>
                      </div>
                      <?php } ?>
                      <?php if ($scaleReady) { ?>
                      <div class="col-12">
                        <div class="card bg-light border p-3 mb-3" style="border-radius: 10px;">
                          <div class="custom-control custom-switch mb-2">
                            <input type="checkbox" class="custom-control-input" id="scale_enabled" name="scale_enabled" value="1"
                                   <?= $scaleCfg['enabled'] ? 'checked' : '' ?>>
                            <label class="custom-control-label font-weight-bold" for="scale_enabled">استخدام أصناف الميزان</label>
                          </div>
                          <div class="row" id="scaleFields">
                            <div class="col-md-3 col-6">
                              <label for="scale_prefix">الرقم الثابت في البداية</label>
                              <input type="text" class="form-control text-center" dir="ltr" id="scale_prefix" name="scale_prefix"
                                     maxlength="6" pattern="[0-9]{1,6}" value="<?= htmlspecialchars($scaleCfg['prefix'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-3 col-6">
                              <label for="scale_code_digits">Barcode digits (أرقام الصنف)</label>
                              <input type="number" class="form-control text-center" id="scale_code_digits" name="scale_code_digits"
                                     min="1" max="9" value="<?= $scaleCfg['code_digits'] ?>">
                            </div>
                            <div class="col-md-3 col-6">
                              <label for="scale_qty_digits">Qty digits (أرقام الكمية)</label>
                              <input type="number" class="form-control text-center" id="scale_qty_digits" name="scale_qty_digits"
                                     min="1" max="9" value="<?= $scaleCfg['qty_digits'] ?>">
                            </div>
                            <div class="col-md-3 col-6">
                              <label for="scale_qty_divisor">قسمة رقم الكمية على</label>
                              <input type="number" class="form-control text-center" id="scale_qty_divisor" name="scale_qty_divisor"
                                     min="1" value="<?= $scaleCfg['qty_divisor'] ?>" title="1000 = الجرامات تتحول لكيلو">
                            </div>
                            <div class="col-md-3 col-6 mt-2">
                              <label for="scale_from">بداية باركودات الميزان من</label>
                              <input type="number" class="form-control text-center" id="scale_from" name="scale_from"
                                     min="1" value="<?= $scaleCfg['from'] ?>">
                            </div>
                            <div class="col-md-3 col-6 mt-2">
                              <label for="scale_to">إلى</label>
                              <input type="number" class="form-control text-center" id="scale_to" name="scale_to"
                                     min="1" value="<?= $scaleCfg['to'] ?>">
                            </div>
                            <div class="col-md-6 mt-2 align-self-end">
                              <small class="text-muted d-block" id="scaleExample"></small>
                            </div>
                          </div>
                        </div>
                      </div>
                      <script>
                      (function () {
                        function pad(n, len) { n = String(n); while (n.length < len) n = '0' + n; return n; }
                        function render() {
                          var prefix = (document.getElementById('scale_prefix').value || '').replace(/\D/g, '');
                          var cd = parseInt(document.getElementById('scale_code_digits').value, 10) || 0;
                          var qd = parseInt(document.getElementById('scale_qty_digits').value, 10) || 0;
                          var from = parseInt(document.getElementById('scale_from').value, 10) || 0;
                          var div = parseInt(document.getElementById('scale_qty_divisor').value, 10) || 1;
                          var on = document.getElementById('scale_enabled').checked;
                          var qtyRaw = Math.min(1500, Math.pow(10, qd) - 1);
                          document.getElementById('scaleExample').textContent = on && cd > 0 && qd > 0
                            ? 'مثال: ' + prefix + pad(from, cd) + pad(qtyRaw, qd) + ' = الصنف ' + from + '، الكمية ' + (qtyRaw / div) + ' (الطول ' + (prefix.length + cd + qd) + ' + خانة تحقق اختيارية)'
                            : '';
                        }
                        document.addEventListener('input', function (e) { if (e.target.closest('#scaleFields')) render(); });
                        document.getElementById('scale_enabled').addEventListener('change', render);
                        render();
                      })();
                      </script>
                      <?php } ?>
                    </div>
                    <hr class="my-3">
                    <h5 class="text-muted mb-3"><i class="fas fa-link ml-2"></i> الحسابات الافتراضية للكاشير</h5>
                    <div class="row">
                      <div class="col-md-6 col-lg-4">
                        <div class="form-group">
                          <label for="acc_rent">إيجار مستحق (حساب)</label>
                          <input type="number" class="form-control" id="acc_rent" name="acc_rent"
                                 value="<?= htmlspecialchars((string)($rowstg['acc_rent'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6 col-lg-4">
                        <div class="form-group">
                          <label for="def_pos_client">عميل الكاشير الافتراضي</label>
                          <input type="number" class="form-control" id="def_pos_client" name="def_pos_client"
                                 value="<?= htmlspecialchars((string)($rowstg['def_pos_client'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6 col-lg-4">
                        <div class="form-group">
                          <label for="def_pos_store">مخزن الكاشير الافتراضي</label>
                          <input type="number" class="form-control" id="def_pos_store" name="def_pos_store"
                                 value="<?= htmlspecialchars((string)($rowstg['def_pos_store'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6 col-lg-4">
                        <div class="form-group">
                          <label for="def_pos_employee">موظف الكاشير الافتراضي</label>
                          <input type="number" class="form-control" id="def_pos_employee" name="def_pos_employee"
                                 value="<?= htmlspecialchars((string)($rowstg['def_pos_employee'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6 col-lg-4">
                        <div class="form-group">
                          <label for="def_pos_fund">صندوق الكاشير الافتراضي</label>
                          <input type="number" class="form-control" id="def_pos_fund" name="def_pos_fund"
                                 value="<?= htmlspecialchars((string)($rowstg['def_pos_fund'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 3. سمة النظام -->
              <div class="tab-pane fade" id="tab-themes" role="tabpanel" aria-labelledby="themes-tab">
                <div class="card card-outline card-secondary shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-secondary font-weight-bold mb-0"><i class="fas fa-palette ml-2"></i> سمة النظام (Themes)</h3>
                  </div>
                  <div class="card-body">
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group">
                          <?php $dbTheme = kody_normalize_theme($rowstg['bodycolor'] ?? '') ?? 'light'; ?>
                          <label for="bodycolor">الوضع الافتراضي للنظام (Light / Dark)</label>
                          <select class="form-control" id="bodycolor" name="bodycolor">
                            <option value="light" <?= ($dbTheme === 'light') ? 'selected' : '' ?>>الوضع الفاتح (Light)</option>
                            <option value="dark" <?= ($dbTheme === 'dark') ? 'selected' : '' ?>>الوضع الداكن (Dark)</option>
                          </select>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="ui_font">نوع الخط</label>
                          <?php
                            $fontCookie = isset($_COOKIE['ui_font']) ? preg_replace('/[^a-z0-9_]/', '', (string) $_COOKIE['ui_font']) : 'playpen';
                            $fontOptions = [
                              'playpen' => 'Playpen Sans Arabic (الافتراضي)',
                              'arabic_script' => 'Arabic Type Script (Amiri)',
                              'cairo' => 'Cairo',
                              'tajawal' => 'Tajawal',
                              'source_sans' => 'Source Sans Pro',
                              'tahoma' => 'Tahoma',
                              'segoe' => 'Segoe UI',
                              'arial' => 'Arial',
                            ];
                            if ($fontCookie === '' || !isset($fontOptions[$fontCookie])) {
                              $fontCookie = 'playpen';
                            }
                          ?>
                          <select class="form-control" id="ui_font" name="ui_font">
                            <?php
                              $fontFamilyPreview = [
                                'playpen' => "'Playpen Sans Arabic', cursive",
                                'arabic_script' => "'Amiri', 'Traditional Arabic', serif",
                                'cairo' => "'Cairo', sans-serif",
                                'tajawal' => "'Tajawal', sans-serif",
                                'source_sans' => "'Source Sans Pro', sans-serif",
                                'tahoma' => 'Tahoma, sans-serif',
                                'segoe' => "'Segoe UI', sans-serif",
                                'arial' => 'Arial, sans-serif',
                              ];
                              foreach ($fontOptions as $fontKey => $fontLabel):
                            ?>
                              <option value="<?= htmlspecialchars($fontKey, ENT_QUOTES, 'UTF-8') ?>"
                                      <?= ($fontCookie === $fontKey) ? 'selected' : '' ?>
                                      style="font-family: <?= htmlspecialchars($fontFamilyPreview[$fontKey], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($fontLabel, ENT_QUOTES, 'UTF-8') ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 4. إعدادات العمولات -->
              <div class="tab-pane fade" id="tab-commissions" role="tabpanel" aria-labelledby="commissions-tab">
                <div class="card card-outline card-danger shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-danger font-weight-bold mb-0"><i class="fas fa-percent ml-2"></i> إعدادات العمولات</h3>
                  </div>
                  <div class="card-body">
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="emp_commission">عمولة الموظفين (%)</label>
                          <input type="number" step="0.01" min="0" max="100" class="form-control" id="emp_commission" name="emp_commission"
                                 value="<?= htmlspecialchars((string)($rowstg['emp_commission'] ?? '0.00'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="user_commission">عمولة المستخدمين (%)</label>
                          <input type="number" step="0.01" min="0" max="100" class="form-control" id="user_commission" name="user_commission"
                                 value="<?= htmlspecialchars((string)($rowstg['user_commission'] ?? '0.00'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 5. ظهور القوائم -->
              <div class="tab-pane fade" id="tab-sidebar" role="tabpanel" aria-labelledby="sidebar-tab">
                <div class="card card-outline card-warning shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-warning font-weight-bold mb-0"><i class="fas fa-eye ml-2"></i> ظهور القوائم في الشريط الجانبي</h3>
                  </div>
                  <div class="card-body p-0">
                    <div class="table-responsive">
                      <table class="table table-hover table-striped mb-0 text-center">
                        <thead class="thead-light">
                          <tr>
                            <th class="py-3" style="width:60%">القائمة</th>
                            <th class="py-3" style="width:40%">الظهور (1 = ظاهر، 0 = مخفي)</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-key text-warning ml-2"></i> التأجير</td>
                            <td class="px-4"><input type="number" name="showrent" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showrent'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-clinic-medical text-info ml-2"></i> العيادات</td>
                            <td class="px-4"><input type="number" name="showclinc" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showclinc'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-credit-card text-danger ml-2"></i> الكروت</td>
                            <td class="px-4"><input type="number" name="showcards" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showcards'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-user-check text-info ml-2"></i> الزيارات</td>
                            <td class="px-4"><input type="number" name="showvisits" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showvisits'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-users text-primary ml-2"></i> الموارد البشرية</td>
                            <td class="px-4"><input type="number" name="showhr" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showhr'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-bolt text-warning ml-2"></i> Pulse (التقييم اللحظي)</td>
                            <td class="px-4"><input type="number" name="showpulse" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showpulse'] ?? '1'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-user-check text-success ml-2"></i> الحضور</td>
                            <td class="px-4"><input type="number" name="showatt" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showatt'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                          <tr>
                            <td class="text-right px-4"><i class="fas fa-money-bill-wave text-secondary ml-2"></i> المرتبات</td>
                            <td class="px-4"><input type="number" name="showpayroll" class="form-control form-control-sm mx-auto" style="max-width: 120px;" min="0" max="1" step="1"
                                       value="<?= htmlspecialchars((string)($rowstg['showpayroll'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"></td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 6. إعدادات الطباعة -->
              <div class="tab-pane fade" id="tab-print" role="tabpanel" aria-labelledby="print-tab">
                <?php include __DIR__ . '/includes/receipt_design_form.php'; ?>
              </div>

              <div class="tab-pane fade" id="tab-barcode" role="tabpanel" aria-labelledby="barcode-tab">
                <?php include __DIR__ . '/includes/barcode_design_form.php'; ?>
              </div>

              <?php if (Can::check('system.manage')): ?>
              <!-- الترخيص -->
              <div class="tab-pane fade" id="tab-license" role="tabpanel" aria-labelledby="license-tab">
                <div class="card card-outline <?= $licenseOk ? 'card-success' : 'card-danger' ?> shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title font-weight-bold mb-0 <?= $licenseOk ? 'text-success' : 'text-danger' ?>">
                      <i class="fas fa-key ml-2"></i>
                      <?= $licenseOk ? 'النسخة مرخصة' : 'النسخة غير مرخصة' ?>
                    </h3>
                  </div>
                  <div class="card-body">
                    <div class="form-group">
                      <label>عنوان MAC للجهاز</label>
                      <input type="text" class="form-control" id="machineMac" readonly value="<?= htmlspecialchars($licenseMac !== '' ? $licenseMac : 'تعذر قراءة MAC', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="form-group mb-0">
                      <label for="licenseKeyInput">مفتاح الترخيص</label>
                      <input type="text" class="form-control" id="licenseKeyInput" autocomplete="off" placeholder="XXXX-XXXX-XXXX-XXXX" value="<?= htmlspecialchars((string) ($licenseStatus['key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <button type="button" class="btn btn-primary mt-3 js-save-license" id="btnSaveLicense" data-input="licenseKeyInput" data-msg="licenseSaveMsg">
                      <i class="fas fa-check ml-1"></i> تفعيل
                    </button>
                    <div id="licenseSaveMsg" class="mt-3"></div>
                  </div>
                </div>
              </div>

              <!-- 7. قاعدة البيانات -->
              <div class="tab-pane fade" id="tab-database" role="tabpanel" aria-labelledby="database-tab">
                <div class="card card-outline card-success shadow-sm border-0 mb-3" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-success font-weight-bold mb-0"><i class="fas fa-database ml-2"></i> تحديث وإدارة قاعدة البيانات</h3>
                  </div>
                  <div class="card-body">
                    <div class="form-group">
                      <label for="backup_path">مسار حفظ النسخة الاحتياطية</label>
                      <input type="text" class="form-control" id="backup_path" name="backup_path" dir="ltr"
                             value="<?= htmlspecialchars((string)($rowstg['backup_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                             placeholder="<?= htmlspecialchars(__DIR__ . DIRECTORY_SEPARATOR . 'BACKUP', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div id="db-migration-status" class="alert alert-secondary mb-3">جاري تحميل حالة التحديثات...</div>
                    <div id="php-limits-status" class="alert alert-secondary mb-3">جاري قراءة حدود PHP...</div>
                    <div class="d-flex flex-wrap gap-2 mb-3" style="gap:10px;">
                      <button type="button" class="btn btn-outline-dark" id="btnApplyPhpLimits">
                        <i class="fas fa-sliders-h ml-1"></i> حدود PHP
                      </button>
                    </div>
                    <div class="d-flex flex-wrap gap-2" style="gap:10px;">
                      <button type="button" class="btn btn-success" id="btnRunMigrations">
                        <i class="fas fa-sync-alt ml-1"></i> تحديث القاعدة
                      </button>
                      <?php if (Can::check('items.pricing')) { ?>
                      <button type="button" class="btn btn-outline-info" id="btnRecostSp">
                        <i class="fas fa-calculator ml-1"></i> إعادة حساب التكاليف
                      </button>
                      <?php } ?>
                      <?php if (Can::check('system.manage')) { ?>
                      <button type="button" class="btn btn-outline-secondary" id="btnRebuildCostJournals">
                        <i class="fas fa-balance-scale ml-1"></i> قيود التكلفة
                      </button>
                      <?php } ?>
                      <button type="button" class="btn btn-outline-warning" id="btnRestoreBackup">
                        <i class="fas fa-file-import ml-1"></i> استعادة نسخة
                      </button>
                      <button type="button" class="btn btn-outline-primary" id="btnCreateNewDb">
                        <i class="fas fa-plus-circle ml-1"></i> قاعدة جديدة
                      </button>
                      <input type="file" id="backupFileInput" accept=".sql,application/sql,text/plain" style="display:none;">
                    </div>
                    <ul id="db-pending-list" class="mt-3 mb-0 small text-muted"></ul>
                  </div>
                </div>

                <div class="card card-outline card-primary shadow-sm border-0" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-primary font-weight-bold mb-0"><i class="fas fa-calendar-alt ml-2"></i> المدد وقواعد البيانات المرتبطة</h3>
                  </div>
                  <div class="card-body">
                    <div class="form-group mb-2">
                      <label for="periodDbSelect">اختيار القاعدة / المدة</label>
                      <select id="periodDbSelect" class="form-control" autocomplete="off"></select>
                      <small class="text-muted d-block mt-1" id="periodCurrentLabel">جاري التحميل...</small>
                    </div>
                    <div class="d-flex flex-wrap" style="gap:8px;">
                      <button type="button" class="btn btn-primary" id="btnSwitchPeriod">
                        <i class="fas fa-exchange-alt ml-1"></i> تبديل لجلستي
                      </button>
                      <button type="button" class="btn btn-outline-danger" id="btnSwitchPeriodGlobal">
                        <i class="fas fa-globe ml-1"></i> افتراضي للكل
                      </button>
                      <button type="button" class="btn btn-danger" data-toggle="modal" data-target="#periodCloseModal">
                        <i class="fas fa-lock ml-1"></i> قفل المدة
                      </button>
                      <button type="button" class="btn btn-info" data-toggle="modal" data-target="#periodCreateModal">
                        <i class="fas fa-database ml-1"></i> قاعدة فارغة
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 8. تحديث النظام (Git) -->
              <div class="tab-pane fade" id="tab-system" role="tabpanel" aria-labelledby="system-tab">
                <div class="card card-outline card-info shadow-sm border-0 mb-3" style="border-radius: 12px;">
                  <div class="card-header bg-white py-3">
                    <h3 class="card-title text-info font-weight-bold mb-0"><i class="fab fa-git-alt ml-2"></i> تحديث النظام (Git Pull)</h3>
                  </div>
                  <div class="card-body">
                    <button type="button" class="btn btn-info" id="btnGitPull">
                      <i class="fas fa-sync-alt ml-1"></i> سحب التحديثات
                    </button>
                    <div id="git-pull-status" class="alert alert-secondary mt-3" style="display: none; white-space: pre-wrap; font-family: monospace; direction: ltr; text-align: left; max-height: 300px; overflow-y: auto;"></div>
                  </div>
                </div>
              </div>
              <?php endif; ?>

            </div>

            <!-- زر حفظ التغييرات أسفل التبويبات -->
            <div class="card card-outline card-success shadow-sm mb-4 border-0" style="border-radius: 12px;">
              <div class="card-body d-flex flex-wrap align-items-center justify-content-end py-3">
                <button type="submit" class="btn btn-success btn-lg px-5 font-weight-bold" style="border-radius: 8px;">
                  <i class="fas fa-check ml-2"></i> حفظ
                </button>
              </div>
            </div>

          </div>
        </div>

      </form>

    </div>
  </section>
</div>

<?php if (Can::check('system.manage')): ?>
<!-- مودال اختيار / إدخال اسم قاعدة البيانات -->
<div class="modal fade" id="dbNameModal" tabindex="-1" role="dialog" aria-labelledby="dbNameModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-primary text-white py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0" id="dbNameModalTitle">
          <i class="fas fa-database ml-2"></i> <span id="dbNameModalTitleText">اسم قاعدة البيانات</span>
        </h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="form-group mb-2">
          <label for="dbNameModalInput">اسم القاعدة</label>
          <input type="text" class="form-control" id="dbNameModalInput" dir="ltr"
                 maxlength="64" autocomplete="off" placeholder="مثال: kody_2026"
                 pattern="[A-Za-z0-9_]{2,64}">
        </div>
        <div id="dbNameModalError" class="alert alert-danger py-2 mb-0" style="display:none;"></div>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">إلغاء</button>
        <button type="button" class="btn btn-primary" id="dbNameModalConfirm">
          <i class="fas fa-check ml-1"></i> <span id="dbNameModalConfirmText">تأكيد</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- مودال استعادة نسخة احتياطية -->
<div class="modal fade" id="dbRestoreModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-warning py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0 text-dark">
          <i class="fas fa-file-import ml-2"></i> استعادة نسخة احتياطية
        </h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="dbRestoreNameInput">اسم القاعدة الهدف</label>
          <input type="text" class="form-control" id="dbRestoreNameInput" dir="ltr"
                 maxlength="64" autocomplete="off" placeholder="مثال: kody2"
                 pattern="[A-Za-z0-9_]{2,64}">
        </div>
        <div class="form-group">
          <label for="dbRestoreServerFile">ملف من مجلد النسخ على السيرفر</label>
          <select class="form-control" id="dbRestoreServerFile">
            <option value="">جاري التحميل...</option>
          </select>
          <small class="text-muted d-block mt-1" id="dbRestoreDirHint"></small>
        </div>
        <div class="form-group mb-2">
          <label for="dbRestoreUploadInput">أو ارفع ملف من الجهاز (حد PHP غالباً 40MB)</label>
          <input type="file" class="form-control-file" id="dbRestoreUploadInput" accept=".sql,application/sql,text/plain">
        </div>
        <div id="dbRestoreError" class="alert alert-danger py-2 mb-0" style="display:none;"></div>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">إلغاء</button>
        <button type="button" class="btn btn-warning" id="dbRestoreConfirm">
          <i class="fas fa-check ml-1"></i> بدء الاستعادة
        </button>
      </div>
    </div>
  </div>
</div>

<!-- مودال قفل المدة -->
<div class="modal fade" id="periodCloseModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-danger text-white py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0"><i class="fas fa-lock ml-2"></i> قفل المدة</h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="closeDbName">اسم القاعدة الجديدة</label>
          <input type="text" class="form-control" id="closeDbName" dir="ltr" placeholder="kody_2026" pattern="[A-Za-z0-9_]{2,64}" autocomplete="off">
        </div>
        <div class="form-group mb-0">
          <label for="closeDbLabel">الوصف</label>
          <input type="text" class="form-control" id="closeDbLabel" placeholder="مدة 2026" autocomplete="off">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">إلغاء</button>
        <button type="button" class="btn btn-danger" id="btnClosePeriod">
          <i class="fas fa-lock ml-1"></i> قفل
        </button>
      </div>
    </div>
  </div>
</div>

<!-- مودال قاعدة فارغة -->
<div class="modal fade" id="periodCreateModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-info text-white py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0"><i class="fas fa-database ml-2"></i> قاعدة فارغة</h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="newDbName">اسم القاعدة</label>
          <input type="text" class="form-control" id="newDbName" dir="ltr" placeholder="kody_demo" pattern="[A-Za-z0-9_]{2,64}" autocomplete="off">
        </div>
        <div class="form-group mb-0">
          <label for="newDbLabel">الوصف</label>
          <input type="text" class="form-control" id="newDbLabel" placeholder="تجريبي" autocomplete="off">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">إلغاء</button>
        <button type="button" class="btn btn-info" id="btnCreatePeriodDb">
          <i class="fas fa-database ml-1"></i> إنشاء
        </button>
      </div>
    </div>
  </div>
</div>

<!-- مودال تقدّم الاستعادة -->
<div class="modal fade" id="dbRestoreProgressModal" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static" data-keyboard="false">
  <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header bg-info text-white py-3" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0"><i class="fas fa-spinner fa-spin ml-2"></i> جاري الاستعادة</h5>
      </div>
      <div class="modal-body">
        <div class="d-flex justify-content-between mb-2">
          <strong id="dbRestoreProgressPhase">تجهيز...</strong>
          <strong id="dbRestoreProgressPct">0%</strong>
        </div>
        <div class="progress mb-3" style="height: 22px; border-radius: 8px;">
          <div id="dbRestoreProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-info"
               role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
        </div>
        <div class="d-flex justify-content-between text-muted small">
          <span id="dbRestoreProgressDone">تم: 0 MB</span>
          <span id="dbRestoreProgressLeft">متبقي: —</span>
        </div>
        <div class="text-muted small mt-2" id="dbRestoreProgressMeta"></div>
        <div class="alert alert-light border mt-3 mb-2 py-2 small" id="dbRestoreCurrentStep" style="display:none;"></div>
        <div class="row small">
          <div class="col-md-6">
            <div class="font-weight-bold mb-1">الخطوات</div>
            <ul class="list-unstyled mb-2" id="dbRestoreOuterSteps"></ul>
            <div class="font-weight-bold mb-1">أقسام الاستيراد</div>
            <ul class="list-unstyled mb-0" id="dbRestoreSections"></ul>
          </div>
          <div class="col-md-6">
            <div class="font-weight-bold mb-1">آخر الجداول</div>
            <ul class="list-unstyled mb-0" id="dbRestoreRecentSteps"></ul>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- مودال نتيجة الاستعادة -->
<div class="modal fade" id="dbResultModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
    <div class="modal-content border-0 shadow" style="border-radius: 12px;">
      <div class="modal-header py-3" id="dbResultModalHeader" style="border-radius: 12px 12px 0 0;">
        <h5 class="modal-title mb-0" id="dbResultModalTitle">نتيجة العملية</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="إغلاق">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <textarea id="dbResultModalBody" class="form-control" rows="10" dir="auto" readonly
                  style="font-family: Consolas, monospace; white-space: pre-wrap;"></textarea>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-outline-secondary" id="dbResultModalCopy">
          <i class="fas fa-copy ml-1"></i> نسخ
        </button>
        <button type="button" class="btn btn-primary" data-dismiss="modal">حسناً</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
// Preview اللوجو لما المستخدم يختار صورة
document.addEventListener('DOMContentLoaded', function () {
  var logoInput = document.getElementById('company_logo');
  if (logoInput) {
    logoInput.addEventListener('change', function () {
      var file = this.files[0];
      if (!file) return;

      // تحديث اسم الملف في الـ label
      var label = this.nextElementSibling;
      if (label) label.textContent = file.name;

      // عرض preview
      var reader = new FileReader();
      reader.onload = function (e) {
        var preview = document.getElementById('logo-preview');
        var placeholder = document.getElementById('logo-preview-placeholder');
        if (preview) {
          preview.src = e.target.result;
        } else if (placeholder) {
          var img = document.createElement('img');
          img.id = 'logo-preview';
          img.src = e.target.result;
          img.alt = 'لوجو الشركة';
          img.style.cssText = 'height:70px;width:auto;max-width:200px;border-radius:8px;border:2px solid #dee2e6;object-fit:contain;background:#f8f9fa;padding:4px;';
          placeholder.replaceWith(img);
        }
      };
      reader.readAsDataURL(file);
    });
  }

  // نوع الخط — يُحفظ في الكوكيز ويُطبَّق فوراً
  var fontSelect = document.getElementById('ui_font');
  if (fontSelect) {
    var fontMap = {
      playpen: "'Playpen Sans Arabic', cursive",
      arabic_script: "'Amiri', 'Traditional Arabic', 'Arabic Typesetting', serif",
      cairo: "'Cairo', 'Segoe UI', Tahoma, sans-serif",
      tajawal: "'Tajawal', 'Segoe UI', Tahoma, sans-serif",
      source_sans: "'Source Sans Pro', 'Segoe UI', Tahoma, sans-serif",
      tahoma: "Tahoma, 'Segoe UI', Arial, sans-serif",
      segoe: "'Segoe UI', Tahoma, Arial, sans-serif",
      arial: "Arial, Tahoma, sans-serif"
    };

    function setUiFontCookie(key) {
      var exp = new Date();
      exp.setFullYear(exp.getFullYear() + 1);
      document.cookie = 'ui_font=' + encodeURIComponent(key) + '; expires=' + exp.toUTCString() + '; path=/; SameSite=Lax';
    }

    function ensureFontStylesheet(key) {
      var id = 'ui-font-extra-' + key;
      if (document.getElementById(id)) return;
      var href = '';
      if (key === 'arabic_script') {
        href = 'assets/libs/amiri-local.css';
      } else if (key === 'cairo') {
        href = 'assets/libs/cairo-local.css';
      } else if (key === 'tajawal') {
        href = 'assets/libs/tajawal-local.css';
      } else if (key === 'source_sans') {
        href = 'assets/libs/source-sans-pro-local.css';
      }
      if (!href) return;
      var link = document.createElement('link');
      link.id = id;
      link.rel = 'stylesheet';
      link.href = href;
      document.head.appendChild(link);
    }

    function applyUiFont(key) {
      if (!fontMap[key]) key = 'playpen';
      ensureFontStylesheet(key);
      document.documentElement.style.setProperty('--app-font-family', fontMap[key]);
      if (document.body) {
        document.body.style.fontFamily = fontMap[key];
        document.body.setAttribute('data-ui-font', key);
      }
      setUiFontCookie(key);
    }

    fontSelect.addEventListener('change', function () {
      applyUiFont(this.value);
    });

    // تأكيد الحفظ عند إرسال نموذج الإعدادات أيضاً
    var settingsForm = document.getElementById('settings-main-form');
    if (settingsForm) {
      settingsForm.addEventListener('submit', function () {
        applyUiFont(fontSelect.value);
      });
    }
  }

  // السمة (Light / Dark) — معاينة فورية + مزامنة عند الحفظ
  var themeSelect = document.getElementById('bodycolor');
  if (themeSelect && window.KodyTheme) {
    themeSelect.addEventListener('change', function () {
      window.KodyTheme.set(this.value);
    });
    window.addEventListener('kody:theme-change', function (e) {
      if (e && e.detail && e.detail.theme) {
        themeSelect.value = e.detail.theme;
      }
    });
    var mainSettingsForm = document.getElementById('settings-main-form');
    if (mainSettingsForm) {
      mainSettingsForm.addEventListener('submit', function () {
        window.KodyTheme.set(themeSelect.value);
      });
    }
  }

  // ─── Database migrations panel ───
  function renderMigrationStatus(status) {
    var box = document.getElementById('db-migration-status');
    var list = document.getElementById('db-pending-list');
    if (!box) return;
    if (!status) {
      box.className = 'alert alert-warning mb-3';
      box.textContent = 'تعذر قراءة حالة التحديثات';
      return;
    }
    if (status.pending > 0) {
      box.className = 'alert alert-warning mb-3';
      box.innerHTML = 'تحديثات ناقصة: <strong>' + status.pending + '</strong>';
    } else {
      box.className = 'alert alert-success mb-3';
      box.textContent = 'محدّثة (' + status.applied + '/' + status.total + ')';
    }
    if (list) {
      list.innerHTML = '';
      (status.pending_list || []).forEach(function (name) {
        var li = document.createElement('li');
        li.textContent = name;
        list.appendChild(li);
      });
    }
  }

  function loadMigrationStatus() {
    fetch('ajax/run_migrations.php?action=status', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.success) renderMigrationStatus(data.status);
        else renderMigrationStatus(null);
      })
      .catch(function () { renderMigrationStatus(null); });
  }

  var btnMig = document.getElementById('btnRunMigrations');
  if (btnMig) {
    loadMigrationStatus();
    btnMig.addEventListener('click', function () {
      if (!confirm('تطبيق التحديثات الناقصة على قاعدة البيانات؟')) return;
      btnMig.disabled = true;
      btnMig.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري التحديث...';
      var fd = new FormData();
      fd.append('action', 'run');
      fetch('ajax/run_migrations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          alert(data.message || (data.success ? 'تم' : 'فشل'));
          if (data.status) renderMigrationStatus(data.status);
          else loadMigrationStatus();
        })
        .catch(function () { alert('خطأ في الاتصال بالخادم'); })
        .finally(function () {
          btnMig.disabled = false;
          btnMig.innerHTML = '<i class="fas fa-sync-alt ml-1"></i> تحديث القاعدة';
        });
    });
  }

  function renderPhpLimitsStatus(data) {
    var box = document.getElementById('php-limits-status');
    if (!box) return;
    if (!data || !data.success) {
      box.className = 'alert alert-warning mb-3';
      box.textContent = 'تعذر قراءة حدود PHP';
      return;
    }
    var cur = data.current || {};
    var rec = data.recommended || {};
    var adequate = data.adequate || {};
    var lines = [
      'الرفع: ' + (cur.upload_max_filesize || '?'),
      'POST: ' + (cur.post_max_size || '?'),
      'الوقت: ' + (cur.max_execution_time || '?'),
      'الذاكرة: ' + (cur.memory_limit || '?')
    ];
    box.className = 'alert ' + (adequate.ok ? 'alert-success' : 'alert-warning') + ' mb-3';
    box.textContent = 'PHP: ' + lines.join(' | ');
  }

  function loadPhpLimitsStatus() {
    fetch('ajax/db_setup.php?action=php_limits_status', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(renderPhpLimitsStatus)
      .catch(function () { renderPhpLimitsStatus(null); });
  }

  var btnPhpLimits = document.getElementById('btnApplyPhpLimits');
  if (btnPhpLimits) {
    loadPhpLimitsStatus();
    btnPhpLimits.addEventListener('click', function () {
      if (!confirm('تطبيق حدود PHP الموصى بها على .htaccess و .user.ini و php.ini (إن أمكن)؟\nقد تحتاج إعادة تشغيل Apache.')) return;
      btnPhpLimits.disabled = true;
      btnPhpLimits.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري التطبيق...';
      var fd = new FormData();
      fd.append('action', 'php_limits_apply');
      fetch('ajax/db_setup.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          showDbResultModal(
            data.success ? 'تم تطبيق حدود PHP' : 'تعذر التطبيق بالكامل',
            data.message || '',
            !!data.success
          );
          loadPhpLimitsStatus();
        })
        .catch(function () {
          showDbResultModal('خطأ', 'تعذر الاتصال لتطبيق حدود PHP', false);
        })
        .finally(function () {
          btnPhpLimits.disabled = false;
          btnPhpLimits.innerHTML = '<i class="fas fa-sliders-h ml-1"></i> حدود PHP';
        });
    });
  }

  var btnCostJ = document.getElementById('btnRebuildCostJournals');
  if (btnCostJ) {
    btnCostJ.addEventListener('click', function () {
      if (!confirm('إعادة بناء قيود تكلفة المبيعات لكل فواتير المبيعات والكاشير ومردود المبيعات بأثر رجعي؟\nكمان بيحوّل طرف المبيعات من المخزن/إيرادات التأجير لحساب المبيعات (3111).\nلو التكلفة القديمة ناقصة شغّل "إعادة حساب التكاليف" الأول.')) return;
      btnCostJ.disabled = true;
      btnCostJ.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري إعادة البناء...';
      fetch('ajax/rebuild_cost_journals.php', { method: 'POST', credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          alert(data.message || (data.success ? 'تم بنجاح' : 'حدث خطأ'));
        })
        .catch(function () { alert('خطأ في الاتصال بالخادم'); })
        .finally(function () {
          btnCostJ.disabled = false;
          btnCostJ.innerHTML = '<i class="fas fa-balance-scale ml-1"></i> قيود التكلفة';
        });
    });
  }

  var btnRecost = document.getElementById('btnRecostSp');
  if (btnRecost) {
    btnRecost.addEventListener('click', function () {
      if (!confirm('هل تريد تثبيت الإجراء المخزن (Stored Procedure) وإعادة حساب متوسط التكلفة والأرباح لجميع الأصناف والفواتير بأثر رجعي؟')) return;
      btnRecost.disabled = true;
      btnRecost.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري الحساب والتثبيت...';
      fetch('ajax/sp_recost.php', { method: 'POST', credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          alert(data.message || (data.success ? 'تم بنجاح' : 'حدث خطأ'));
        })
        .catch(function () { alert('خطأ في الاتصال بالخادم'); })
        .finally(function () {
          btnRecost.disabled = false;
          btnRecost.innerHTML = '<i class="fas fa-calculator ml-1"></i> إعادة حساب التكاليف';
        });
    });
  }

  function validateDbName(name) {
    name = (name || '').trim();
    if (!name) return 'أدخل اسم قاعدة البيانات';
    if (!/^[A-Za-z0-9_]{2,64}$/.test(name)) {
      return 'اسم غير صالح: حروف إنجليزية/أرقام/_ فقط، من 2 إلى 64 حرفاً';
    }
    var reserved = ['mysql', 'information_schema', 'performance_schema', 'sys'];
    if (reserved.indexOf(name.toLowerCase()) !== -1) {
      return 'لا يمكن استخدام اسم محجوز للنظام';
    }
    return '';
  }

  function showDbResultModal(title, message, ok) {
    var modal = document.getElementById('dbResultModal');
    var titleEl = document.getElementById('dbResultModalTitle');
    var bodyEl = document.getElementById('dbResultModalBody');
    var headerEl = document.getElementById('dbResultModalHeader');
    if (!modal || !window.jQuery) {
      window.alert(message);
      return;
    }
    if (titleEl) titleEl.textContent = title || 'نتيجة العملية';
    if (bodyEl) bodyEl.value = message || '';
    if (headerEl) {
      headerEl.className = 'modal-header py-3 text-white ' + (ok ? 'bg-success' : 'bg-danger');
      headerEl.style.borderRadius = '12px 12px 0 0';
    }
    window.jQuery(modal).modal('show');
  }

  var dbNameModalCallback = null;
  function askDbNameModal(opts, onOk) {
    var modal = document.getElementById('dbNameModal');
    var input = document.getElementById('dbNameModalInput');
    var errBox = document.getElementById('dbNameModalError');
    var titleText = document.getElementById('dbNameModalTitleText');
    var confirmText = document.getElementById('dbNameModalConfirmText');
    if (!modal || !input || !window.jQuery) {
      var fallback = window.prompt((opts && opts.title) || 'اسم قاعدة البيانات', (opts && opts.defaultName) || '');
      if (fallback === null) return;
      var err = validateDbName(fallback);
      if (err) {
        window.alert(err);
        return;
      }
      onOk(fallback.trim());
      return;
    }

    dbNameModalCallback = typeof onOk === 'function' ? onOk : null;
    if (titleText) titleText.textContent = (opts && opts.title) || 'اسم قاعدة البيانات';
    if (confirmText) confirmText.textContent = (opts && opts.confirmText) || 'تأكيد';
    input.value = (opts && opts.defaultName) || '';
    if (errBox) {
      errBox.style.display = 'none';
      errBox.textContent = '';
    }
    window.jQuery(modal).modal('show');
    window.jQuery(modal).one('shown.bs.modal', function () {
      input.focus();
      input.select();
    });
  }

  (function wireDbNameModal() {
    var modal = document.getElementById('dbNameModal');
    var input = document.getElementById('dbNameModalInput');
    var errBox = document.getElementById('dbNameModalError');
    var confirmBtn = document.getElementById('dbNameModalConfirm');
    if (!modal || !input || !confirmBtn) return;

    function submitDbName() {
      var name = (input.value || '').trim();
      var err = validateDbName(name);
      if (err) {
        if (errBox) {
          errBox.textContent = err;
          errBox.style.display = 'block';
        }
        input.focus();
        return;
      }
      var cb = dbNameModalCallback;
      dbNameModalCallback = null;
      if (window.jQuery) window.jQuery(modal).modal('hide');
      if (cb) cb(name);
    }

    confirmBtn.addEventListener('click', submitDbName);
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        e.stopPropagation();
        submitDbName();
      }
    });
    input.addEventListener('input', function () {
      if (errBox) {
        errBox.style.display = 'none';
        errBox.textContent = '';
      }
    });
    if (window.jQuery) {
      window.jQuery(modal).on('hidden.bs.modal', function () {
        dbNameModalCallback = null;
      });
    }

    var copyBtn = document.getElementById('dbResultModalCopy');
    var resultBody = document.getElementById('dbResultModalBody');
    if (copyBtn && resultBody) {
      copyBtn.addEventListener('click', function () {
        resultBody.select();
        try {
          document.execCommand('copy');
        } catch (e) {}
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(resultBody.value).catch(function () {});
        }
      });
    }
  })();

  var btnCreateNewDb = document.getElementById('btnCreateNewDb');
  if (btnCreateNewDb) {
    var suggestedDb = <?= json_encode(preg_replace('/[^A-Za-z0-9_]/', '', (string) ($dbname ?? 'kody')) . '_' . date('Y'), JSON_UNESCAPED_UNICODE) ?>;
    btnCreateNewDb.addEventListener('click', function () {
      askDbNameModal({
        title: 'اسم قاعدة البيانات الجديدة',
        defaultName: suggestedDb,
        confirmText: 'إنشاء'
      }, function (dbName) {
        if (!confirm('إنشاء القاعدة «' + dbName + '» من الهيكل الافتراضي والتبديل إليها؟')) return;
        btnCreateNewDb.disabled = true;
        btnCreateNewDb.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري الإنشاء...';
        var fd = new FormData();
        fd.append('action', 'create');
        fd.append('db_name', dbName);
        fetch('ajax/db_setup.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            showDbResultModal(
              data.success ? 'تم إنشاء القاعدة' : 'فشل الإنشاء',
              data.message || (data.success ? 'تم إنشاء القاعدة' : 'فشل الإنشاء'),
              !!data.success
            );
            if (data.success) {
              setTimeout(function () { location.reload(); }, 800);
            }
          })
          .catch(function () { showDbResultModal('خطأ', 'خطأ في الاتصال بالخادم', false); })
          .finally(function () {
            btnCreateNewDb.disabled = false;
            btnCreateNewDb.innerHTML = '<i class="fas fa-plus-circle ml-1"></i> قاعدة جديدة';
          });
      });
    });
  }

  function parseJsonResponse(r) {
    return r.text().then(function (text) {
      var data = null;
      try {
        data = text ? JSON.parse(text) : null;
      } catch (e) {
        var snippet = (text || '').replace(/\s+/g, ' ').slice(0, 300);
        throw new Error('رد غير متوقع من السيرفر (HTTP ' + r.status + ')'
          + (snippet ? (': ' + snippet) : ''));
      }
      if (!r.ok && (!data || data.message === undefined)) {
        throw new Error('HTTP ' + r.status);
      }
      return data || { success: false, message: 'رد فارغ من السيرفر' };
    });
  }

  function loadServerBackupFiles() {
    var sel = document.getElementById('dbRestoreServerFile');
    var hint = document.getElementById('dbRestoreDirHint');
    if (!sel) return Promise.resolve();
    sel.innerHTML = '<option value="">جاري التحميل...</option>';
    return fetch('ajax/db_setup.php?action=list_backups', { credentials: 'same-origin' })
      .then(parseJsonResponse)
      .then(function (data) {
        sel.innerHTML = '';
        if (!data.success) {
          sel.innerHTML = '<option value="">تعذر التحميل</option>';
          if (hint) hint.textContent = data.message || '';
          return;
        }
        var files = data.files || [];
        if (!files.length) {
          sel.innerHTML = '<option value="">لا توجد ملفات .sql في مجلد النسخ</option>';
        } else {
          sel.appendChild(new Option('— اختر ملف —', ''));
          files.forEach(function (f) {
            sel.appendChild(new Option(
              f.name + ' (' + f.size_human + ' — ' + f.mtime_label + ')',
              f.name
            ));
          });
        }
        if (hint) {
          hint.textContent = 'المجلد: ' + (data.directory || '')
            + ' | حد الرفع: ' + (data.upload_max_filesize || '?')
            + ' / post: ' + (data.post_max_size || '?');
        }
      })
      .catch(function (err) {
        sel.innerHTML = '<option value="">تعذر التحميل</option>';
        if (hint) hint.textContent = err.message || 'تعذر الاتصال';
      });
  }

  var btnRestore = document.getElementById('btnRestoreBackup');
  var restoreModal = document.getElementById('dbRestoreModal');
  var restoreNameInput = document.getElementById('dbRestoreNameInput');
  var restoreServerFile = document.getElementById('dbRestoreServerFile');
  var restoreUploadInput = document.getElementById('dbRestoreUploadInput');
  var restoreError = document.getElementById('dbRestoreError');
  var restoreConfirm = document.getElementById('dbRestoreConfirm');

  if (btnRestore && restoreModal && window.jQuery) {
    btnRestore.addEventListener('click', function () {
      if (restoreNameInput) restoreNameInput.value = 'kody2';
      if (restoreUploadInput) restoreUploadInput.value = '';
      if (restoreError) {
        restoreError.style.display = 'none';
        restoreError.textContent = '';
      }
      loadServerBackupFiles();
      window.jQuery(restoreModal).modal('show');
      window.jQuery(restoreModal).one('shown.bs.modal', function () {
        if (restoreNameInput) {
          restoreNameInput.focus();
          restoreNameInput.select();
        }
      });
    });
  }

  function formatRestoreBytes(n) {
    n = Number(n) || 0;
    if (n < 1024) return n + ' B';
    if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
    if (n < 1073741824) return (n / 1048576).toFixed(2) + ' MB';
    return (n / 1073741824).toFixed(2) + ' GB';
  }

  function updateRestoreProgressUi(p) {
    p = p || {};
    var pct = Math.max(0, Math.min(100, parseInt(p.percent, 10) || 0));
    var phaseEl = document.getElementById('dbRestoreProgressPhase');
    var pctEl = document.getElementById('dbRestoreProgressPct');
    var bar = document.getElementById('dbRestoreProgressBar');
    var doneEl = document.getElementById('dbRestoreProgressDone');
    var leftEl = document.getElementById('dbRestoreProgressLeft');
    var metaEl = document.getElementById('dbRestoreProgressMeta');
    if (phaseEl) phaseEl.textContent = p.phase_label || p.phase || 'جاري العمل...';
    if (pctEl) pctEl.textContent = pct + '%';
    if (bar) {
      bar.style.width = pct + '%';
      bar.textContent = pct + '%';
      bar.setAttribute('aria-valuenow', String(pct));
    }
    if (doneEl) doneEl.textContent = 'تم: ' + formatRestoreBytes(p.bytes_done || 0);
    if (leftEl) leftEl.textContent = 'متبقي: ' + formatRestoreBytes(p.bytes_left || 0);
    if (metaEl) {
      var parts = [];
      if (p.elapsed != null) parts.push('الوقت: ' + p.elapsed + ' ث');
      if (p.total_bytes) parts.push('حجم الملف: ' + formatRestoreBytes(p.total_bytes));
      metaEl.textContent = parts.join(' | ');
    }
    renderRestoreSteps(p);
  }

  function restoreStepItem(label, seconds, extra, slow) {
    var li = document.createElement('li');
    li.className = 'd-flex justify-content-between border-bottom py-1' + (slow ? ' text-danger font-weight-bold' : '');
    var a = document.createElement('span');
    a.textContent = label + (extra ? ' — ' + extra : '');
    var b = document.createElement('span');
    b.className = 'text-nowrap mr-2';
    b.textContent = Number(seconds || 0).toFixed(2) + ' ث';
    li.appendChild(a);
    li.appendChild(b);
    return li;
  }

  function fillRestoreList(id, items) {
    var ul = document.getElementById(id);
    if (!ul) return;
    ul.innerHTML = '';
    items.forEach(function (li) { ul.appendChild(li); });
  }

  function renderRestoreSteps(p) {
    var cur = document.getElementById('dbRestoreCurrentStep');
    if (cur) {
      var txt = '';
      if (p.outer_current) {
        txt = 'الخطوة الحالية: ' + p.outer_current + ' (' + Number(p.outer_current_seconds || 0).toFixed(1) + ' ث)';
      }
      if (p.current_step) {
        txt += (txt ? '\n' : '') + 'ينفّذ الآن: ' + p.current_step + ' — ' + (p.current_section || '')
          + ' (' + Number(p.current_seconds || 0).toFixed(1) + ' ث)';
      }
      cur.style.display = txt ? 'block' : 'none';
      cur.style.whiteSpace = 'pre-line';
      cur.textContent = txt;
    }
    if (Array.isArray(p.outer_steps)) {
      fillRestoreList('dbRestoreOuterSteps', p.outer_steps.map(function (s) {
        return restoreStepItem(s.label, s.seconds, s.note, s.seconds >= 5);
      }));
    }
    if (Array.isArray(p.sections)) {
      fillRestoreList('dbRestoreSections', p.sections.map(function (s) {
        return restoreStepItem(s.label, s.seconds, s.bytes ? formatRestoreBytes(s.bytes) : '', s.seconds >= 5);
      }));
    }
    if (Array.isArray(p.steps_recent)) {
      fillRestoreList('dbRestoreRecentSteps', p.steps_recent.slice().reverse().map(function (s) {
        return restoreStepItem(s.label, s.seconds, s.bytes ? formatRestoreBytes(s.bytes) : '', s.seconds >= 3);
      }));
    }
  }

  function startRestoreProgressPolling(jobId) {
    var timer = null;
    var stopped = false;
    function tick() {
      if (stopped) return;
      fetch('ajax/db_setup.php?action=restore_progress&job=' + encodeURIComponent(jobId), {
        credentials: 'same-origin',
        cache: 'no-store'
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (stopped) return;
          updateRestoreProgressUi(data);
          if (data && data.done) {
            stopped = true;
            if (timer) clearInterval(timer);
          }
        })
        .catch(function () {});
    }
    tick();
    timer = setInterval(tick, 500);
    return function stop() {
      stopped = true;
      if (timer) clearInterval(timer);
    };
  }

  if (restoreConfirm) {
    restoreConfirm.addEventListener('click', function () {
      var dbName = ((restoreNameInput && restoreNameInput.value) || '').trim();
      var serverFile = ((restoreServerFile && restoreServerFile.value) || '').trim();
      var uploadFile = restoreUploadInput && restoreUploadInput.files && restoreUploadInput.files[0]
        ? restoreUploadInput.files[0]
        : null;

      var nameErr = validateDbName(dbName);
      if (nameErr) {
        if (restoreError) {
          restoreError.textContent = nameErr;
          restoreError.style.display = 'block';
        }
        return;
      }
      if (!serverFile && !uploadFile) {
        if (restoreError) {
          restoreError.textContent = 'اختر ملف من السيرفر أو ارفع ملف .sql';
          restoreError.style.display = 'block';
        }
        return;
      }

      var sourceLabel = serverFile || (uploadFile ? uploadFile.name : '');
      if (!confirm('استعادة الملف:\n' + sourceLabel + '\n\nإلى قاعدة البيانات:\n' + dbName + '\n\nتحذير: سيتم حذف القاعدة الهدف إن وُجدت وإعادة إنشائها من النسخة.')) {
        return;
      }

      if (window.jQuery) window.jQuery(restoreModal).modal('hide');
      btnRestore.disabled = true;
      btnRestore.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري الاستعادة...';

      var jobId = 'restore_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
      updateRestoreProgressUi({
        phase_label: 'بدء الاستعادة...',
        percent: 1,
        bytes_done: 0,
        bytes_left: uploadFile ? uploadFile.size : 0,
        outer_steps: [],
        sections: [],
        steps_recent: []
      });
      if (window.jQuery) window.jQuery('#dbRestoreProgressModal').modal('show');
      var stopPoll = startRestoreProgressPolling(jobId);

      var req;
      if (serverFile) {
        var fdLocal = new FormData();
        fdLocal.append('action', 'restore_local');
        fdLocal.append('db_name', dbName);
        fdLocal.append('backup_name', serverFile);
        fdLocal.append('progress_job', jobId);
        req = fetch('ajax/db_setup.php', { method: 'POST', body: fdLocal, credentials: 'same-origin' });
      } else {
        var fdUp = new FormData();
        fdUp.append('action', 'restore');
        fdUp.append('db_name', dbName);
        fdUp.append('backup_file', uploadFile);
        fdUp.append('progress_job', jobId);
        req = fetch('ajax/db_setup.php', { method: 'POST', body: fdUp, credentials: 'same-origin' });
      }

      req.then(parseJsonResponse)
        .then(function (data) {
          console.log('restore result', data);
          stopPoll();
          updateRestoreProgressUi({
            phase_label: data.success ? 'اكتملت الاستعادة' : 'فشلت الاستعادة',
            percent: data.success ? 100 : 0,
            bytes_done: 0,
            bytes_left: 0,
            done: true
          });
          if (window.jQuery) window.jQuery('#dbRestoreProgressModal').modal('hide');
          var msg = data.message || (data.success ? 'تم الاستعادة' : 'فشلت الاستعادة');
          if (data.error_groups && data.error_groups.length) {
            console.table(data.error_groups);
          }
          showDbResultModal(
            data.success ? 'تم الاستعادة' : 'فشلت الاستعادة',
            msg,
            !!data.success
          );
          if (data.success) {
            loadMigrationStatus();
            if (typeof loadPeriods === 'function') loadPeriods();
          }
        })
        .catch(function (err) {
          stopPoll();
          if (window.jQuery) window.jQuery('#dbRestoreProgressModal').modal('hide');
          showDbResultModal('خطأ', err.message || 'خطأ في رفع أو استعادة الملف', false);
        })
        .finally(function () {
          btnRestore.disabled = false;
          btnRestore.innerHTML = '<i class="fas fa-file-import ml-1"></i> استعادة نسخة';
          if (restoreUploadInput) restoreUploadInput.value = '';
        });
    });
  }

  // ─── Periods / multi-DB ───
  // منع Enter في حقول المدد من إرسال فورم الإعدادات بالغلط
  var periodEnterTargets = {
    periodDbSelect: null,
    closeDbName: 'btnClosePeriod',
    closeDbLabel: 'btnClosePeriod',
    newDbName: 'btnCreatePeriodDb',
    newDbLabel: 'btnCreatePeriodDb'
  };
  Object.keys(periodEnterTargets).forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        e.stopPropagation();
        var target = periodEnterTargets[id] && document.getElementById(periodEnterTargets[id]);
        if (target && !target.disabled) target.click();
      }
    });
  });
  if (window.jQuery) {
    window.jQuery('#periodCloseModal').on('shown.bs.modal', function () { window.jQuery('#closeDbName').trigger('focus'); });
    window.jQuery('#periodCreateModal').on('shown.bs.modal', function () { window.jQuery('#newDbName').trigger('focus'); });
  }

  function loadPeriods() {
    var sel = document.getElementById('periodDbSelect');
    var label = document.getElementById('periodCurrentLabel');
    if (!sel) return;
    fetch('ajax/period_ops.php?action=list', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data.success) {
          if (label) label.textContent = data.message || 'تعذر التحميل';
          return;
        }
        sel.innerHTML = '';
        (data.databases || []).forEach(function (db) {
          var opt = document.createElement('option');
          opt.value = db.name;
          var tags = [];
          if (db.is_session || db.is_current) tags.push('جلسة');
          if (db.is_global) tags.push('افتراضي');
          if (db.is_closed || db.closed_at) tags.push('مقفلة');
          if (db.exists === false) {
            tags.push('غير موجودة');
            opt.disabled = true;
          }
          var tagTxt = tags.length ? ' [' + tags.join(' · ') + ']' : '';
          opt.textContent = (db.label || db.name) + ' — ' + db.name + tagTxt;
          if (db.is_current) opt.selected = true;
          sel.appendChild(opt);
        });
        if (label) {
          var sessionName = data.session || data.current || '—';
          var globalName = data.global || '—';
          label.textContent = (sessionName === globalName)
            ? ('المختارة الآن: ' + sessionName)
            : ('جلستك: ' + sessionName + ' | افتراضي النظام: ' + globalName);
        }
      })
      .catch(function () {
        if (label) label.textContent = 'تعذر الاتصال';
      });
  }

  function postPeriod(action, fields, btn) {
    if (btn) btn.disabled = true;
    var fd = new FormData();
    fd.append('action', action);
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch('ajax/period_ops.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        var data = res.data || {};
        alert(data.message || (data.success ? 'تم' : 'فشل'));
        if (data.success && (action === 'switch' || action === 'close' || action === 'create')) {
          location.reload();
          return data;
        }
        loadPeriods();
        return data;
      })
      .catch(function () { alert('خطأ في الاتصال بالخادم'); })
      .finally(function () { if (btn) btn.disabled = false; });
  }

  function selectedPeriodName() {
    var sel = document.getElementById('periodDbSelect');
    if (!sel || !sel.value) return '';
    var opt = sel.options[sel.selectedIndex];
    if (opt && opt.disabled) {
      alert('القاعدة غير موجودة على السيرفر');
      return '';
    }
    return sel.value;
  }

  var btnSwitch = document.getElementById('btnSwitchPeriod');
  if (btnSwitch) {
    loadPeriods();
    btnSwitch.addEventListener('click', function () {
      var name = selectedPeriodName();
      if (!name) return;
      if (!confirm('تبديل جلستك إلى القاعدة: ' + name + '؟\n(لن يتأثر باقي المستخدمين)')) return;
      postPeriod('switch', { db_name: name, make_global: '0' }, btnSwitch);
    });
  }

  var btnSwitchGlobal = document.getElementById('btnSwitchPeriodGlobal');
  if (btnSwitchGlobal) {
    btnSwitchGlobal.addEventListener('click', function () {
      var name = selectedPeriodName();
      if (!name) return;
      if (!confirm('تعيين "' + name + '" كمدة افتراضية لكل المستخدمين الجدد والجلسات بدون اختيار؟')) return;
      if (!confirm('تأكيد: هذا يغيّر الافتراضي على مستوى النظام.')) return;
      postPeriod('switch', { db_name: name, make_global: '1' }, btnSwitchGlobal);
    });
  }

  var btnClose = document.getElementById('btnClosePeriod');
  if (btnClose) {
    btnClose.addEventListener('click', function () {
      var name = (document.getElementById('closeDbName') || {}).value || '';
      var label = (document.getElementById('closeDbLabel') || {}).value || '';
      name = name.trim();
      if (!name) { alert('أدخل اسم القاعدة الجديدة'); return; }
      if (!confirm('تأكيد قفل المدة الحالية وإنشاء "' + name + '" بالأرصدة الافتتاحية؟\nلن تُنقل حركات الفترة القديمة.')) return;
      if (!confirm('تأكيد نهائي: العملية لا يمكن التراجع عنها بسهولة.')) return;
      postPeriod('close', { db_name: name, label: label }, btnClose);
    });
  }

  var btnCreateDb = document.getElementById('btnCreatePeriodDb');
  if (btnCreateDb) {
    btnCreateDb.addEventListener('click', function () {
      var name = (document.getElementById('newDbName') || {}).value || '';
      var label = (document.getElementById('newDbLabel') || {}).value || '';
      name = name.trim();
      if (!name) { alert('أدخل اسم القاعدة'); return; }
      if (!confirm('إنشاء قاعدة جديدة فارغة باسم ' + name + '؟')) return;
      postPeriod('create', { db_name: name, label: label }, btnCreateDb);
    });
  }

  document.querySelectorAll('.js-save-license').forEach(function (btnSaveLicense) {
    btnSaveLicense.addEventListener('click', function () {
      var input = document.getElementById(btnSaveLicense.getAttribute('data-input'));
      var msg = document.getElementById(btnSaveLicense.getAttribute('data-msg'));
      var key = input ? input.value.trim() : '';
      if (!key) {
        alert('أدخل مفتاح الترخيص');
        return;
      }
      btnSaveLicense.disabled = true;
      var fd = new FormData();
      fd.append('license_key', key);
      fetch('ajax/save_license.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (msg) {
            msg.className = 'mt-2 alert ' + (data.licensed ? 'alert-success' : 'alert-danger');
            msg.textContent = data.licensed ? 'النسخة مرخصة' : (data.message || 'فشل التفعيل');
          }
          if (data.licensed) location.reload();
        })
        .catch(function () { alert('خطأ في الاتصال بالخادم'); })
        .finally(function () { btnSaveLicense.disabled = false; });
    });
  });

  var btnGitPull = document.getElementById('btnGitPull');
  var gitPullStatus = document.getElementById('git-pull-status');
  if (btnGitPull) {
    btnGitPull.addEventListener('click', function () {
      if (!confirm('هل أنت متأكد من سحب التحديثات من مستودع Git؟')) return;
      btnGitPull.disabled = true;
      btnGitPull.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري السحب...';
      gitPullStatus.style.display = 'block';
      gitPullStatus.textContent = 'جاري الاتصال...';

      fetch('ajax/git_pull.php')
        .then(function (r) { return r.json(); })
        .then(function (data) {
          gitPullStatus.className = 'alert mt-3 ' + (data.success ? 'alert-success' : 'alert-danger');
          gitPullStatus.textContent = (data.url_used ? 'URL Used: ' + data.url_used + '\n\n' : '') + data.output;
        })
        .catch(function () {
          gitPullStatus.className = 'alert mt-3 alert-danger';
          gitPullStatus.textContent = 'حدث خطأ في الاتصال.';
        })
        .finally(function () {
          btnGitPull.disabled = false;
          btnGitPull.innerHTML = '<i class="fas fa-sync-alt ml-1"></i> سحب التحديثات';
        });
    });
  }
  // فتح التاب من الـ hash (#tab-print إلخ)
  function activateTabFromHash() {
    var hash = window.location.hash;
    if (!hash) return;
    var pane = document.querySelector(hash);
    if (!pane) return;
    var link = document.querySelector('[data-toggle="pill"][href="' + hash + '"]');
    if (!link) return;
    if (window.jQuery) {
      window.jQuery(link).tab('show');
    } else {
      link.click();
    }
  }
  activateTabFromHash();
  window.addEventListener('hashchange', activateTabFromHash);
});
</script>

<?php include('includes/footer.php'); ?>
