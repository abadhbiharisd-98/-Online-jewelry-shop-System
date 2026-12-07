<?php
include('admin/db_connect.php');
require_once('database/importer.php');
ensure_jewelry_schema_initialized($conn);
?>
<div class="col-lg-12">
  <div class="row">
    <div class="col-md-3">
      <div class="card card-outline card-primary">
        <div class="card-header">
            <h3 class="card-title">Categories</h3>

            <div class="card-tools">
             <!--  <button type="button" class="btn btn-tool" data-card-widget="card-refresh" data-source="widgets.html" data-source-selector="#card-refresh-content">
                <i class="fas fa-sync-alt"></i>
              </button> -->
              <button type="button" class="btn btn-tool" data-card-widget="collapse">
                    <i class="fas fa-minus"></i>
                  </button>
            </div>
            <!-- /.card-tools -->
          </div>
        <div class="card-body">
          <ul class="list-group">
            <?php 
            $cname = array();
            $category = db_safe_query($conn, "SELECT * FROM categories order by name asc");
            if($category && $category instanceof mysqli_result):
            while($row = $category->fetch_assoc()):
              $cname[$row['id']] =  ucwords($row['name']);
            ?>
              <li class="list-group-item">
                <div class="icheck-primary d-inline">
                  <input type="checkbox" id="chk<?php echo $row['id'] ?>" class="cat-filter" value="<?php echo $row['id'] ?>">
                  <label for="chk<?php echo $row['id'] ?>"><small><?php echo ucwords($row['name']) ?></small></label>
                </div>
              </li>
          <?php endwhile; ?>
          <?php else: ?>
              <li class="list-group-item text-muted"><small>No categories available yet.</small></li>
          <?php endif; ?>
          </ul>
        </div>
      </div>
    </div>
    <div class="col-md-9 border-left">
      <div class="container-fluid">
        <div class="col-md-12">

          <div class="input-group">
              <input type="search" id="filter" class="form-control form-control-lg" placeholder="Type your keywords here">
              <div class="input-group-append">
                  <button type="button" id="search" class="btn btn-lg btn-default">
                      <i class="fa fa-search"></i>
                  </button>
              </div>
          </div>
          <div class="row">
              <?php
                $products = db_safe_query($conn, "SELECT * FROM products order by rand()");
                if(!$conn || !($conn instanceof mysqli)):
              ?>
                <div class="col-12 mt-3">
                  <div class="alert alert-danger">
                    <strong>Database connection pending:</strong> <?php echo htmlspecialchars($dbInstance->getLastError() ?: 'Could not connect to MySQL.'); ?>
                    <br><small>Host: <code><?php echo htmlspecialchars($dbInstance->getHost()); ?></code> | Port: <code><?php echo (int)$dbInstance->getPort(); ?></code> | DB: <code><?php echo htmlspecialchars($dbInstance->getDatabase()); ?></code></small>
                    <div class="mt-2"><a href="db_setup.php" class="btn btn-sm btn-primary">Open DB Setup &amp; Diagnostics</a></div>
                  </div>
                </div>
              <?php
                elseif(!$products || !($products instanceof mysqli_result)):
              ?>
                <div class="col-12 mt-3">
                  <div class="alert alert-warning">
                    <strong>Database setup pending:</strong> Tables are not initialized yet.
                    <a href="db_setup.php" class="btn btn-sm btn-primary ml-2">Run 1-Click DB Setup</a>
                  </div>
                </div>
              <?php
                elseif($products->num_rows == 0):
              ?>
                <div class="col-12 mt-3">
                  <div class="alert alert-info">No products found yet.</div>
                </div>
              <?php
                else:
                while($row = $products->fetch_assoc()):
                  $img = array();
                  if(isset($row['item_code']) && !empty($row['item_code'])):
                              if(is_dir('assets/uploads/products/'.$row['item_code'])):
                                  $_fs = scandir('assets/uploads/products/'.$row['item_code']);
                                foreach($_fs as $k => $v):
                                    if(is_file('assets/uploads/products/'.$row['item_code'].'/'.$v) && !in_array($v,array('.','..'))):
                                      $img[] = 'assets/uploads/products/'.$row['item_code'].'/'.$v;
                            endif;
                          endforeach;
                        endif;
                  endif;
                  $trans = get_html_translation_table(HTML_ENTITIES,ENT_QUOTES);
                    unset($trans["\""], $trans["<"], $trans[">"], $trans["<h2"]);
                    $desc = strtr(html_entity_decode($row['description']),$trans);
                    $desc=str_replace(array("<li>","</li>"), array("",", "), $desc);
              ?>
              <a class="prod-item text-dark" href="./index.php?page=view_product&c=<?php echo $row['item_code'] ?>" target="_blank" data-cat = '<?php echo $row['category_id'] ?>'>
                <div class="card my-1 mx-1 solid " style="width: 12rem;">
                  <div class="card-img-top item-img d-flex justify-content-center align-items-center">
                    <img class="card-img-top" src="<?php echo isset($img[0]) ? $img[0] : '' ?>" alt="Product Image">
                  </div>
                  <div class="card-body border-top border-info">
                    <h6 class="card-title"><?php echo $row['name'] ?></h6><br>
                    <p class="mb-2 text-muted"><small><?php echo isset($cname[$row['category_id']]) ? $cname[$row['category_id']] : '' ?></small></p>
                    <p class="card-text truncate"><?php echo strip_tags($desc) ?></p>
                    <p class="text-info"><b>PHP <?php echo number_format($row['price'],2) ?></b></p>
                  </div>
                </div>
                <span class="d-flex bg-info">
                  
                </span>
              </a>
            <?php endwhile; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<style>
  .item-img{
    height: 13rem;
    overflow:hidden;
  }

</style>
<script>
  $('.prod-item').hover(function(){
    $(this).find('.card').addClass('border border-info')
  })
  $('.prod-item').mouseleave(function(){
    $(this).find('.card').removeClass('border border-info')
  })
  $('.cat-filter').change(function(){
    _search()
  })
  function _search(){
    var _f = $('#filter').val()
        _f = _f.toLowerCase();
    $('.prod-item').each(function(){
        var txt = $(this).text().toLowerCase()
        if(txt.includes(_f) == true){
          if($('.cat-filter:checked').length > 0){
            if($('.cat-filter[value="'+$(this).attr('data-cat')+'"]').prop('checked') == true){
              $(this).toggle(true)
            }else{
              $(this).toggle(false)

            }
          }else{
            $(this).toggle(true)
          }

        }else{
            $(this).toggle(false)

        }
    })
  }
  $('#search').click(function(){
    _search()
  })
  $('#filter').on('keypress',function(e){
    if(e.which ==13){
    _search()
     return false; 
    }
  })
  $('#filter').on('search', function () {
      _search()
  });
</script>