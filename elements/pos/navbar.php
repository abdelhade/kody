<nav class="navbar navbar-expand font-xs font-light p-0 bg-slate-200" >
  <ul class="navbar-nav">     <svg class="mr-3 size-5 animate-spin ..." viewBox="0 0 24 24">
    <!-- ... -->
  </svg>
    </li>
    <li class="nav-item d-none d-sm-inline-block" >
      <a href="index.php" class="nav-link"><?=$lang_sidemain?></a>
    </li>
    <li>
    <?php include('elements/pos/close_modal.php')?>
    </li>
    <li class="nav-item d-none d-sm-inline-block">
      <a href="do/do_logout.php" class="nav-link"><?=$lang_navlogout?></a>

    </li>
    <li class="nav-item d-flex align-items-center px-2">
      <button type="button" class="btn btn-sm theme-toggle-btn" data-theme-toggle title="تبديل الوضع الفاتح / الداكن" aria-label="تبديل الوضع الفاتح / الداكن">
        <i class="fas fa-moon" data-theme-icon></i>
      </button>
    </li>
  </ul>


</nav>