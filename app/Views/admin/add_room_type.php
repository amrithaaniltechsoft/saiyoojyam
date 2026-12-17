<!doctype html>

<html
  lang="en"
  class="layout-menu-fixed layout-compact"
  data-assets-path="../assets/"
  data-template="vertical-menu-template-free">
  
  <!--header section start-->

   <?= $this->include('admin/includes/header')?>

  <!--header section end-->

          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Content -->
            <div class="container-xxl flex-grow-1 container-p-y">
              <!-- Basic Layout & Basic with Icons -->
              <div class="row mb-6 gy-6">
                <!-- Basic Layout -->
                <div class="col-xxl">
                  <div class="card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <h5 class="mb-0">Add Room Type</h5>
                      <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="<?= base_url() ?>Admin/RoomTypes/DownloadSample" class="btn btn-outline-secondary btn-sm">
                          <i class="bx bx-download me-1"></i> Sample Template
                        </a>
                        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                          <i class="bx bx-spreadsheet me-1"></i> Import Excel / CSV
                        </button>
                      </div>
                    </div>
                    <div class="card-body">
                      <form id="add_form">

                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Building</label>
                          <div class="col-sm-10">
                            <select id="defaultSelect" name="room_type_building_id" class="form-select" required>
                              <option value="" selected disabled>Select Building</option>
                              <?php foreach($building as $build){?> 
                              <option value="<?php echo $build->building_id;?>"><?php echo $build->building_name;?></option>
                              <?php } ?>
                              
                              
                              
                             
                            </select>
                          </div>
                        </div>
                        

                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-name">Room Type</label>
                          <div class="col-sm-10">
                              <input type="text" class="form-control" name="room_type_name" id="basic-default-name" placeholder="e.g.,Tower 1, 3 share room" required>
                          </div>
                        </div>

                        <div class="row mb-6">
                          <label class="col-sm-2 col-form-label" for="basic-default-capacity">Capacity</label>
                          <div class="col-sm-10">
                              <input type="number" class="form-control" name="room_type_capacity" id="basic-default-capacity" placeholder="e.g., 3" min="1" required>
                          </div>
                        </div>

                       


                        
                        <div class="row justify-content-end">
                          <div class="col-sm-10">
                            <button type="submit" class="btn btn-primary">Add</button>
                          </div>
                        </div>
                      </form>
                    </div>
                  </div>
                </div>
                <!-- Basic with Icons -->
                
              </div>
            </div>
            <!-- / Content -->

            <!-- Footer -->
            
            <?= $this->include('admin/includes/footer') ?>

            <!-- / Footer -->

            <!-- Excel Import Modal -->
            <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
              <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title" id="importExcelModalLabel">
                      <i class="bx bx-spreadsheet text-success me-1"></i> Import Room Types from Excel / CSV
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <form id="excel_import_form" enctype="multipart/form-data">
                    <div class="modal-body">
                      <div class="alert alert-info mb-3" role="alert">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                          <div>
                            <strong>Instructions:</strong>
                            <ul class="mb-0 mt-1 ps-3 small">
                              <li>Upload an <code>.xlsx</code>, <code>.xls</code>, or <code>.csv</code> file.</li>
                              <li>Expected columns: <strong>Building Name *</strong>, <strong>Room Type Name *</strong>, <strong>Capacity</strong>.</li>
                              <li>Duplicate Room Types within the same Building are automatically skipped.</li>
                              <li>If Capacity is blank, it will be inferred from the Room Type Name (e.g., <em>2 Share</em> &rarr; 2, <em>Single</em> &rarr; 1).</li>
                            </ul>
                          </div>
                          <a href="<?= base_url() ?>Admin/RoomTypes/DownloadSample" class="btn btn-sm btn-outline-primary">
                            <i class="bx bx-download me-1"></i> Download Sample
                          </a>
                        </div>
                      </div>

                      <div class="mb-3">
                        <label for="excel_file_input" class="form-label">Select Excel / CSV File <span class="text-danger">*</span></label>
                        <input class="form-control" type="file" id="excel_file_input" name="excel_file" accept=".xlsx,.xls,.csv" required />
                      </div>

                      <div id="import_result_box" class="d-none">
                        <div id="import_alert" class="alert mb-2"></div>
                        <div id="import_badges" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <div class="border rounded p-2 bg-light" style="max-height: 220px; overflow-y: auto;">
                          <ul id="import_logs_list" class="list-unstyled mb-0 small"></ul>
                        </div>
                      </div>
                    </div>
                    <div class="modal-footer">
                      <a href="<?= base_url() ?>Admin/RoomTypes" id="view_imported_btn" class="btn btn-outline-primary d-none">
                        <i class="bx bx-list-ul me-1"></i> View Room Types
                      </a>
                      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                      <button type="submit" id="import_submit_btn" class="btn btn-success">
                        <i class="bx bx-upload me-1"></i> Upload &amp; Import
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            </div>

            <script>
              document.addEventListener("DOMContentLoaded", function(event) {
                 
    
              /*add section*/  
              
              $(document).ready(function () {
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
                  submitHandler: function (currentForm) {
                    var btn = $(currentForm).find('button[type="submit"]');
                    btn.prop('disabled', true);
                    $.ajax({
                      url: "<?php echo base_url(); ?>Admin/RoomTypes/Add",
                      type: "POST",
                      data: $(currentForm).serialize(), // Use FormData only if you're uploading files
                      success: function(response) {

                        var data = JSON.parse(response);

                        if(data.status == "true"){

                          alertify.success(data.msg).delay(3).dismissOthers();

                          form[0].reset(); // Reset the form

                        }else{

                          alertify.error(data.msg).delay(3).dismissOthers();

                        }

                        btn.prop('disabled', false);

                      }
                    });
                  }
                });
              });

             /*end section*/

              /* excel import section */
              function escapeHtml(text) {
                return $('<div>').text(text || '').html();
              }

              $('#importExcelModal').on('show.bs.modal', function () {
                $('#excel_import_form')[0].reset();
                $('#import_result_box').addClass('d-none');
                $('#view_imported_btn').addClass('d-none');
                $('#import_logs_list').empty();
                $('#import_badges').empty();
              });

              $('#excel_import_form').on('submit', function (e) {
                e.preventDefault();

                var fileInput = $('#excel_file_input')[0];
                if (!fileInput.files || !fileInput.files.length) {
                  alertify.error('Please select an Excel or CSV file.').delay(3).dismissOthers();
                  return;
                }

                var formData = new FormData(this);
                var $submitBtn = $('#import_submit_btn');
                var origHtml = $submitBtn.html();
                $submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Importing...');

                $.ajax({
                  url: "<?= base_url() ?>Admin/RoomTypes/Import",
                  type: "POST",
                  data: formData,
                  processData: false,
                  contentType: false,
                  dataType: "json",
                  success: function (res) {
                    $('#import_result_box').removeClass('d-none');
                    var alertClass = res.status === 'success' ? 'alert-success' : (res.status === 'warning' ? 'alert-warning' : 'alert-danger');
                    $('#import_alert')
                      .removeClass('alert-success alert-warning alert-danger')
                      .addClass(alertClass)
                      .text(res.message || 'Import completed.');

                    var importedCount = parseInt(res.imported_count || 0, 10);
                    var skippedCount = parseInt(res.skipped_count || 0, 10);
                    $('#import_badges').html(
                      '<span class="badge bg-success">Imported: ' + importedCount + '</span>' +
                      '<span class="badge bg-warning text-dark">Skipped: ' + skippedCount + '</span>'
                    );

                    var $logsList = $('#import_logs_list').empty();
                    if (Array.isArray(res.logs) && res.logs.length) {
                      res.logs.forEach(function (item) {
                        var icon = item.status === 'success'
                          ? '<span class="text-success fw-semibold">[Imported]</span>'
                          : (item.status === 'skipped'
                            ? '<span class="text-warning fw-semibold">[Skipped]</span>'
                            : '<span class="text-danger fw-semibold">[Error]</span>');
                        $logsList.append('<li class="mb-1">Row ' + escapeHtml(String(item.row)) + ': ' + icon + ' ' + escapeHtml(item.message) + '</li>');
                      });
                    } else {
                      $logsList.append('<li class="text-muted">No row details returned.</li>');
                    }

                    if (importedCount > 0) {
                      $('#view_imported_btn').removeClass('d-none');
                      alertify.success(res.message || 'Room types imported.').delay(4).dismissOthers();
                    } else if (res.status === 'warning') {
                      alertify.warning(res.message || 'No new room types imported.').delay(4).dismissOthers();
                    } else {
                      alertify.error(res.message || 'Import failed.').delay(4).dismissOthers();
                    }
                  },
                  error: function (xhr) {
                    var errMsg = 'An error occurred during import.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                      errMsg = xhr.responseJSON.message;
                    }
                    $('#import_result_box').removeClass('d-none');
                    $('#import_alert')
                      .removeClass('alert-success alert-warning alert-danger')
                      .addClass('alert-danger')
                      .text(errMsg);
                    $('#import_badges').empty();
                    $('#import_logs_list').empty();
                    alertify.error(errMsg).delay(4).dismissOthers();
                  },
                  complete: function () {
                    $submitBtn.prop('disabled', false).html(origHtml);
                  }
                });
              });
              /* end excel import section */

       
            });
            </script>

   
  </body>
</html>
