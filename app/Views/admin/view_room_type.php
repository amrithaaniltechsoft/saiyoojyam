<!doctype html>

<html
  lang="en"
  class="layout-menu-fixed layout-compact"
  data-assets-path="../assets/"
  data-template="vertical-menu-template-free">
  
  <!--header section start-->

   <?= $this->include('admin/includes/header')?>

  <!--header section end-->

  <!-- Select2 CSS & Bootstrap 5 Theme -->
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet"/>

  <style>
    /* Select2 Bootstrap 5 Styling */
    .select2-container--bootstrap-5 .select2-selection {
      min-height: 40px !important;
      border-radius: 8px !important;
      border: 1.5px solid #d9dee3 !important;
      font-size: 13.5px !important;
      background: #ffffff !important;
      transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
    }
    .select2-container--bootstrap-5 .select2-selection--single {
      height: 40px !important;
      display: flex !important;
      align-items: center !important;
    }
    .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
      line-height: 38px !important;
      padding-left: 12px !important;
      color: #495057 !important;
    }
    .select2-container--bootstrap-5.select2-container--focus .select2-selection {
      border-color: #696cff !important;
      box-shadow: 0 0 0 0.2rem rgba(105, 108, 255, 0.15) !important;
    }
    .select2-container--bootstrap-5 .select2-dropdown {
      border-radius: 8px !important;
      border-color: #d9dee3 !important;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15) !important;
      font-size: 13.5px !important;
      z-index: 9999 !important;
    }
    .select2-container--bootstrap-5 .select2-search--dropdown {
      display: block !important;
      padding: 8px !important;
      background: #f8f9fa;
      border-bottom: 1px solid #ebecef;
    }
    .select2-container--bootstrap-5 .select2-search--dropdown .select2-search__field {
      display: block !important;
      width: 100% !important;
      border-radius: 6px !important;
      border: 1px solid #ced4da !important;
      font-size: 13.5px !important;
      padding: 7px 12px !important;
      outline: none !important;
    }
    .select2-container--bootstrap-5 .select2-search--dropdown .select2-search__field:focus {
      border-color: #696cff !important;
      box-shadow: 0 0 0 0.2rem rgba(105, 108, 255, 0.15) !important;
    }
  </style>



       
          <!-- / Navbar -->

          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Content -->
            <div class="container-xxl flex-grow-1 container-p-y">
              <!-- Basic Bootstrap Table -->
              <div class="card">
                <h5 class="card-header">View Room Types</h5>
                <div class="card-body pb-2">
                  <form id="filter_form" method="GET" action="<?php echo base_url(); ?>Admin/RoomTypes">
                    <?php 
                      $selected_building  = !empty($selected_building) ? $selected_building : (!empty($_GET['building']) ? $_GET['building'] : '');
                      $selected_room_type = !empty($selected_room_type) ? $selected_room_type : (!empty($_GET['room_type']) ? $_GET['room_type'] : '');
                    ?>

                    <div class="row g-3 align-items-center justify-content-center mb-3">
                      <div class="col-md-4 col-lg-3">
                        <select id="building_filter" class="form-select select2-filter build_clz" name="building" data-placeholder="All Buildings">
                          <option value="">All Buildings</option>
                          <?php foreach($buildings as $build){ ?>
                            <option value="<?php echo $build->building_id; ?>" <?php if($selected_building == $build->building_id){echo "selected"; }?>><?php echo $build->building_name;?></option>
                          <?php } ?>
                        </select>
                      </div>

                      <div class="col-md-4 col-lg-3">
                        <select id="room_type_filter" class="form-select select2-filter room_clz" name="room_type" data-placeholder="All Room Types">
                          <option value="">All Room Types</option>
                          <?php if(!empty($rooms_types)){ foreach($rooms_types as $rt){ ?> 
                            <option value="<?php echo $rt->room_type_id; ?>" <?php if($selected_room_type == $rt->room_type_id){echo "selected";}?>><?php echo $rt->room_type_name;?></option>
                          <?php } } ?> 
                        </select>
                      </div>

                      <div class="col-auto">
                        <a href="<?php echo base_url(); ?>Admin/RoomTypes" class="btn btn-outline-secondary" title="Reset filter">
                          <i class="bx bx-reset me-1"></i> Reset
                        </a>
                      </div>
                    </div>
                  </form>
                </div>
                <div class="table-responsive text-nowrap">
                  <table class="table display" id="myTable">
                    <thead>
                      <tr>
                        <th>Sl no</th>
                        <th>Building</th>
                        <th>Room Type</th>
                        <th>Capacity</th>
                        <th>Action</th>
                      </tr>
                    </thead>
                    <tbody class="table-border-bottom-0">

                      <?php $i=1; foreach($pagedata as $page_data){?> 
                      <tr>
                        <td><?php echo $i; ?></td>
                        <?php foreach($buildings as $build){
                        if($build->building_id == $page_data->room_type_building_id){  
                        ?> 
                        <td><?php echo $build->building_name; ?></td>
                        <?php } } ?>
                        <td><?php echo $page_data->room_type_name;?></td>
                        <td><?php echo $page_data->room_type_capacity ?? 1;?></td>
                        
                        <td>
                          <a class="dropdown-item" href="<?php echo base_url();?>Admin/RoomTypes/Edit/<?php echo $page_data->room_type_id;?>"><i class="icon-base bx bx-edit-alt me-2"></i> </a>
                          <a class="dropdown-item" href="<?php echo base_url();?>Admin/RoomTypes/Delete/<?php echo $page_data->room_type_id; ?>"><i class="icon-base bx bx-trash me-2"></i> </a>
                        </td>
                        
                      </tr>

                      <?php $i++; } ?>
                      
                     
                      
                      
                    </tbody>
                  </table>
                </div>
              </div>
              <!--/ Basic Bootstrap Table -->

              
              

             

              

              
              

            <!-- Contextual Classes -->

              
              
            </div>
            <!-- / Content -->

            <!-- Footer section start-->
            
            <?= $this->include('admin/includes/footer') ?>

            <!--Footer section end-->

            <!-- Select2 JS -->
            <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

            <script>
              $(document).ready(function() {
                // Initialize Select2 with search enabled on filter dropdowns
                $('#building_filter').select2({
                  theme: 'bootstrap-5',
                  placeholder: 'All Buildings',
                  allowClear: true,
                  width: '100%',
                  minimumResultsForSearch: 0
                });

                $('#room_type_filter').select2({
                  theme: 'bootstrap-5',
                  placeholder: 'All Room Types',
                  allowClear: true,
                  width: '100%',
                  minimumResultsForSearch: 0
                });

                // When building changes: reset room type selection and submit filter form
                $('#building_filter').on('change', function() {
                  var buildId = $(this).val();

                  $.ajax({
                    url: "<?php echo base_url(); ?>Admin/Ajax/tariffRoomTypes",
                    type: "POST",
                    data: { ID: buildId, filter_mode: 1 },
                    success: function(data) {
                      try {
                        var res = JSON.parse(data);
                        $('#room_type_filter').html(res.rooms);
                      } catch (e) {}
                      $('#room_type_filter').val('');
                      $('#filter_form').submit();
                    },
                    error: function() {
                      $('#room_type_filter').val('');
                      $('#filter_form').submit();
                    }
                  });
                });

                // Auto-submit on room type change
                $('#room_type_filter').on('change', function() {
                  $('#filter_form').submit();
                });

                // Auto-focus search input field when Select2 dropdown opens
                $(document).on('select2:open', function() {
                  setTimeout(function() {
                    var searchInput = document.querySelector('.select2-container--open .select2-search__field');
                    if (searchInput) {
                      searchInput.focus();
                    }
                  }, 50);
                });
              });
            </script>
   
  </body>
</html>
