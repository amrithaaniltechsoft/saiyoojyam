<!doctype html>

<html
  lang="en"
  class="layout-menu-fixed layout-compact"
  data-assets-path="../assets/"
  data-template="vertical-menu-template-free">
  
  <!--header section start-->

   <?= $this->include('admin/includes/header')?>

  <!--header section end-->

  <style>
    .history_btn{
      
      background: cadetblue;
      border: cadetblue;
      color: #fff !important;

    }

    .history_btn:hover {

      background: cadetblue;
      border: cadetblue;
      color: #fff !important;
    }

    .historyTable,
    .historyTable th,
    .historyTable td {

      border: 1px solid #dbdee0;
      border-collapse: collapse;

    }

    .historyTable th,
    .historyTable td {

      padding: 10px 10px;

    }

    .historyTable th{

      color: #000000c4;
      font-weight: 500;

    }
    

  </style>

          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Content -->
            <div class="container-xxl flex-grow-1 container-p-y">
              <!-- Basic Layout & Basic with Icons -->
              <div class="row mb-6 gy-6">
                <!-- Basic Layout -->
                <?php 
                  $check_date = date('Y-m-01');
                  $show_invoice_form = (empty($last_paid_amount) || $last_paid_amount < $check_date);

                  if (!empty($inmates_check_out) && $inmates_check_out != '0000-00-00') {
                    $date = new DateTime($inmates_check_out);
                    $date->setDate($date->format('Y'), $date->format('m'), 01);
                    $newCheckDate = $date->format('Y-m-d');
                    if (!empty($last_paid_amount) && $last_paid_amount >= $newCheckDate) {
                      $show_invoice_form = false;
                    }
                  }

                  if ($show_invoice_form) {
                ?> 
                <div class="col-xxl invoice_detail">
                  <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                      <h5 class="mb-0">View Invoice</h5>
                      
                    </div>
                    <div class="card-body">
                      <form id="add_form" enctype="multipart/form-data">

                        


                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Name</label>
                          <div class="col-sm-10">
                            <input type="text" class="form-control" name="" id="basic-default-name" value="<?php echo $inmates->inmates_name;?>" readonly/>
                          </div>
                        </div>

                         

                       
                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Join In Date</label>
                          <div class="col-sm-10">
                            <input type="date" class="form-control join_in_date_clz" name="" value="<?php echo $inmates->inmates_check_in_date;?>" id="html5-date-input" readonly/>
                          </div>
                        </div>


                         <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Payment Month</label>
                          <div class="col-sm-10">
                            <?php
                              $ciDay = (int)date('j', strtotime($inmates->inmates_check_in_date));
                              $ciMonthDate = date('Y-m-01', strtotime($inmates->inmates_check_in_date));
                              $formPaymentMonthDisplay = date('M-Y', strtotime($payment_month));
                              if ($ciDay >= 21 && empty($invoices)) {
                                  $formPaymentMonthDisplay = date('M-Y', strtotime($ciMonthDate)) . ' & ' . date('M-Y', strtotime($payment_month));
                              }
                            ?>
                            <input type="text" class="form-control payment_month" name="" value="<?php echo $formPaymentMonthDisplay;?>" id="html5-date-input" readonly/>
                          </div>
                        </div>

                        
                        



                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Building</label>
                          <div class="col-sm-10">
                             <input type="text" class="form-control building_name_input" name="" id="basic-default-name" value="<?php echo !empty($effective_building_name) ? $effective_building_name : $inmates->building_name;?>" readonly/>
                          </div>
                        </div>


                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Rooms</label>
                          <div class="col-sm-10">
                             <input type="text" class="form-control room_name_input" name="" id="basic-default-name" value="<?php echo !empty($effective_room_name) ? $effective_room_name : $inmates->rooms_name;?>" readonly/>
                          </div>
                        </div>


                        <?php if(empty($invoices)){ ?> 

                        <div class="row mb-6 caution_div">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Caution Deposit</label>
                          <div class="col-sm-10">
                            <input type="text" class="form-control caution_deposit" name="caution_deposit" id="basic-default-name" value="<?php echo $tariffs->tariffs_caution_deposit;?>" readonly />
    
                            <!-- Checkbox added here -->
                            <div class="form-check mt-2">
                              <input class="form-check-input" type="checkbox" value="1" id="cautionCheck" name="caution_check" checked>
                              <label class="form-check-label" for="cautionCheck">
                                Pay Caution Deposit
                              </label>
                            </div>
                          </div>
                        </div>


                        <!---->

                        <?php } ?>

                        <?php if(empty($invoices)){ ?> 

                         <div class="row mb-6 admission_fees">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Admission fees</label>
                          <div class="col-sm-10">
                            <input type="text" class="form-control admission_fee" name="admission_fees" id="basic-default-name" value="<?php echo $tariffs->tariffs_admission_fees;?>" readonly/>
                            <!-- Checkbox added here -->
                            <div class="form-check mt-2">
                              <input class="form-check-input" type="checkbox" value="2" id="admissionFees" name="admission_check" checked>
                              <label class="form-check-label" for="admissionFees">
                                Pay Admission fees
                              </label>
                            </div>
                          
                          </div>
                        </div>

                        <?php } ?>



                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Rent Per Month</label>
                          <div class="col-sm-10">
                             <input type="text" class="form-control rent_per_day" name="one_month_amount" id="basic-default-name" value="<?php echo !empty($rent_per_month) ? $rent_per_month : $tariffs->tariffs_price;?>" readonly/>
                          </div>
                        </div>

                        <div class="row mb-6">
                          <div class="col-sm-10 offset-sm-2">
                            <small class="text-muted">Rent is charged only for the actual days of stay until the vacating date.</small>
                          </div>
                        </div>


                        
                        <!--<div class="row mb-6 balance_amt_div" style="<?php if(!empty($last_paid_invoice->invoice_balance)){ echo "display:none"; } ?>">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Last Month’s Balance</label>
                          <div class="col-sm-10">
                             <input type="text" class="form-control balance_amt" name="last_month_balance" id="basic-default-name" value="<?php if(isset($last_paid_invoice->invoice_balance)){ echo $last_paid_invoice->invoice_balance; }?>" readonly/>
                          </div>
                        </div>--->


                        <div class="row mb-6 balance_amt_div" style="<?php echo (!empty($last_paid_invoice->invoice_balance) && $last_paid_invoice->invoice_balance!=0.00) ? '' : 'display:none'; ?>">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Last Month’s Balance</label>
                          <div class="col-sm-10">
                            <input type="text" class="form-control balance_amt" name="last_month_balance" id="basic-default-name" 
                              value="<?php echo !empty($last_paid_invoice->invoice_balance) ? $last_paid_invoice->invoice_balance : ''; ?>" readonly/>
                          </div>
                        </div>
                        


                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Total Amount</label>
                          <div class="col-sm-10">
                            <input type="text" class="form-control total_amount" name="total_amount" id="basic-default-name" value="<?php echo $total_rent_month; ?>" readonly/>
                            <!---->
                             <!-- Checkbox added here -->
                            <div class="form-check mt-2">
                              <input class="form-check-input" type="checkbox" value="3" id="fullyPaid" name="fully_paid" checked>
                              <label class="form-check-label" for="">
                                Fully Paid
                              </label>
                            </div>
                            <!---->
                          </div>
                        </div>

                        <!---->

                        <div class="row mb-6 paid_status_div" style="display:none;">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Paid Amount</label>
                          <div class="col-sm-10">
                             <input type="text" class="form-control paid_input_clz" name="paid_amount" id="basic-default-name" value="" />
                          </div>
                        </div>

                        <!---->


                        <input type="hidden" name="inmates_id" value="<?php echo $inmates->inmates_id; ?>">
                        
                        
                        <div class="row justify-content-end">
                          <div class="col-sm-10">
                            <button type="submit" class="btn btn-success">Update</button>
                            <a href="<?php echo base_url();?>Admin/Inmates/Print/<?php echo $inmates->inmates_id;?>" target="_blank" class="btn btn-primary" style="color:#fff;">Print Invoice</a>
                          </div>
                        </div>

                      </form>
                    </div>
                  </div>
                </div>
                <?php } ?>
                <!-- Basic with Icons -->

                <?php if (!empty($last_paid_invoice) && (float)$last_paid_invoice->invoice_balance > 0) { ?>
                <div class="col-12 mb-3">
                  <div class="card" style="border-left: 5px solid #ffab00; background: #fffcf5;">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                      <div>
                        <h6 class="mb-1 text-warning font-weight-bold" style="font-size: 15px;">
                          <i class="bx bx-error-circle me-1"></i> Pending Balance from Check-out Extension
                        </h6>
                        <p class="mb-0 text-muted" style="font-size: 13.5px;">
                          Check-out date for <strong><?= esc($inmates->inmates_name) ?></strong> (<?= esc($inmates->inmates_uid) ?>) is scheduled for <strong><?= !empty($inmates->inmates_check_out_date) && $inmates->inmates_check_out_date != '0000-00-00' ? date('d-M-Y', strtotime($inmates->inmates_check_out_date)) : '-' ?></strong>.
                          Additional rent has been calculated and updated on invoice <strong>#<?= $last_paid_invoice->invoice_id ?></strong>.
                        </p>
                        <div class="mt-2" style="font-size: 13px;">
                          <span class="badge bg-label-secondary me-2">Updated Rent: ₹<?= number_format((float)$last_paid_invoice->invoice_rent, 2) ?></span>
                          <span class="badge bg-label-secondary me-2">Total Amount: ₹<?= number_format((float)$last_paid_invoice->invoice_total, 2) ?></span>
                          <span class="badge bg-label-success me-2">Paid: ₹<?= number_format((float)$last_paid_invoice->invoice_paid_amount, 2) ?></span>
                          <span class="badge bg-label-warning text-dark font-weight-bold">Pending Balance: ₹<?= number_format((float)$last_paid_invoice->invoice_balance, 2) ?></span>
                        </div>
                      </div>
                      <div>
                        <button type="button" class="btn btn-warning partiall_paid_clz"
                          data-id="<?= $last_paid_invoice->invoice_id ?>"
                          data-total="<?= $last_paid_invoice->invoice_total ?>"
                          data-paid="<?= $last_paid_invoice->invoice_paid_amount ?>">
                          <i class="bx bx-credit-card me-1"></i> Pay Balance (₹<?= number_format((float)$last_paid_invoice->invoice_balance, 2) ?>)
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
                <?php } ?>

                 <!-- Basic Bootstrap Table -->
                 <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <h5 class="mb-0">View Payments</h5>
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="<?php echo base_url();?>Admin/Inmates/Print/<?php echo $inmates->inmates_id;?>" target="_blank" class="btn btn-primary btn-sm" style="color:#fff;">
                      <i class="bx bx-printer me-1"></i> Print Invoice
                    </a>
                  </div>
                </div>
                <div class="table-responsive text-nowrap">
                  <table class="table display" id="myTable">
                    <thead>
                      <tr>
                        <th>Payment Month</th>
                        <th>Paid Date</th>
                        <th>Total Amount</th>
                        <th>Paid Amount</th>
                        <th>Status</th> 
                        <th>Payment History</th>
                        <th>Action</th> 
                      </tr>
                    </thead>
                    <tbody class="table-border-bottom-0 payment_data">

                      <?php foreach($invoices as $invoice){ ?> 
                        
                      <tr>

                        <?php
                          $ciDay = (int)date('j', strtotime($inmates->inmates_check_in_date));
                          $ciMonthDate = date('Y-m-01', strtotime($inmates->inmates_check_in_date));
                          $nextMonthDate = date('Y-m-01', strtotime('first day of next month', strtotime($inmates->inmates_check_in_date)));
                          $tablePayMonthDisplay = date('M-Y', strtotime($invoice->invoice_payment_month));
                          if ($ciDay >= 21 && $invoice->invoice_payment_month == $nextMonthDate) {
                              $tablePayMonthDisplay = date('M-Y', strtotime($ciMonthDate)) . ' & ' . date('M-Y', strtotime($invoice->invoice_payment_month));
                          }
                        ?>
                        <td data-order="<?= $invoice->invoice_payment_month ?>">
                          <?= $tablePayMonthDisplay ?>
                        </td>
                       
                        <td><?php echo $invoice->invoice_paid_date;?></td>

                        <td><?php echo $invoice->invoice_total;?></td>

                        <td><?php echo $invoice->invoice_paid_amount;?></td>

                        <?php if($invoice->invoice_status == 1){ ?> 
                          <td><span class="btn btn-success">Fully Paid</span></td>
                        <?php } elseif($invoice->invoice_status == 2){ ?> 
                          <td>
                              <span class="btn btn-warning partiall_paid_clz" data-id="<?php echo $invoice->invoice_id;?>" data-total="<?php echo $invoice->invoice_total;?>" data-paid="<?php echo $invoice->invoice_paid_amount;?>">Partially Paid</span>
                              
                          </td>
                        <?php } elseif($invoice->invoice_status == 3){ ?> 
                          <td><span class="btn btn-info">Advance Paid</span></td>
                        <?php } ?>

                        <td><span class="btn history_btn history_clz" data-history="<?php echo $invoice->invoice_id; ?>">History</span></td>

                        <td>
                          <a href="<?= base_url('Admin/Inmates/Print/' . $inmates->inmates_id . '?invoice_id=' . $invoice->invoice_id) ?>" target="_blank" class="btn btn-sm btn-icon btn-outline-secondary p-1" title="Print Invoice">
                            <i class="icon-base bx bx-printer" style="font-size:17px;"></i>
                          </a>
                        </td>

                      </tr>

                      <?php } ?>
                      
                     
                      
                      
                    </tbody>
                  </table>
                </div>
              </div>
              <!--/ Basic Bootstrap Table -->


                   




                
              </div>
            </div>
            <!-- / Content -->

            

            <!-- Footer -->
            
            <?= $this->include('admin/includes/footer') ?>

            <!-- / Footer -->

            <!--partially paid modal start-->

            <div class="modal fade" id="partial_modal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-sm" role="document">
                <form method="post" action="<?php echo base_url();?>Admin/Inmates/History">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel2">Balance Amount</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body" style="padding-bottom: 2px;">
                    <div class="row">
                      <div class="col mb-6">
                        <label for="nameSmall" class="form-label">Amount</label>
                        <input type="text" id="" name="paid_amount" class="form-control amount_clz"/>
                        <input type="hidden" name="invoice_id" class="invoice_id">
                      </div>
                    </div>
                  </div>
                  <div class="modal-footer" style="justify-content: center;">
                    <button type="submit" class="btn btn-primary" style="justify-content: center;">Save changes</button>
                  </div>
                </div>
                </form>
              </div>
            </div>

            <!--partially paid modal end-->


            <!--history modal start-->

            <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog" role="document">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel1">Payment Details</h5>
                    <button
                      type="button"
                      class="btn-close"
                      data-bs-dismiss="modal"
                      aria-label="Close">
                    </button>
                  </div>
                  <div class="modal-body">

                    <table class="historyTable" style="width: 100%;">
                        <thead>
                          <tr>
                            <th>Payment Date</th>
                            <th>Amount</th>
                          </tr>
                        </thead>

                        <tbody class="history_data">
                          

                        </tbody>

                    </table>
                    
                  </div>
                  
                </div>
              </div>
            </div>

            <!--history modal end-->

            <!--update receipt confirmation modal start-->
            <div class="modal fade" id="updateReceiptConfirmModal" tabindex="-1" aria-labelledby="updateReceiptConfirmModalLabel" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content shadow-lg border-0">
                  <div class="modal-header border-bottom py-3">
                    <h5 class="modal-title d-flex align-items-center gap-2 mb-0" id="updateReceiptConfirmModalLabel">
                      <span class="badge bg-label-success p-2 rounded"><i class="bx bx-check-shield fs-4 text-success"></i></span>
                      <span class="fw-bold">Confirm Receipt Update</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body p-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-3 rounded bg-light border">
                      <div>
                        <div class="fw-bold text-dark" id="confirm_inmate_name"><?php echo esc($inmates->inmates_name); ?></div>
                        <small class="text-muted">
                          <span id="confirm_building_room"></span>
                        </small>
                      </div>
                      <span class="badge bg-label-primary" id="confirm_payment_month"></span>
                    </div>

                    <div class="table-responsive mb-3">
                      <table class="table table-sm table-bordered mb-0">
                        <tbody>
                          <tr>
                            <th class="bg-light text-muted fw-semibold" style="width: 48%;">Rent Per Month</th>
                            <td class="text-end fw-semibold" id="confirm_rent_amount"></td>
                          </tr>
                          <tr id="confirm_caution_row" style="display: none;">
                            <th class="bg-light text-muted fw-semibold">Caution Deposit</th>
                            <td class="text-end" id="confirm_caution_amount"></td>
                          </tr>
                          <tr id="confirm_admission_row" style="display: none;">
                            <th class="bg-light text-muted fw-semibold">Admission Fees</th>
                            <td class="text-end" id="confirm_admission_amount"></td>
                          </tr>
                          <tr id="confirm_prev_balance_row" style="display: none;">
                            <th class="bg-light text-muted fw-semibold">Last Month's Balance</th>
                            <td class="text-end text-warning fw-semibold" id="confirm_prev_balance_amount"></td>
                          </tr>
                          <tr>
                            <th class="bg-light text-dark fw-bold">Total Amount</th>
                            <td class="text-end fw-bold text-dark" id="confirm_total_amount"></td>
                          </tr>
                          <tr>
                            <th class="bg-light text-dark fw-bold">Paying Amount</th>
                            <td class="text-end fw-bold text-success" id="confirm_paid_amount"></td>
                          </tr>
                          <tr>
                            <th class="bg-light text-muted fw-semibold">Payment Status</th>
                            <td class="text-end" id="confirm_status_badge"></td>
                          </tr>
                          <tr id="confirm_outcome_amount_row" style="display: none;">
                            <th class="bg-light text-muted fw-semibold" id="confirm_outcome_amount_label"></th>
                            <td class="text-end fw-bold" id="confirm_outcome_amount_value"></td>
                          </tr>
                        </tbody>
                      </table>
                    </div>

                    <div class="alert alert-info d-flex align-items-start gap-2 mb-0 py-2.5 px-3" style="font-size: 13px;">
                      <i class="bx bx-info-circle fs-5 mt-0.5"></i>
                      <div>
                        <strong class="d-block mb-1">What will happen on confirm:</strong>
                        <ul class="mb-0 ps-3" id="confirm_what_happens_list"></ul>
                      </div>
                    </div>
                  </div>
                  <div class="modal-footer border-top py-3 d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="confirmUpdateReceiptBtn" class="btn btn-success fw-semibold">
                      <i class="bx bx-check me-1"></i> Confirm &amp; Update
                    </button>
                  </div>
                </div>
              </div>
            </div>
            <!--update receipt confirmation modal end-->

            <script>
              document.addEventListener("DOMContentLoaded", function(event) {
                 
    


                /*caution_deposit checked or unchecked*/

                $("#cautionCheck").on('change', function () {

                  var caution_deposit = parseFloat($('.caution_deposit').val()) || 0;

                  
                  var total_amount_raw = $('.total_amount').val().replace(/,/g, '');
                  var total_amount = parseFloat(total_amount_raw) || 0;

                  var current_amount;

                  if ($(this).is(':checked')) {
                      current_amount = total_amount + caution_deposit;
                  } else {
                      current_amount = total_amount - caution_deposit;
                  }

                  var formattedPrice = current_amount.toLocaleString("en-US", {
                      minimumFractionDigits: 2,
                      maximumFractionDigits: 2
                  });

                  $('.total_amount').val(formattedPrice);
                
                });

                /*end section*/



                /*admission fees is checked or unchecked*/

                $("#admissionFees").on('change', function () {

                  var admission_fees = parseFloat($('.admission_fee').val()) || 0;
                   
                  //console.log(admission_fees);
                  var total_amount_raw = $('.total_amount').val().replace(/,/g, '');
                  var total_amount = parseFloat(total_amount_raw) || 0;

                  var current_amount;

                  if ($(this).is(':checked')) {
                      
                      current_amount = total_amount + admission_fees;
                      
                  } else {
                      
                      current_amount = total_amount - admission_fees;
                      
                  }

                  
                  var formattedPrice = current_amount.toLocaleString("en-US", {
                      minimumFractionDigits: 2,
                      maximumFractionDigits: 2
                  });

                  $('.total_amount').val(formattedPrice);
                
                });

                /**/


                /*paid status section start*/

                $('#fullyPaid').on('change',function () {

                  if ($(this).is(':checked')) {
                      
                    $('.paid_status_div').hide();

                    $('.paid_input_clz').val('');
                      
                  }else{
                      
                    $('.paid_status_div').show();
                      
                  }

                });

                /**/


                /*partially paid status start*/

                //$('.partiall_paid_clz').on('click',function () {

                $('body').on('click', '.partiall_paid_clz', function () {

                  var invoice_id = $(this).data('id');

                  var total_amount = parseFloat($(this).data('total'));

                  var paid_amount = parseFloat($(this).data('paid'));

                  var balance     = total_amount -  paid_amount;

                  $('.amount_clz').val(balance);

                  $('.invoice_id').val(invoice_id);

                  $('#partial_modal').modal('show');


                });

                /*partially paid status end*/


                /*payment history start*/

                //$('.history_clz').on('click',function () {

                $('body').on('click','.history_clz',function () {


                  var invoice_id = $(this).data('history');

                  $.ajax({

                        url: "<?php echo base_url(); ?>Admin/Inmates/viewHistory",
                        type: "POST",
                        data: {ID :invoice_id, },
                        success: function(data) {

                          var data = JSON.parse(data);

                          if(data.status === true){

                            $('.history_data').html(data.history_html);

                            $('#historyModal').modal('show');

                          }else{

                            alertify.error("No History: One-Time Payment").delay(3).dismissOthers();
                          }


                        }
                  });

                 


                });

                /*payment history end*/


                

                /*add section*/
                $(document).ready(function () {
                  function parseAmount(val) {
                    var num = parseFloat(String(val || '').replace(/,/g, '').trim());
                    return isNaN(num) ? 0 : num;
                  }

                  function formatINR(val) {
                    return '₹' + Number(val || 0).toLocaleString('en-IN', {
                      minimumFractionDigits: 2,
                      maximumFractionDigits: 2
                    });
                  }

                  function buildUpdateSummary() {
                    var paymentMonth = $('.payment_month').val() || '-';
                    var building = $('.building_name_input').val() || '';
                    var room = $('.room_name_input').val() || '';
                    var rent = parseAmount($('.rent_per_day').val());
                    var totalAmount = parseAmount($('.total_amount').val());
                    var isFullyPaid = $('#fullyPaid').is(':checked');
                    var paidInputRaw = ($('.paid_input_clz').val() || '').trim();
                    var paidAmount = isFullyPaid ? totalAmount : parseAmount(paidInputRaw);

                    var hasCaution = $('.caution_div').is(':visible');
                    var cautionChecked = $('#cautionCheck').is(':checked');
                    var cautionAmount = parseAmount($('.caution_deposit').val());

                    var hasAdmission = $('.admission_fees').is(':visible');
                    var admissionChecked = $('#admissionFees').is(':checked');
                    var admissionAmount = parseAmount($('.admission_fee').val());

                    var hasPrevBalance = $('.balance_amt_div').is(':visible') && parseAmount($('.balance_amt').val()) > 0;
                    var prevBalance = hasPrevBalance ? parseAmount($('.balance_amt').val()) : 0;

                    $('#confirm_payment_month').text(paymentMonth);
                    $('#confirm_building_room').text([building, room].filter(Boolean).join(' • '));
                    $('#confirm_rent_amount').text(formatINR(rent));
                    $('#confirm_total_amount').text(formatINR(totalAmount));
                    $('#confirm_paid_amount').text(formatINR(paidAmount));

                    if (hasCaution) {
                      $('#confirm_caution_row').show();
                      $('#confirm_caution_amount').html(
                        cautionChecked
                          ? '<span class="text-dark fw-semibold">' + formatINR(cautionAmount) + '</span>'
                          : '<span class="badge bg-label-secondary">Skipped</span>'
                      );
                    } else {
                      $('#confirm_caution_row').hide();
                    }

                    if (hasAdmission) {
                      $('#confirm_admission_row').show();
                      $('#confirm_admission_amount').html(
                        admissionChecked
                          ? '<span class="text-dark fw-semibold">' + formatINR(admissionAmount) + '</span>'
                          : '<span class="badge bg-label-secondary">Skipped</span>'
                      );
                    } else {
                      $('#confirm_admission_row').hide();
                    }

                    if (hasPrevBalance) {
                      $('#confirm_prev_balance_row').show();
                      $('#confirm_prev_balance_amount').text(formatINR(prevBalance));
                    } else {
                      $('#confirm_prev_balance_row').hide();
                    }

                    var actions = [];
                    var diff = paidAmount - totalAmount;
                    if (Math.abs(diff) < 0.01) {
                      $('#confirm_status_badge').html('<span class="badge bg-success">Fully Paid</span>');
                      $('#confirm_outcome_amount_row').hide();
                      actions.push('A receipt/invoice for <strong>' + $('<div>').text(paymentMonth).html() + '</strong> will be recorded as <strong>Fully Paid</strong> (' + formatINR(paidAmount) + ').');
                      if (hasPrevBalance) {
                        actions.push('The previous pending balance of <strong>' + formatINR(prevBalance) + '</strong> will be marked as cleared.');
                      }
                    } else if (diff < 0) {
                      var remaining = totalAmount - paidAmount;
                      $('#confirm_status_badge').html('<span class="badge bg-warning text-dark">Partially Paid</span>');
                      $('#confirm_outcome_amount_row').show();
                      $('#confirm_outcome_amount_label').text('Remaining Balance');
                      $('#confirm_outcome_amount_value').attr('class', 'text-end fw-bold text-warning').text(formatINR(remaining));

                      if (hasPrevBalance && paidAmount <= prevBalance) {
                        actions.push('<strong>' + formatINR(paidAmount) + '</strong> will be applied to the previous pending balance, leaving <strong>' + formatINR(prevBalance - paidAmount) + '</strong> pending on the previous invoice.');
                      } else {
                        if (hasPrevBalance) {
                          actions.push('The previous pending balance of <strong>' + formatINR(prevBalance) + '</strong> will be cleared first.');
                        }
                        actions.push('A receipt/invoice for <strong>' + $('<div>').text(paymentMonth).html() + '</strong> will be recorded as <strong>Partially Paid</strong> with a remaining balance of <strong>' + formatINR(remaining) + '</strong>.');
                      }
                    } else {
                      var advance = paidAmount - totalAmount;
                      $('#confirm_status_badge').html('<span class="badge bg-info">Advance Paid</span>');
                      $('#confirm_outcome_amount_row').show();
                      $('#confirm_outcome_amount_label').text('Advance Amount');
                      $('#confirm_outcome_amount_value').attr('class', 'text-end fw-bold text-info').text(formatINR(advance));
                      if (hasPrevBalance) {
                        actions.push('The previous pending balance of <strong>' + formatINR(prevBalance) + '</strong> will be cleared.');
                      }
                      actions.push('A receipt/invoice for <strong>' + $('<div>').text(paymentMonth).html() + '</strong> will be recorded as <strong>Advance Paid</strong> with <strong>' + formatINR(advance) + '</strong> advance credit.');
                    }

                    if ((hasCaution && cautionChecked) || (hasAdmission && admissionChecked)) {
                      var extras = [];
                      if (hasCaution && cautionChecked) extras.push('Caution Deposit (' + formatINR(cautionAmount) + ')');
                      if (hasAdmission && admissionChecked) extras.push('Admission Fees (' + formatINR(admissionAmount) + ')');
                      actions.push(extras.join(' and ') + ' will be saved on the inmate profile.');
                    }

                    actions.push('The View Payments table will update immediately.');
                    $('#confirm_what_happens_list').html(actions.map(function (item) {
                      return '<li class="mb-1">' + item + '</li>';
                    }).join(''));
                  }

                  function submitReceiptForm() {
                    var $btn = $('#confirmUpdateReceiptBtn');
                    $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Updating...');

                    $.ajax({
                      url: "<?php echo base_url(); ?>Admin/Inmates/AddReceipt",
                      type: "POST",
                      data: $('#add_form').serialize(), // Use FormData only if you're uploading files
                      success: function(response) {
                        $btn.prop('disabled', false).html('<i class="bx bx-check me-1"></i> Confirm &amp; Update');
                        $('#updateReceiptConfirmModal').modal('hide');

                        console.log(response);

                        var data = JSON.parse(response);

                        if ($.fn.DataTable.isDataTable('#myTable')) {
                          $('#myTable').DataTable().destroy();
                        }

                        $('.payment_data').html(data.payment_data);

                        $('#myTable').DataTable({
                          "order": [[0, "desc"]]
                        });

                        alertify.success(data.msg).delay(3).dismissOthers();

                        $('.caution_div').hide();

                        $('.admission_fees').hide();

                        $('.paid_status_div').hide();

                        $('#fullyPaid').prop('checked', true);

                        $('.paid_input_clz').val('');
                        
                        if(data.payment === 1){
                         
                          $('.invoice_detail').hide();

                        }
                        else{
                         
                          $('.invoice_detail').show();

                          $('.payment_month').val(data.payment_month1);

                          if(data.effective_building_name){
                            $('.building_name_input').val(data.effective_building_name);
                          }

                          if(data.effective_room_name){
                            $('.room_name_input').val(data.effective_room_name);
                          }

                          $('.rent_per_day').val(data.rent_per_day);

                          $('.total_amount').val(data.monthly_rent);
                          
                          if(data.last_month_balance !=""){
                             
                            $('.balance_amt').val(data.last_month_balance);

                            $('.balance_amt_div').show();
                          }
                          else{
                            
                            $('.balance_amt').val();

                            $('.balance_amt_div').hide();

                          }

                        }
                      },
                      error: function() {
                        $btn.prop('disabled', false).html('<i class="bx bx-check me-1"></i> Confirm &amp; Update');
                        alertify.error('Failed to update receipt. Please try again.').delay(3).dismissOthers();
                      }
                    });
                  }

                  $('#confirmUpdateReceiptBtn').on('click', function () {
                    submitReceiptForm();
                  });

                  var form = $('#add_form');
                  form.validate({
                    rules: {
                    
                      required: 'required',
                    },
                    messages: {
                    
                      required: 'This field is required',
                    },
                    errorPlacement: function (error, element) {
                      error.insertAfter(element); // or leave empty to suppress
                    },
                    errorClass: "text-danger", 
                    submitHandler: function () {
                      if (!$('#fullyPaid').is(':checked')) {
                        var enteredPaid = parseAmount($('.paid_input_clz').val());
                        if (enteredPaid <= 0) {
                          alertify.error('Please enter a valid Paid Amount or check Fully Paid.').delay(3).dismissOthers();
                          $('.paid_input_clz').focus();
                          return false;
                        }
                      }
                      buildUpdateSummary();
                      $('#updateReceiptConfirmModal').modal('show');
                    }
                  });
                });

                /*end section*/

                /*sorted by start*/
                $('#myTable').DataTable({
                  "order": [[0, "desc"]] 
                });

                /*end*/

              });
            </script>

   
  </body>
</html>
