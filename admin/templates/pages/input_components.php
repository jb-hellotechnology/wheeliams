<?php if (!defined('PERCH_RUNWAY')) include($_SERVER['DOCUMENT_ROOT'].'/admin/runtime.php'); ?>
<?php

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

wheeliams_require_level('admin');
?>
<?php
perch_layout('header');
?>
<main class="full">
	<?php
	$componentData = component($_GET['id']);
	if($_GET['type']){
		if($_GET['id']){
			echo "<h1>".$componentData['partCode']."</h1>";
		}else{
			if($_GET['type']=='manufactured'){
				$title = 'Manufactured &amp; Purchased Components';
			}elseif($_GET['type']=='fasteners'){
				$title = 'Fasteners';
			}elseif($_GET['type']=='tube'){
				$title = 'Tubes';
			}else{
				$title = 'Raw Materials';
			}
			echo '<h1>'.$title.'</h1>';
		}
		if(!empty($_GET['dupcode'])){
			echo '<p class="alert error">That part number is already in use by <strong>'.htmlspecialchars($_GET['dupcode']).'</strong> &mdash; nothing was saved. Part numbers run as one sequence across all prefixes, so pick a free number or leave Part Number blank to use <strong>Auto</strong>.</p>';
		}
		if($_GET['delete'] && $_GET['id']){
			/* DELETE ITEM */

			wheeliams_form('component_delete.html');
		}else{
			
			if(!$_GET['edit']){
				/* TABLE OF ITEMS */
				wheeliams_component_table($_GET['type']);
			}else{
				echo '<div class="split">';
				echo '<div>';
			}
			
			/* ADD NEW ITEM OF TYPE */
			wheeliams_form('component_'.$_GET['type'].'.html');
			/* LIST ITEMS OF TYPE WITH EDIT/DELETE OPTIONS */
			if($_GET['edit']){
				/* FILES */
				$Components = new Wheeliams_Components();
				$component = $Components->find($_GET['id']);
				PerchSystem::set_var('partCode', $component->partCode());
				echo '</div>';
				echo '<div>';
				echo '<section class="">';
				echo '<header>';
				echo '<h2>Files</h2>';
				echo '</header>';
				echo '<article>';
				// Resolve the Drive folder type from the part code (A06→KIT, A02→COMPONENT)
				// rather than the page's tab, so A06 kits look in /KIT, not /COMPONENT.
				$driveType = wheeliams_drive_type_for($componentData['partCode'], $_GET['type']);
				if($driveType === 'KIT'){
					// A kit's documents belong on (and are managed from) its KIT BOM page,
					// not here — this entry is just the kit's component record.
					echo '<p>This is a kit. Manage its documents on the <a href="/boms/?type=products&edit=1&id='.(int)$_GET['id'].'">KIT BOM page</a>.</p>';
				}else{
					echo '<div id="product-files"></div>';
					$canEdit = wheeliams_can_order() ? 'true' : 'false';
					echo '<script>wheeliamsInitFileManager("product-files", '
						.json_encode($componentData['partCode']).', '.json_encode($driveType)
						.', { canEdit: '.$canEdit
						.', categories: '.json_encode(wheeliams_drive_categories($driveType)).' });</script>';
				}
				echo '</article>';
				echo '</section>';
				
				/* SUPPLIERS */
				wheeliams_component_supplier_table($_GET['id']);
				wheeliams_form('component_supplier_add.html');
				/* BOMS */
				wheeliams_component_material_table($_GET['id']);
				/* DUPLICATE */
				wheeliams_form('component_duplicate.html');
				echo '</div>';
				echo '</div>';
				echo '<div>';
				/* BOMS */
				wheeliams_component_bom_table($componentData['partCode']);
				/* UPDATE HISTORY HERE */
				wheeliams_component_changelog($_GET['type'],$_GET['id']);
			}else{
				
			}
			if($_GET['edit']){
				echo '<p><a href="/stock/?component='.(int)$_GET['id'].'" class="button manage-stock">Manage Stock</a></p>';
				echo '<p><a href="/components/?type='.$_GET['type'].'" class="button back">&larr; Back</a></p>';
			}
		}
	}elseif(!empty($_GET['supplier'])){
		/* SEARCH: components by supplier name */
		wheeliams_components_by_supplier_table((int)$_GET['supplier']);
	}else{
	?>
	<h1>Configure Components</h1>
	<div class="option-grid">
		<div class="option-card">
			<h2><a href="/components?type=manufactured">Manufactured &amp; Purchased</a></h2>
		</div>
		<div class="option-card">
			<h2><a href="/components?type=fasteners">Fasteners</a></h2>
		</div>
		<div class="option-card">
			<h2><a href="/components?type=raw-materials">Raw Materials</a></h2>
		</div>
		<div class="option-card">
			<h2><a href="/components?type=tube">Tubes</a></h2>
		</div>
	</div>
	<?php wheeliams_component_supplier_search(); ?>
	<?php
	}
	?>
</main>
<?php
perch_layout('footer');
?>