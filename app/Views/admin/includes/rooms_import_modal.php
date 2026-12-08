<!-- Import Rooms Excel Modal -->
<div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg border-0">
      <div class="modal-header border-bottom py-3">
        <h5 class="modal-title d-flex align-items-center gap-2" id="importExcelModalLabel">
          <span class="badge bg-label-success p-2 rounded"><i class="bx bx-file fs-4 text-success"></i></span>
          <span class="fw-bold">Import Rooms via Excel / CSV</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form id="excel_import_form" enctype="multipart/form-data">
        <div class="modal-body p-4">
          <!-- Guide alert -->
          <div class="alert alert-primary d-flex align-items-start gap-2 py-3 px-3 mb-4 rounded-3" style="font-size:12.5px;">
            <i class="bx bx-info-circle fs-5 mt-0.5 text-primary"></i>
            <div class="flex-grow-1">
              <strong>Required Columns in Excel / CSV:</strong>
              <div class="mt-1">
                Your spreadsheet needs these <strong>3 columns</strong>:
                <div class="mt-1 d-flex flex-wrap gap-1">
                  <span class="badge bg-white text-primary border">1. Building Name</span>
                  <span class="badge bg-white text-primary border">2. Room Type Name</span>
                  <span class="badge bg-white text-primary border">3. Room Name</span>
                </div>
                <small class="text-muted d-block mt-1.5" style="font-size:11px;">
                  Missing Buildings &amp; Room Types are automatically created if they don't exist yet (no duplicates). Optional <strong>Capacity</strong> column is also supported.
                </small>
              </div>
              <div class="mt-2.5">
                <a href="<?php echo base_url('Admin/Rooms/DownloadSample'); ?>" class="btn btn-sm btn-primary py-1 px-3 text-white fw-semibold">
                  <i class="bx bx-download me-1"></i> Download 3-Column Sample Template (.xlsx)
                </a>
              </div>
            </div>
          </div>

          <!-- File upload field -->
          <div class="mb-3">
            <label class="form-label fw-bold text-dark mb-1">Select Excel / CSV File <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="file" class="form-control" id="excel_file_input" name="excel_file" accept=".xlsx,.xls,.csv" required>
            </div>
            <small class="text-muted mt-1 d-block" style="font-size:11.5px;">Supported formats: .xlsx (Excel), .xls, or .csv (Max 10MB)</small>
          </div>

          <!-- Duplicate Protection Notice -->
          <div class="p-2.5 bg-light rounded border mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-success p-1.5 rounded-circle"><i class="bx bx-check-shield fs-5 text-white"></i></span>
            <div>
              <strong class="d-block text-dark" style="font-size:12.5px;">Strict Duplicate Protection Enabled</strong>
              <small class="text-muted d-block" style="font-size:11px;">Repeated room names within the Excel file or already existing in the database are automatically skipped.</small>
            </div>
          </div>

          <!-- Live Result Box (hidden initially) -->
          <div id="import_result_box" class="d-none mt-3">
            <div id="import_alert" class="alert py-2.5 px-3 mb-2 rounded-2"></div>
            <div class="d-flex align-items-center justify-content-between mb-1.5 px-1">
              <span class="fw-bold text-dark" style="font-size:12px;">Import Details Log:</span>
              <span id="import_badges" class="d-flex gap-1.5"></span>
            </div>
            <div id="import_details_wrap" class="border rounded p-2.5 bg-white" style="max-height: 220px; overflow-y: auto; font-size: 12px;">
              <ul id="import_logs_list" class="list-unstyled mb-0 space-y-1"></ul>
            </div>
          </div>
        </div>

        <div class="modal-footer border-top p-3 bg-light d-flex justify-content-between">
          <div>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <?php if (!empty($is_rooms_list_page)): ?>
              <button type="button" id="btn_refresh_rooms" class="btn btn-primary d-none ms-2" onclick="window.location.reload();">
                <i class="bx bx-refresh me-1"></i> Refresh Rooms
              </button>
            <?php else: ?>
              <a href="<?php echo base_url('Admin/Rooms'); ?>" id="btn_goto_rooms" class="btn btn-primary d-none ms-2">
                <i class="bx bx-list-ul me-1"></i> View Rooms
              </a>
            <?php endif; ?>
          </div>
          <button type="submit" id="btn_submit_import" class="btn btn-success fw-bold px-4">
            <i class="bx bx-upload me-1"></i> Upload &amp; Import
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.addEventListener("DOMContentLoaded", function () {
    $(document).ready(function () {
      $('#excel_import_form').on('submit', function (e) {
        e.preventDefault();

        var fileInput = $('#excel_file_input')[0];
        if (!fileInput || !fileInput.files.length) {
          alertify.error('Please select an Excel or CSV file.').delay(3).dismissOthers();
          return;
        }

        var $btn = $('#btn_submit_import');
        var origText = $btn.html();
        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Importing...');

        $('#import_result_box').addClass('d-none');
        $('#import_logs_list').empty();
        $('#import_badges').empty();

        var formData = new FormData(this);

        $.ajax({
          url: '<?php echo base_url("Admin/Rooms/Import"); ?>',
          type: 'POST',
          data: formData,
          processData: false,
          contentType: false,
          dataType: 'json',
          success: function (res) {
            $btn.prop('disabled', false).html(origText);
            $('#import_result_box').removeClass('d-none');

            var alertClz = res.status ? 'alert-success' : 'alert-danger';
            var alertIcon = res.status ? 'bx-check-circle' : 'bx-error-circle';
            $('#import_alert')
              .attr('class', 'alert py-2.5 px-3 mb-2 rounded-2 ' + alertClz)
              .html('<div class="d-flex align-items-center gap-2"><i class="bx ' + alertIcon + ' fs-5"></i><span>' + (res.message || 'Import completed.') + '</span></div>');

            var badgesHtml = '';
            if (res.imported_count !== undefined) {
              badgesHtml += '<span class="badge bg-success">' + res.imported_count + ' Imported</span> ';
            }
            if (res.skipped_count !== undefined) {
              badgesHtml += '<span class="badge bg-warning text-dark">' + res.skipped_count + ' Skipped</span> ';
            }
            $('#import_badges').html(badgesHtml);

            if (res.logs && res.logs.length > 0) {
              $.each(res.logs, function (idx, item) {
                var icon = item.status === 'success'
                  ? '<i class="bx bx-check text-success me-1"></i>'
                  : '<i class="bx bx-info-circle text-warning me-1"></i>';
                var textClass = item.status === 'success' ? 'text-success' : 'text-muted';
                $('#import_logs_list').append(
                  $('<li>')
                    .addClass('py-1 border-bottom ' + textClass)
                    .html(icon)
                    .append(document.createTextNode(item.message))
                );
              });
            }

            if (res.imported_count > 0) {
              $('#btn_goto_rooms, #btn_refresh_rooms').removeClass('d-none');
              alertify.success(res.message).delay(4).dismissOthers();
            } else {
              alertify.warning(res.message || 'No new rooms imported.').delay(4).dismissOthers();
            }
          },
          error: function (xhr) {
            $btn.prop('disabled', false).html(origText);
            $('#import_result_box').removeClass('d-none');
            var errMsg = 'Server error processing import. Please try again.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
              errMsg = xhr.responseJSON.message;
            } else if (xhr.responseText) {
              try {
                var parsed = JSON.parse(xhr.responseText);
                if (parsed && parsed.message) errMsg = parsed.message;
              } catch (e) {}
            }
            $('#import_alert')
              .attr('class', 'alert alert-danger py-2.5 px-3 mb-2 rounded-2')
              .html('<div class="d-flex align-items-center gap-2"><i class="bx bx-error-circle fs-5"></i><span>' + errMsg + '</span></div>');
            alertify.error(errMsg).delay(4).dismissOthers();
          }
        });
      });
    });
  });
</script>
