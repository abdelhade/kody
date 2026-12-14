<!-- Main Sidebar Container -->
<aside class="main-sidebar elevation-4 font-light">
  <!-- Brand Logo -->


  <!--                                             Sidebar                                                                        -->
  <div class="sidebar" style="height:100%; overflow-y: auto;">

    <div class="user-panel d-flex flex-column">
      <div class="d-flex align-items-center mb-2">
        <div class="image-user me-2">
          <?php
            $sidebar_logo = $rowstg['company_logo'] ?? '';
            if (!empty($sidebar_logo) && file_exists(__DIR__ . '/../assets/logo/' . $sidebar_logo)) {
                $sidebar_logo_src = 'assets/logo/' . htmlspecialchars($sidebar_logo, ENT_QUOTES, 'UTF-8');
            } else {
                $sidebar_logo_src = 'assets/logo/hors.png';
            }
          ?>
          <a href="index.php" title="<?= $lang_dashboard ?>">
            <img src="<?= $sidebar_logo_src ?>?v=<?= isset($rowstg['company_logo']) ? md5($rowstg['company_logo']) : '1' ?>" alt="User Image"
              style="height: 45px; width: 45px; border-radius: 10px; object-fit: cover; box-shadow: 0 2px 8px rgba(0,0,0,0.2);"
              onerror="this.onerror=null; this.src='assets/logo/hors.png';">
          </a>
        </div>
        <div class="info flex-grow-1">
          <a href="" class="d-block" style="margin-bottom: 0;"><?php echo "اهلا يا " . $_SESSION['login'] ?></a>
        </div>
      </div>
      <div class="search-wrapper" style="position: relative;">
        <i class="fas fa-search"
          style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 0.85rem; pointer-events: none; z-index: 1;"></i>
        <input class="form-control form-control-sm" type="text" placeholder="<?= $lang_search_placeholder ?>"
          id="searchSide" style="padding-right: 35px;">
      </div>
    </div>
    <?php ob_start(); ?>
    <nav class="mt-2">

      <!--                                             main                                                                        -->

      <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">

        <!--                                             البيانات الاساسيه                                                                        -->
                  <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-pen"></i>
              <p>
                <?= $lang_basic_data ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview bg-white-950 shadow-inner shadow-slate-500" id="acc-report"
              style="display: none;">


              <li class="nav-item">
                <a href="acc_report.php?acc=clients" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_clients ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=suppliers" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_suppliers ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=funds" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_funds ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=banks" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_banks ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=notes_receivable" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p>أوراق القبض</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=notes_payable" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p>أوراق الدفع</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=stores" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_stores ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=expenses" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_expenses ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=revenous" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_revenues ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=creditors" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_creditors ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=depitors" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_debtors ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=partners" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_partners ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=assets" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_assets ?></p>
                </a>
              </li>

              <?php if (($rowstg['showrent'] ?? 0) == 1) { ?>
              <li class="nav-item">
                <a href="acc_report.php?acc=rentable" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_rentable_assets ?></p>
                </a>
              </li>
              <?php } ?>

              <li class="nav-item">
                <a href="mytowns.php?acc=rentable" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_towns ?></p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php?acc=employees" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_sideemployees ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="acc_report.php?acc=delivery" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-motorcycle"></i> </i>
                  <p>ديليفري</p>
                </a>
              </li>
            </ul>
          </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fa fas-sharp fa-solid fa-file-invoice-dollar fas-2xl"></i>
              <p>
                <?= $lang_purchases ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">





              <li class="nav-item">
                <a href="sales.php?q=purchase" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_purchase_invoice ?>
                  </p>
                </a>
              </li>


              <li class="nav-item">
                <a href="sales.php?q=resale" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_purchase_return ?>
                  </p>
                </a>
              </li>


              <li class="nav-item">
                <a href="sales.php?q=po" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_purchase_order ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="sales.php?q=barcode_print" class="nav-link">
                  <i class="nav-icon fas fa-barcode"></i>
                  <p>مستند طباعة باركود</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="operations_summary.php?q=barcode_print" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>سجل مستندات الباركود</p>
                </a>
              </li>
            </ul>
          </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-store"></i>
              <p>
                <?= $lang_inventory_management ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" id="stock" style="display: none;">

              <li class="nav-item" id="myitems">
                <a href="myitems.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_items ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="myunits.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_units ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="mygroups.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_groups ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="item_categories.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_categories ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="inv_operations.php?q=all" class="nav-link">
                  <i class="nav-icon fas fa-tags"></i>
                  <p>التسعير والباركود</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="barcode_search.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_item_price ?></p>
                </a>
              </li>

            </ul>
          </li>


        <li class="nav-item has-treeview">
              <a href="#" class="nav-link nav-link-basic">
                <i class="nav-icon fa fas-sharp fa-solid fa-file-invoice-dollar fas-2xl"></i>
                <p>
                  <?= $lang_sales ?>
                  <i class="fas fa-angle-left right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">




                <li class="nav-item">
                  <a href="sales.php?q=sale" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      <?= $lang_sales_invoice ?>
                    </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="sales.php?q=rebuy" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      فاتورة مردود مبيعات
                    </p>
                  </a>
                </li>




                <li class="nav-item">
                  <a href="sales.php?q=so" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      <?= $lang_sales_order ?>
                    </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="sales.php?q=offer" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p><?= $lang_price_offer ?>
                    </p>
                  </a>
                </li>
              

                <li class="nav-item has-treeview">
                  <a href="#" class="nav-link nav-link-basic">
                    <i class="nav-icon fas fa-store"></i>
                    <p>
                      <?= $lang_pos ?>
                      <i class="fas fa-angle-left right"></i>
                    </p>
                  </a>
                  <ul class="nav nav-treeview shadow-inner shadow-slate-500" id="pos-menu" style="display: none;">
                    <?php
                    require_once __DIR__ . '/pos_type.php';
                    $pos_type = kody_normalize_pos_type($rowstg['pos_type'] ?? 'barcode');
                    if ($pos_type === 'clothes') {
                    ?>
                    <li class="nav-item">
                      <a href="pos_clothes.php" class="nav-link">
                        <i class="nav-icon fas fa-tshirt"></i>
                        <p>POS الملابس</p>
                      </a>
                    </li>
                    <?php } elseif ($pos_type === 'market') { ?>
                    <li class="nav-item">
                      <a href="pos_supermarket.php" class="nav-link">
                        <i class="nav-icon fas fa-shopping-cart"></i>
                        <p>نقطة بيع ماركت</p>
                      </a>
                    </li>
                    <?php } else { ?>
                    <li class="nav-item">
                      <a href="pos_barcode.php" class="nav-link">
                        <i class="nav-icon fas fa-utensils"></i>
                        <p>نقطة بيع مطعم</p>
                      </a>
                    </li>
                    <li class="nav-item">
                      <a href="pos_supermarket.php" class="nav-link">
                        <i class="nav-icon fas fa-shopping-cart"></i>
                        <p>نقطة بيع سوبر ماركت</p>
                      </a>
                    </li>
                    <?php } ?>

                    <li class="nav-item">
                      <a href="crud_tables.php" class="nav-link">
                        <i class="nav-icon fas fa-list"></i>
                        <p><?= $lang_table_management ?> </p>
                      </a>
                    </li>

                    <li class="nav-item">
                      <a href="closed_sessions.php" class="nav-link">
                        <i class="nav-icon fas fa-list"></i>
                        <p><?= $lang_closed_sessions ?></p>
                      </a>
                    </li>

                    <?php if (($rowstg['showvisits'] ?? 0) == 1) { ?>
                    <li class="nav-item">
                      <a href="visits.php" class="nav-link">
                        <i class="nav-icon fas fa-user-check"></i>
                        <p><?= $lang_visits ?? 'الزيارات' ?></p>
                      </a>
                    </li>
                    <?php } ?>
                  </ul>
                </li>
              </ul>
            </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-money-bill-wave"></i>
              <p>
                <?= $lang_bonds ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">


              <li class="nav-item">
                <a href="add_voucher.php?t=recive" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_receipt_voucher ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="add_voucher.php?t=payment" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_payment_voucher ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="add_multi_voucher.php?t=recive" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_multi_receipt ?? 'سند قبض متعدد' ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="add_multi_voucher.php?t=payment" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_multi_payment ?? 'سند دفع متعدد' ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="vouchers.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_bonds ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="cheques.php" class="nav-link">
                  <i class="nav-icon fas fa-money-check"></i>
                  <p>الشيكات</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="add_cheque.php?t=receive" class="nav-link">
                  <i class="nav-icon fas fa-plus-circle"></i>
                  <p>شيك قبض</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="add_cheque.php?t=pay" class="nav-link">
                  <i class="nav-icon fas fa-minus-circle"></i>
                  <p>شيك دفع</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="cheques_due_report.php" class="nav-link">
                  <i class="nav-icon fas fa-calendar-alt"></i>
                  <p>استحقاق الشيكات</p>
                </a>
              </li>
            </ul>
          </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-boxes"></i>
              <p>
                عمليات المخزون
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" id="stock-ops" style="display: none;">

              <li class="nav-item">
                <a href="items_start_balance.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_opening_balances_stores ?></p>
                </a>
              </li>

              <li class="nav-item" id="edititemgroups">
                <a href="edit_item_groups.php" class="nav-link">
                  <i class="nav-icon fas fa-object-group"></i>
                  <p>تعديل مجموعات الأصناف</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="inventory_audit.php" class="nav-link">
                  <i class="nav-icon fas fa-clipboard-check"></i>
                  <p><?= $lang_inventory_audit ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="sales.php?q=store_transfer" class="nav-link">
                  <i class="nav-icon fas fa-exchange-alt"></i>
                  <p>تحويل مخزني</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="operations_summary.php?q=store_transfer" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>التحويلات المخزنية</p>
                </a>
              </li>

            </ul>
          </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-industry"></i>
              <p>
                التصنيع
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" id="manufacturing-menu" style="display: none;">

              <li class="nav-item">
                <a href="manufacturing.php" class="nav-link">
                  <i class="nav-icon fas fa-industry"></i>
                  <p>أمر تصنيع</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="operations_summary.php?q=manufacturing" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>سجل التصنيع</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="batch_tracker.php" class="nav-link">
                  <i class="nav-icon fas fa-barcode"></i>
                  <p>تتبع التشغيلات</p>
                </a>
              </li>

            </ul>
          </li>


        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-book"></i>
              <p>
                <?= $lang_general_accounts ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">


              <li class="nav-item">
                <a href="add_journal.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_journal_entry ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="addmulti_journal.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_multi_journal ?? 'قيد متعدد' ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="multi_journals.php" class="nav-link">
                  <i class="nav-icon fas fa-list-ol"></i>
                  <p>كل القيود المتعددة</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="daily_journal.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p>
                    <?= $lang_daily_journals ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="operations_summary.php?q=all" class="nav-link">
                  <i class="nav-icon fas fa-list-alt"></i>
                  <p>كل العمليات</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="journals_without_operations.php" class="nav-link">
                  <i class="nav-icon fas fa-unlink"></i>
                  <p>القيود بدون عمليات</p>
                </a>
              </li>

              <li class="nav-item">
                <a href="unbalanced_journals.php" class="nav-link">
                  <i class="nav-icon fas fa-not-equal"></i>
                  <p>القيود غيرالمتزنة</p>
                </a>
              </li>


              <li class="nav-item">
                <a href="accounts.php" class="nav-link">
                  <i class="nav-icon fas fa-list"></i>
                  <p><?= $lang_chart_of_accounts ?>
                  </p>
                </a>
              </li>


              <li class="nav-item">
                <a href="acc_report.php" class="nav-link">
                  <i class="nav-icon fas fa-list "></i>
                  <p><?= $lang_accounts_list ?>
                  </p>
                </a>
              </li>

              <li class="nav-item">
                <a href="balance_sheet.php" class="nav-link">
                  <i class="nav-icon fas fa-balance-scale"></i>
                  <p><?= $lang_balance_sheet ?? 'تقرير الميزانية' ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="profit_loss.php" class="nav-link">
                  <i class="nav-icon fas fa-chart-line"></i>
                  <p><?= $lang_profit_loss ?? 'الأرباح والخسائر' ?></p>
                </a>
              </li>

              <li class="nav-item has-treeview">
                <a href="#" class="nav-link nav-link-basic">
                  <i class="nav-icon fas fa-building"></i>
                  <p>
                    <?= $lang_assets_operations ?>
                    <i class="fas fa-angle-left right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                  <li class="nav-item">
                    <a href="add_journal.php?a=1" class="nav-link">
                      <i class="nav-icon fas fa-list"></i>
                      <p><?= $lang_buy_asset ?></p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="add_journal.php?a=2" class="nav-link">
                      <i class="nav-icon fas fa-list"></i>
                      <p><?= $lang_sell_asset ?></p>
                    </a>
                  </li>
                </ul>
              </li>

            </ul>
          </li>


            <li class="nav-item has-treeview">
              <a href="#" class="nav-link nav-link-basic">

                <i class="nav-icon fas fa-address-book"></i>
                <p>
                  <?= $lang_job_data ?>
                  <i class="fas fa-angle-left right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                <li class="nav-item">
                  <a href="employees.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sideemployees ?></p>
                  </a>
                </li>
                <!-- <li class="nav-item">
                  <a href="emp_targets_report.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-bullseye"></i> </i>
                    <p>تارجيت الموظفين</p>
                  </a>
                </li> -->

                <li class="nav-item">
                  <a href="shifts.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_shifts ?></p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="jops.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sidejops ?></p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="joprules.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_siderules ?></p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="joplevels.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sidejoplevels ?></p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="departments.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sidedepartments ?></p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="hr_operations.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-cogs"></i> </i>
                    <p><?= $lang_operations ?></p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="employee_operations.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-users-cog"></i> </i>
                    <p><?= $lang_employee_operations ?></p>
                  </a>
                </li>






              </ul>
            </li>


            <li class="nav-item has-treeview">
              <a href="#" class="nav-link nav-link-basic">
                <i class="nav-icon fas fa-calendar"></i>
                <p>
                  <?= $lang_sideattendance ?>
                  <i class="fas fa-angle-left right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                <li class="nav-item">
                  <a href="manualattandance.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p> <?= $lang_attendance_log ?> </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="machinelog.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_import_attendance ?></p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="calcsalary.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sideattennotebook ?></p>
                  </a>
                </li>



                <li class="nav-item">
                  <a href="shifts.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_sideshiftmanagement ?></p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="add_calcsalary.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-calculator"></i> </i>
                    <p><?= $lang_attendance_processing ?? 'معالجة الحضور' ?></p>
                  </a>
                </li>

                <li class="nav-item has-treeview">
                  <a href="#" class="nav-link nav-link-basic">
                    <i class="nav-icon fas fa-industry"></i>
                    <p>
                      <?= $lang_productivity ?>
                      <i class="fas fa-angle-left right"></i>
                    </p>
                  </a>
                  <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                    <li class="nav-item">
                      <a href="production.php" class="nav-link">
                        <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                        <p><?= $lang_daily_production ?></p>
                      </a>
                    </li>
                    <li class="nav-item">
                      <a href="add_production.php" class="nav-link">
                        <i class="far "> <i class="nav-icon fas fa-plus"></i> </i>
                        <p><?= $lang_add_daily_production ?? 'إضافة انتاجية' ?></p>
                      </a>
                    </li>
                  </ul>
                </li>

                <li class="nav-item has-treeview">
                  <a href="#" class="nav-link nav-link-basic">
                    <i class="nav-icon fas fa-coins"></i>
                    <p>
                      <?= $lang_payroll_calcs ?? 'احتسابات الرواتب' ?>
                      <i class="fas fa-angle-left right"></i>
                    </p>
                  </a>
                  <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                    <li class="nav-item">
                      <a href="payroll_calcs.php" class="nav-link">
                        <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                        <p><?= $lang_payroll_calcs_list ?? 'قائمة الاحتسابات' ?></p>
                      </a>
                    </li>
                    <li class="nav-item">
                      <a href="add_payroll_calc.php" class="nav-link">
                        <i class="far "> <i class="nav-icon fas fa-plus"></i> </i>
                        <p><?= $lang_add_payroll_calc ?? 'إضافة احتساب' ?></p>
                      </a>
                    </li>
                  </ul>
                </li>
              </ul>
            </li>







              <li class="nav-item has-treeview">
                <a href="#" class="nav-link nav-link-basic">
                  <i class="nav-icon fas fa-tasks"></i>
                  <p>
                    <?= $lang_hr ?>
                    <i class="fas fa-angle-left right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">

                  <li class="nav-item has-treeview">
                    <a href="#" class="nav-link nav-link-basic">
                      <i class="nav-icon fas fa-tasks"></i>
                      <p>
                        <?= $lang_tasks ?>
                        <i class="fas fa-angle-left right"></i>
                      </p>
                    </a>
                    <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                      <li class="nav-item">
                        <a href="add_task.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_new_task ?></p>
                        </a>
                      </li>

                      <li class="nav-item">
                        <a href="tasks.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_all_tasks ?></p>
                        </a>
                      </li>


                      <li class="nav-item">
                        <a href="followup.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p> <?= $lang_finished_tasks ?></p>
                        </a>
                      </li>




                    </ul>

                  </li>




                  <li class="nav-item has-treeview  shadow-slate-500">
                    <a href="#" class="nav-link nav-link-basic">
                      <i class="nav-icon fas fa-tasks"></i>
                      <p>
                        <?= $lang_performance_rates ?> <i class="fas fa-angle-left right"></i>
                      </p>
                    </a>
                    <ul class="nav nav-treeview shadow-inner  shadow-slate-500" style="display: none;">
                      <li class="nav-item">
                        <a href="kbis.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_performance_rates ?></p>
                        </a>
                      </li>

                      <li class="nav-item">
                        <a href="emp_kbis.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_kpi_weight ?></p>
                        </a>
                      </li>


                    </ul>
                  </li>




                  <li class="nav-item has-treeview  shadow-inner ">
                    <a href="#" class="nav-link">
                      <i class="nav-icon fas fa-list"></i>
                      <p>
                        <?= $lang_sidecontracts ?>
                        <i class="fas fa-angle-left right"></i>
                      </p>
                    </a>
                    <ul class="nav nav-treeview shadow-inner shadow-inner " style="display: none;">


                      <li class="nav-item">
                        <a href="trainingcontracts.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_sidetrainingcontracts ?></p>
                        </a>
                      </li>

                      <li class="nav-item">
                        <a href="hiringcontracts.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_sidehiringcontracts ?></p>
                        </a>
                      </li>

                      <li class="nav-item">
                        <a href="externalcontracts.php" class="nav-link">
                          <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                          <p><?= $lang_sideoutsourcecontracts ?></p>
                        </a>
                      </li>
                    </ul>
                  </li>








                  <li class="nav-item has-treeview">
                    <a href="cvs.php" class="nav-link">
                      <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                      <p>
                        <?= $lang_cvs ?>

                      </p>
                    </a>
                  </li>


                
                <?php if (($rowstg['showpulse'] ?? 1) == 1) { ?>
                <li class="nav-item has-treeview">
                  <a href="#" class="nav-link nav-link-basic">
                    <i class="nav-icon fas fa-bolt text-warning"></i>
                    <p>
                      Pulse (تقييم لحظي)
                      <i class="fas fa-angle-left right"></i>
                    </p>
                  </a>
                  <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                    <li class="nav-item">
                      <a href="pulse.php" class="nav-link">
                        <i class="nav-icon fas fa-plus-circle"></i>
                        <p>تسجيل تقييم</p>
                      </a>
                    </li>
                    <li class="nav-item">
                      <a href="pulse_stats.php" class="nav-link">
                        <i class="nav-icon fas fa-chart-bar"></i>
                        <p>الإحصائيات واللوحة</p>
                      </a>
                    </li>
                    <li class="nav-item">
                      <a href="pulse_types.php" class="nav-link">
                        <i class="nav-icon fas fa-tags"></i>
                        <p>أنواع التقييم</p>
                      </a>
                    </li>
                  </ul>
                </li>
                <?php } ?>
                  </ul>
              </li>


        <?php if (($rowstg['showcards'] ?? 0) == 1) { ?>
        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-credit-card"></i>
              <p>
                <?= $lang_card_management_title ?> <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" id="cards" style="display: none;">

              <li class="nav-item">
                <a href="add_booking.php" class="nav-link">
                  <i class="nav-icon fas fa-plus"></i>
                  <p>
                    <?= $lang_add_card ?>
                  </p>
                </a>
              </li>

              <li class="nav-item" id="card-pass">
                <a href="booking.php" class="nav-link">
                  <i class="nav-icon fas fa-arrow-right"></i>
                  <p><?= $lang_card_pass ?></p>
                </a>
              </li>

              <li class="nav-item" id="card-management">
                <a href="bookings.php" class="nav-link">
                  <i class="nav-icon fas fa-cogs"></i>
                  <p><?= $lang_card_management ?></p>
                </a>
              </li>

            </ul>
          </li>
        <?php } ?>


        <?php if (($rowstg['showrent'] ?? 0) == 1) { ?>
            <li class="nav-item has-treeview">
              <a href="#" class="nav-link nav-link-basic">
                <i class="nav-icon fas fa-money-bill-wave"></i>
                <p>
                  <?= $lang_rent_section ?>
                  <i class="fas fa-angle-left right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">

                <li class="nav-item">
                  <a href="add_rent.php" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      <?= $lang_lease_contract ?>
                    </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="rentables.php" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      <?= $lang_rentable_units ?>
                    </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="myrentables.php" class="nav-link">
                    <i class="nav-icon fas fa-list"></i>
                    <p>
                      <?= $lang_rent_duration ?>
                    </p>
                  </a>
                </li>

              </ul>
            </li>
        <?php } ?>


        <?php if (($rowstg['showclinc'] ?? 0) == 1) { ?>
            <li class="nav-item has-treeview">
              <a href="#" class="nav-link nav-link-basic">
                <i class="nav-icon fas fa-stethoscope" style="color:#FFD43B"></i>
                <p>
                  <?= $lang_clinic ?>
                  <i class="fas fa-angle-left right"></i>
                </p>
              </a>

              <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">

                <li class="nav-item">
                  <a href="reservations.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p> <?= $lang_reservations ?> </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="patients.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_patient_data ?></p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="reservations.php?c=end" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p> <?= $lang_ended_reservations ?> </p>
                  </a>
                </li>

                <li class="nav-item">
                  <a href="drugs.php" class="nav-link">
                    <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                    <p><?= $lang_drugs ?> </p>
                  </a>
                </li>


              </ul>

            </li>
        <?php } ?>
        
        <li class="divider"></li>


        


          

        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-tasks"></i>
              <p>
                <?= $lang_crm ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
              <li class="nav-item">
                <a href="clients.php" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p><?= $lang_advanced_client_entry ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="chances.php" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p> <?= $lang_chances_management ?></p>
                </a>
              </li>

              <li class="nav-item">
                <a href="calls.php" class="nav-link">
                  <i class="far "> <i class="nav-icon fas fa-list"></i> </i>
                  <p>
                    <?= $lang_calls_management ?>
                  </p>
                </a>
              </li>
            </ul>
          </li>

        






        <li class="nav-item" id="reports-menu">
            <a href="reports.php" class="nav-link" id="reports-link">
              <i class="nav-icon fas fa-chart-line"></i>
              <p><?= $lang_sidereports ?></p>
            </a>
          </li>

        <li class="nav-item has-treeview">
            <a href="#" class="nav-link nav-link-basic">
              <i class="nav-icon fas fa-cog"></i>
              <p><?= $lang_settings ?>
                <i class="fas fa-angle-left right"></i>
              </p>
            </a>
            <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">

              <li class="nav-item">
                <a href="change_password.php" class="nav-link">
                  <i class="nav-icon fas fa-key"></i>
                  <p><?= $lang_change_password ?></p>
                </a>
              </li>

              <li class="nav-item has-treeview">
                <a href="#" class="nav-link nav-link-basic">
                  <i class="nav-icon fas fa-sliders-h"></i>
                  <p>
                    <?= $lang_system ?>
                    <i class="fas fa-angle-left right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview shadow-inner shadow-slate-500" style="display: none;">
                  <li class="nav-item">
                    <a href="setting.php" class="nav-link">
                      <i class="nav-icon fas fa-cogs"></i>
                      <p>إعدادات عامة</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="start_balance.php" class="nav-link">
                      <i class="nav-icon fas fa-list "></i>
                      <p><?= $lang_accounts_opening_balance ?></p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="items_start_balance.php" class="nav-link">
                      <i class="nav-icon fas fa-list "></i>
                      <p><?= $lang_items_opening_balance ?></p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="sky_soft.php" class="nav-link">
                      <i class="nav-icon fas fa-database"></i>
                      <p>Sky Soft</p>
                    </a>
                  </li>
                </ul>
              </li>

            </ul>
          </li>
        




    </nav>
    <?= Can::filterMenu(ob_get_clean()) ?>


    <!-- /.sidebar-menu -->
  </div>
  <!-- /.sidebar -->


  <script>
    $(function () {
      if (window.location.href.includes('acc_report.php')) {
        $('#acc-report').show().addClass('bg-slate-100');
      }

      if (window.location.href.indexOf('reports.php') !== -1) {
        $('#reports-link').addClass('active');
      }

      if (window.location.href.includes('myitems.php')) {
        $('#stock').show().addClass('bg-slate-100');
        $('#myitems').addClass('bg-slate-200');
      }

      if (window.location.href.includes('deleted_items.php')) {
        $('#stock').show().addClass('bg-slate-100');
        $('#deleteditems').addClass('bg-slate-200');
      }

      if (window.location.href.includes('edit_item_groups.php')) {
        $('#stock-ops').show().addClass('bg-slate-100');
        $('#edititemgroups').addClass('bg-slate-200');
      }

      if (window.location.href.includes('manufacturing.php') || window.location.href.includes('batch_tracker.php')) {
        $('#manufacturing-menu').show().addClass('bg-slate-100');
      }

      if (window.location.href.includes('reservations.php')) {
        $('#clinic').show().addClass('bg-slate-100');
        $('#reservations').addClass('bg-slate-200');
      }

      // قسم رئيسي يتفتح → يقفل باقي الأقسام الرئيسية فقط (الداخلي ميقفلش حاجة)
      $(document).on('click', '.nav-sidebar > .nav-item.has-treeview > .nav-link', function () {
        var $li = $(this).parent('.nav-item');
        $li.siblings('.nav-item.menu-open').each(function () {
          var $sib = $(this);
          $sib.removeClass('menu-open');
          $sib.children('ul.nav-treeview').stop(true, true).slideUp(300);
          $sib.find('.nav-item.menu-open').removeClass('menu-open');
          $sib.find('ul.nav-treeview').stop(true, true).slideUp(300);
        });
      });

      // لما أي قائمة تتفتح، سكرول لآخر السايد بار
      var sidebarEl = document.querySelector('.sidebar');

      $(document).on('click', '.nav-link-basic', function () {
        var observer = new MutationObserver(function (mutations, obs) {
          sidebarEl.scrollTo({ top: sidebarEl.scrollHeight, behavior: 'smooth' });
          obs.disconnect(); // نوقف المراقبة بعد أول تغيير
        });
        observer.observe(sidebarEl, { subtree: true, attributes: true, attributeFilter: ['style'] });

        // fallback لو المراقب متأخر
        setTimeout(function () {
          observer.disconnect();
          sidebarEl.scrollTo({ top: sidebarEl.scrollHeight, behavior: 'smooth' });
        }, 600);
      });

    });
  </script>
</aside>