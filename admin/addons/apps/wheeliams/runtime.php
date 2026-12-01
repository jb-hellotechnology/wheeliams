<?php


	// ini_set('display_errors', 1);
	// ini_set('display_startup_errors', 1);
	// error_reporting(E_ALL);

	// Canonical Drive file areas (shared with the standalone Drive endpoints).
	require_once __DIR__ . '/../../../../drive_categories.php';

	include('Wheeliams.class.php');
	include('Wheeliamss.class.php');
	include('Wheeliams.staffmember.class.php');
	include('Wheeliams.staffmembers.class.php');
	include('Wheeliams.staffmember.holiday.class.php');
	include('Wheeliams.staffmember.holidays.class.php');
	include('Wheeliams.staffmember.time.class.php');
	include('Wheeliams.staffmember.times.class.php');
	include('Wheeliams.staffmember.break.class.php');
	include('Wheeliams.staffmember.breaks.class.php');
	
	include('Wheeliams.settings.input.class.php');
	include('Wheeliams.settings.inputs.class.php');
	include('Wheeliams.settings.changelog.class.php');
	include('Wheeliams.settings.changelogs.class.php');
	
	include('Wheeliams.component.class.php');
	include('Wheeliams.components.class.php');
	include('Wheeliams.components.changelog.class.php');
	include('Wheeliams.components.changelogs.class.php');
	
	include('Wheeliams.supplier.class.php');
	include('Wheeliams.suppliers.class.php');
	include('Wheeliams.suppliers.changelog.class.php');
	include('Wheeliams.suppliers.changelogs.class.php');
	
	include('Wheeliams.bom.class.php');
	include('Wheeliams.boms.class.php');

	include('Wheeliams.stock.class.php');
	include('Wheeliams.stock.item.class.php');

	include('Wheeliams.analysis.class.php');
	include('Wheeliams.analysis.item.class.php');

	include('Wheeliams.emailtemplates.class.php');
	include('Wheeliams.emailtemplate.item.class.php');

	include('Wheeliams.purchaseorders.class.php');
	include('Wheeliams.purchaseorder.item.class.php');

	// FORM HANDLERS
	
	/* Escape a select-option LABEL so a comma in it doesn't split the options list
	   and a pipe doesn't break the Perch "label|value" delimiter. Without this, a
	   component whose description contains a comma (e.g. "(MODELS ONLY, NO DRAWING)")
	   truncated the BOM picker, so not all components appeared. */
	function wheeliams_opt_label($label){
		return str_replace(array(',', '|', '"'), array('__COMMA__', '/', '\\"'), (string)$label);
	}

	/*
	 * The parameter code for a tube, from its spec data (keys: material[=raw material
	 * componentID], is_rolled, seam_orientation, bend1_*, bend2_*, length). Material
	 * section+size (not grade/length) + STRAIGHT/ROLL profile. Rolled codes omit the
	 * length (it's set per BOM line). Shared by the tube component save and the
	 * "add manual tube" flow so both produce identical codes.
	 */
	function wheeliams_tube_partcode($data){
		// A tube references a Raw Material component directly; [RAWMAT] = that
		// material's part code. Length is part of the code for BOTH shapes now.
		//   STRAIGHT: [RAWMAT]-STRAIGHT-L[LENGTH]
		//   ROLLED:   [RAWMAT]-ROLL-L[LENGTH]-S[SEAM]-[A..-R..-D..]( -[A..-R..-D..])
		// The two-bend shapes add the second bend group.
		$rawMat = '';
		if(!empty($data['raw_material'])){
			$Components = new Wheeliams_Components();
			$rc = $Components->component((int)$data['raw_material']);
			$rawMat = $rc['partCode'] ?? '';
		}
		$rawMat = strtoupper(trim((string)$rawMat));
		$len    = $data['length'] ?? '';

		// Shape drives the code; fall back to the legacy is_rolled flag.
		$shape = $data['shape'] ?? (($data['is_rolled'] ?? '') === 'ROLLED' ? 'ONE_BEND' : 'STRAIGHT');

		if($shape === 'STRAIGHT'){
			$pc = $rawMat.'-STRAIGHT-L'.$len;
		}else{
			$seam  = strtoupper($data['seam_orientation'] ?? '') ?: 'ANY';
			$bend1 = 'A'.($data['bend1_angle'] ?? '').'-R'.($data['bend1_radius'] ?? '').'-D'.($data['bend1_distance'] ?? '');
			$pc    = $rawMat.'-ROLL-L'.$len.'-S'.$seam.'-['.$bend1.']';
			if(strpos($shape, 'TWO_BENDS') === 0){
				$bend2 = 'A'.($data['bend2_angle'] ?? '').'-R'.($data['bend2_radius'] ?? '').'-D'.($data['bend2_distance'] ?? '');
				$pc   .= '-['.$bend2.']';
			}
		}
		return strtoupper($pc);
	}

	/* Human-readable tube shape label (new shape field, legacy is_rolled fallback). */
	function wheeliams_tube_shape_label($dyn){
		$map = array(
			'STRAIGHT'           => 'Straight',
			'ONE_BEND'           => 'One Bend',
			'TWO_BENDS_SAME'     => 'Two Bends - Same Hand',
			'TWO_BENDS_OPPOSITE' => 'Two Bends - Opposite Hand',
		);
		$shape = $dyn['shape'] ?? '';
		if($shape !== '' && isset($map[$shape])) return $map[$shape];
		$ir = $dyn['is_rolled'] ?? '';
		if($ir === 'ROLLED')   return 'Rolled';
		if($ir === 'STRAIGHT') return 'Straight';
		return $shape ?: $ir;
	}

	/* Shape diagram image path for a tube (empty string if none resolvable). */
	function wheeliams_tube_shape_image($dyn){
		$map = array(
			'STRAIGHT'           => 'straight.jpg',
			'ONE_BEND'           => 'one-bend.jpg',
			'TWO_BENDS_SAME'     => 'two-bends-same-hand.jpg',
			'TWO_BENDS_OPPOSITE' => 'two-bends-opposite-hand.jpg',
		);
		$shape = $dyn['shape'] ?? '';
		$file  = $map[$shape] ?? '';
		if($file === ''){ // legacy fallback
			$ir = $dyn['is_rolled'] ?? '';
			if($ir === 'STRAIGHT') $file = 'straight.jpg';
			elseif($ir === 'ROLLED') $file = 'one-bend.jpg';
		}
		return $file === '' ? '' : '/admin/addons/apps/wheeliams/assets/tubes/'.$file;
	}

	function wheeliams_form($template, $return=false)
	{
		$API  = new PerchAPI(1.0, 'wheeliams');
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		$WheeliamsSettingsInput = new Wheeliams_Settings_Inputs($API);
		$WheeliamsComponents = new Wheeliams_Components($API);
		$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
		$WheeliamsBoms = new Wheeliams_Boms($API);
		
		$Template = $API->get('Template');
		$Template->set(PerchUtil::file_path('wheeliams/forms/'.$template), 'forms');
		
		$Session = PerchMembers_Session::fetch();
			
		$data['memberID'] = $Session->get('memberID');
		
		if($template == 'staff_profile_form.html'){
			$data = $WheeliamsStaff->staff($_GET['id']);
		}
		if(substr($template,0,9)=='settings_'){
			$data = $WheeliamsSettingsInput->setting($_GET['id']);
			$dynamicFields = '<dl>';
			$dynamicFields .= '<dt>Type</dt><dd>'.$_GET['type'].'</dd>';
			foreach(json_decode($data['dynamicFields'],true) AS $key=>$value){
				if(is_array($value)){
					$data[$key] = $value;
				}else{
					$data[$key] = $value;
				}
				if($data[$key]){
					$dynamicFields .= '<dt>'.$key.'</dt><dd>'.$value.'</dd>';
				}
			}
			$dynamicFields .= '</dl>';
			$data['dynamicFields'] = $dynamicFields;
			$data['type'] = $_GET['type'];
			$data['cancel_link'] = "/settings/input-parameters/?type=".$_GET['type'];
		}
		if(substr($template,0,10)=='component_'){
			$data = $WheeliamsComponents->component($_GET['id']);
			$dynamicFields = '<dl>';
			$dynamicFields .= '<dt>Type</dt><dd>'.$_GET['type'].'</dd>';
			foreach(json_decode($data['dynamicFields'],true) AS $key=>$value){
				if(is_array($value)){
					$data[$key] = $value;
				}else{
					$data[$key] = $value;
				}
				if($data[$key]){
					$dynamicFields .= '<dt>'.$key.'</dt><dd>'.$value.'</dd>';
				}
			}
			$dynamicFields .= '</dl>';
			
			$data['dynamicFields'] = $dynamicFields;

			// Pre-fill the editable Part Number from the current code (manufactured),
			// so staff can see/adjust it; blank on a new part means auto-assign.
			if(($_GET['type'] ?? '') === 'manufactured' && !empty($data['partCode'])
				&& preg_match('/^.*?-(\d+)-/', $data['partCode'], $pm)){
				$data['part_number'] = $pm[1];
			}
			
			$data['deletable'] = false;
			// check for us in BOMs
			$boms = $WheeliamsBoms->byPartCode($_GET['id']);
			if(!$boms){
				$data['deletable'] = true;
			}else{
				$data['usedInBoms'] = '<ul>';
				foreach($boms as $bom){
					$componentData = $WheeliamsComponents->component($bom['id']);
					$bomData = $WheeliamsBoms->bom($bom['id']);
					$data['usedInBoms'] .= '<li><a href="/boms/?type='.$bomData[0]['type'].'&edit=1&id='.$bom['id'].'">'.$componentData['partCode'].'</a></li>';
				}
				$data['usedInBoms'] .= '</ul>';
			}
			
			$data['values-component_type'] = $WheeliamsSettingsInput->setting_values('component-type-list', 'code', 'description');
			
			$data['values-part_no_prefix'] = $WheeliamsSettingsInput->setting_values('part-no-prefix', 'prefix', 'description');
			$data['values-part_issue_code'] = $WheeliamsSettingsInput->setting_values('part-issue-code', 'code', '');
			$data['values-part_status_code'] = $WheeliamsSettingsInput->setting_values('part-status-code', 'code', '');
			$data['values-product_group_description'] = $WheeliamsSettingsInput->setting_values('product-group-description', 'description', '');
			$data['values-vehicle'] = $WheeliamsSettingsInput->setting_values('vehicle-list', 'description', '');
			// Keep any vehicles already stored on this component selectable even if
			// they've since been renamed/removed from the vehicle list — otherwise they
			// show in the list row but can't be shown selected in the dropdown (and
			// would be silently dropped on the next save).
			if(!empty($data['vehicle']) && is_array($data['vehicle'])){
				$vehExisting = array_map('trim', explode(',', $data['values-vehicle']));
				foreach($data['vehicle'] as $veh){
					$veh = trim((string)$veh);
					if($veh !== '' && !in_array($veh, $vehExisting, true)){
						$data['values-vehicle'] .= ($data['values-vehicle'] !== '' ? ',' : '').$veh;
						$vehExisting[] = $veh;
					}
				}
			}
			$data['values-process_type'] = $WheeliamsSettingsInput->setting_values('process-type', 'process_type', '');
			$data['values-generic_material'] = $WheeliamsSettingsInput->setting_values('generic-material', 'material', '');
			$data['values-unit_of_measure'] = $WheeliamsSettingsInput->setting_values('uom', 'unit', '');
			
			$data['values-fastener_type'] = $WheeliamsSettingsInput->setting_values('fastener-type', 'fastener', '');
			$data['values-head_type'] = $WheeliamsSettingsInput->setting_values('head-type', 'description', '');

			$data['values-fastener_material'] = $WheeliamsSettingsInput->setting_values('fastener-material', 'material', '');
			$data['values-fastener_finish'] = $WheeliamsSettingsInput->setting_values('fastener-finish', 'finish', '');
			$data['values-thread_size'] = $WheeliamsSettingsInput->setting_values('thread-size', 'size', 'standard');

			$data['values-fastener_grade'] = $WheeliamsSettingsInput->setting_values('fastener-grade', 'grade', '');

			// Tube component dropdowns: descriptions + a single Raw Material reference
			// (the tube is made from a raw material; its code uses the material's code).
			$data['values-tube_description'] = $WheeliamsSettingsInput->setting_values('tube-description', 'description', '');
			$data['values-tube_raw_material'] = ',';
			foreach($WheeliamsComponents->existing('raw-materials') as $rm){
				$data['values-tube_raw_material'] .= wheeliams_opt_label($rm['partCode']).'|'.$rm['perch3_wheeliams_componentID'].',';
			}
			$data['values-tube_raw_material'] = rtrim($data['values-tube_raw_material'], ',');

			$data['values-members'] = $WheeliamsSettingsInput->members_list();
			
			$data['type'] = $_GET['type'];
			if($_GET['type']=='manufactured'){
				$data['type_title'] = 'Manufactured & Purchased Components';
			}else{
				$data['type_title'] = ucwords($_GET['type']);
			}
			
			$data['cancel_link'] = "/components/?type=".$_GET['type'];

			// "Return to kit" after editing a standard tube — only accept a safe
			// internal path (no scheme / protocol-relative), to avoid open redirects.
			$ret = $_GET['return'] ?? '';
			if($ret !== '' && $ret[0] === '/' && strpos($ret, '//') !== 0 && strpos($ret, ':') === false){
				$data['return_url'] = $ret;
			}
		}
		if($template == 'supplier.html'){
			$data = $WheeliamsSuppliers->supplier($_GET['id']);
			foreach(json_decode($data['dynamicFields'],true) AS $key=>$value){
				$data[$key] = $value;
			}
			// Contact Type options for the primary-contact dropdown (same list the
			// Contacts section uses).
			$data['contact_types'] = "Please Select|,".$WheeliamsSettingsInput->setting_values('contact-types', 'contact-type', '');
		}
		if($template == 'component_supplier_add.html'){
			$data = $WheeliamsSuppliers->existing();
			// Don't offer suppliers already assigned to this component.
			$assigned = array();
			foreach($WheeliamsComponents->componentSuppliers($_GET['id']) as $cs){
				$assigned[(int)$cs['wheeliams_supplierID']] = true;
			}
			$suppliers = "Please Select";
			foreach($data AS $supplier){
				if(isset($assigned[(int)$supplier['wheeliams_supplierID']])) continue;
				$suppliers .= ",".$supplier['name']."|".$supplier['wheeliams_supplierID'];
			}
			$data['suppliers'] = $suppliers;
			$data['type'] = $_GET['type'];
			$data['id'] = $_GET['id'];
		}
		if(substr($template,0,4)=='bom_'){
			$data['values-type'] = $_GET['type'];
			$data['itemID'] = $_GET['id'];
			
			$materials = $WheeliamsComponents->existing('raw-materials');
			$data['values-materials'] = ',';
			foreach($materials as $material){
				$json = json_decode($material['dynamicFields'], true);
				$data['values-materials'] .= wheeliams_opt_label($material['partCode'].' ('.($json['unit_of_measure'] ?? '').')').'|'.$material['perch3_wheeliams_componentID'].',';
			}
			$data['values-materials'] = substr($data['values-materials'], 0, -1);

			$fasteners = $WheeliamsComponents->existing('fasteners');
			$data['values-fasteners'] = ',';
			foreach($fasteners as $fastener){
				$data['values-fasteners'] .= wheeliams_opt_label($fastener['partCode']).'|'.$fastener['perch3_wheeliams_componentID'].',';
			}
			$data['values-fasteners'] = substr($data['values-fasteners'], 0, -1);

			$components = $WheeliamsComponents->existing('manufactured');
			$data['values-components'] = ',';
			foreach($components as $component){
				$componentJson = json_decode($component['dynamicFields'], true);
				$data['values-components'] .= wheeliams_opt_label($component['partCode'].' ('.($componentJson['part_description'] ?? '').')').'|'.$component['perch3_wheeliams_componentID'].',';
			}
			$data['values-components'] = substr($data['values-components'], 0, -1);

			$tubes = $WheeliamsComponents->existing('tube');
			$data['values-tubes'] = ',';
			foreach($tubes as $tube){
				$tubeJson = json_decode($tube['dynamicFields'], true) ?: array();
				$data['values-tubes'] .= wheeliams_opt_label($tube['partCode'].' ('.($tubeJson['tube_description'] ?? '').')').'|'.$tube['perch3_wheeliams_componentID'].',';
			}
			$data['values-tubes'] = substr($data['values-tubes'], 0, -1);

			// For the "add manual tube" form: tube descriptions + material (= Generic Material grade).
			$data['values-tube_description'] = $WheeliamsSettingsInput->setting_values('tube-description', 'description', '');
			$data['values-tube_material']    = $WheeliamsSettingsInput->setting_values('generic-material', 'material', '');
			
			$data['type'] = $_GET['type'];
			
		}
		if($template == 'supplier_contact_add.html' || $template == 'supplier_contact_edit.html' ){
			$types = $WheeliamsSettingsInput->setting_values('contact-types', 'contact-type', '');
			if($_GET['edit']==1 AND !empty($_GET['contact'])){
				$data = $WheeliamsSuppliers->contact($_GET['contact']);
				$data['wheeliams_supplierID'] = $_GET['supplier'];
			}else{
				$data['wheeliams_supplierID'] = $_GET['id'];
			}
			$data['contact_types'] = "Please Select|,".$types;
			
		}
		if($template == 'supplier_contact_delete.html'){
			$contact = $WheeliamsSuppliers->contact($_GET['contact']);
			$data = $contact;
			$data['supplierID'] = $_GET['supplier'];
		}
		if($template == 'bom_edit_row.html' || $template == 'bom_delete_row.html'){
			$data = $WheeliamsBoms->bomComponent($_GET['component']);
			$componentData = $WheeliamsComponents->component($data['partCode']);
			$jsonData = json_decode($componentData['dynamicFields'], true);
			$component = $WheeliamsComponents->component($_GET['id']);
			$partData = $WheeliamsComponents->byPartCode($component['partCode']);
			$data['bomName'] = $component['partCode'];
			$data['uom'] = $jsonData['unit_of_measure'];
			$data['bom'] = $_GET['id'];
			$data['type'] = $_GET['type'];
			$data['partDescription'] = $jsonData['part_description'];
			$data['partCode'] = $componentData['partCode'];
		}
		if($template == 'bom_notes.html'){
			$data = $WheeliamsBoms->notes($_GET['type'],$_GET['id']);
			$data['bomID'] = $_GET['id'];
			$data['type'] = $_GET['type'];
		}
		if($template == 'stock_manage.html'){
			$componentID = $_GET['component'] ?? null;
			if($componentID){
				$Stock = new Wheeliams_Stock($API);
				$component = $WheeliamsComponents->component($componentID);
				$dyn = json_decode($component['dynamicFields'], true) ?: array();
				$data['component']           = $componentID;
				$data['partCode']            = $component['partCode'];
				$data['component_edit_url']  = wheeliams_part_edit_url($componentID, $component['type']);
				$data['part_description']    = $dyn['part_description'] ?? '';
				$data['unit_of_measure']     = $dyn['unit_of_measure'] ?? '';
				$data['maximum_stock_level'] = $dyn['maximum_stock_level'] ?? '';
				$data['reorder_quantity']    = $dyn['reorder_quantity'] ?? '';
				$data['current_level']       = wheeliams_num($Stock->level($componentID));
				$rec = $Stock->record($componentID);
				$data['stock_location_1']    = $rec['stock_location_1'] ?? '';
				$data['stock_location_2']    = $rec['stock_location_2'] ?? '';
				$data['stock_location_3']    = $rec['stock_location_3'] ?? '';
				$data['adjust']              = '0';
			}
		}
		if($template == 'email_template.html'){
			if(!empty($_GET['id'])){
				$Templates = new Wheeliams_Email_Templates($API);
				$t = $Templates->get($_GET['id']);
				if($t){
					$data = array_merge($data, $t);
					$data['id'] = $_GET['id'];
				}
			}
		}
		if($template == 'staff_access.html'){
			$staffID = $_GET['id'] ?? null;
			if($staffID){
				$staff = $WheeliamsStaff->staff($staffID);
				$data['staffID']      = $staffID;
				$data['memberID']     = $staff['memberID'];
				$data['name']         = $staff['name'];
				$data['access_level'] = wheeliams_member_access_tag($staff['memberID']) ?: 'none';
			}
		}


		$html = $Template->render($data);
		$html = $Template->apply_runtime_post_processing($html, $data);
		
		if ($return) return $html;
		echo $html;
		
	}
	
	function wheeliams_form_handler($SubmittedForm) {
		if($SubmittedForm->validate()) {
			switch($SubmittedForm->formID) {
				case 'holiday_request':
					if($SubmittedForm->data['end']<$SubmittedForm->data['start']) {
						$SubmittedForm->throw_error('end');
					}else{
						$Holidays = new Wheeliams_Staff_Member_Holidays($API);
						$WheeliamsStaff = new Wheeliams_Staff_Members($API);
						$Session = PerchMembers_Session::fetch();
						$staff = $WheeliamsStaff->byMemberID($Session->get('memberID'));
						$Holidays->request_holiday($SubmittedForm, $staff['wheeliams_staffID']);
					}
				break;
				
				case 'staff_profile':
					$WheeliamsStaff = new Wheeliams_Staff_Members($API);
					$staff = $WheeliamsStaff->find($SubmittedForm->data['wheeliams_staffID']);
					$staff->update($SubmittedForm->data);
				break;
				
				case 'input_settings':
					$WheeliamsStaff = new Wheeliams_Staff_Members($API);
					$WheeliamsSettingsInput = new Wheeliams_Settings_Inputs($API);
					$WheeliamsChangelog = new Wheeliams_Settings_Changelogs($API);
					$Session = PerchMembers_Session::fetch();
					$data = $SubmittedForm->data;
					
					// Pull out the fixed columns
					$id   = $_GET['id'] ?? null;
					$type = $data['type'] ?? null;
					
					// Fields to convert to uppercase
					$uppercaseFields = ['prefix', 'description', 'code'];
					
					// Apply uppercase conversion to specified fields
					foreach ($uppercaseFields as $field) {
						if (isset($data[$field])) {
							$data[$field] = strtoupper($data[$field]);
						}
					}

					
					// Everything else goes into dynamicFields
					$excluded = ['wheeliams_settings_inputID', 'type'];
					$dynamicFields = array_diff_key($data, array_flip($excluded));
					
					// Build the record to save
					$record = [
						'type'            => $type,
						'userID' 		  => $Session->get('memberID'),
						'dynamicFields'   => json_encode($dynamicFields)
					];

					if ($id) {
						$setting = $WheeliamsSettingsInput->find($id);
						
						// Capture old values before update
						$oldValues = $setting->dynamicFields();
						
						$setting->update($record);
						
						// Log the change
						$WheeliamsChangelog->create([
							'settingID' => $id,
							'type'      => $type,
							'action'    => 'update',
							'oldValues' => $oldValues,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					} else {
						$result = $WheeliamsSettingsInput->create($record);

						// Log the creation
						$WheeliamsChangelog->create([
							'settingID' => $result->perch3_wheeliams_settings_inputID(),
							'type'      => $type,
							'action'    => 'create',
							'oldValues' => null,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					}
				break;
				
				case 'delete_input_setting':
					$WheeliamsSettingsInput = new Wheeliams_Settings_Inputs($API);

					$result = $WheeliamsSettingsInput->find($_GET['id']);
					$result->delete();
				break;
				
				case 'component':
					$WheeliamsStaff = new Wheeliams_Staff_Members($API);
					$WheeliamsComponents = new Wheeliams_Components($API);
					$WheeliamsChangelog = new Wheeliams_Components_Changelogs($API);
					$Session = PerchMembers_Session::fetch();
					$data = $SubmittedForm->data;
					
					// Pull out the fixed columns
					$id   = $_GET['id'] ?? null;
					$type = $data['type'] ?? null;
					
					// Everything else goes into dynamicFields ('part_number' is a UI helper
					// for setting the code number — it is not stored on its own).
					$excluded = ['wheeliams_settings_inputID', 'type', 'return_url', 'part_number'];
					$dynamicFields = array_diff_key($data, array_flip($excluded));

					if($type=='manufactured'){
						$number = str_pad($id, 4, "0", STR_PAD_LEFT);
						$partCode = strtoupper($data['part_no_prefix'].$data['component_type'].'-'.$number.'-'.$data['part_issue_code']);
					}elseif($type=='fasteners'){
						
						$partCode = '';
						
						$has_length = !empty($data['length'])    && empty($data['no_length']);
						$has_head   = !empty($data['head_type']) && empty($data['no_head']);
						
						$partCode  = $data['thread_size'];
						$partCode .= $has_length ? 'x'.$data['length'] : '';
						$partCode .= '-';
						$partCode .= $has_head ? $data['head_type'].' ' : '';
						$partCode .= $data['fastener_type'];
						$partCode .= '-'.$data['fastener_grade'];
						$partCode .= '-'.$data['fastener_finish'];
						
					}elseif($type=='raw-materials'){
						// Historically the grade was taken as the text after the first
						// hyphen (e.g. "MILD STEEL-S235" → "S235"). A generic material
						// WITHOUT a hyphen (e.g. "E220 (ERW1) BSEN10305" or
						// 'ASTM S/S PIPE 2" SCHED.80S') left $materials[1] undefined, so
						// the material dropped out of the code entirely — fall back to the
						// whole value so the code always concatenates its material.
						$gm    = (string)($data['generic-material'] ?? '');
						$parts = explode('-', $gm, 2);
						$generic_material = (isset($parts[1]) && trim($parts[1]) !== '') ? $parts[1] : $gm;
						$partCode = strtoupper($data['section'].'-'.$data['size'].'-'.$generic_material.'-'.$data['stock-length']);
					}elseif($type=='tube'){
						$partCode = wheeliams_tube_partcode($data);
					}

					// Build the record to save
					$record = [
						'type'            => $type,
						'userID' 		  => $Session->get('memberID'),
						'dynamicFields'   => json_encode($dynamicFields),
						'partCode'		  => $partCode
					];
				
					if ($id) {
						$component = $WheeliamsComponents->find($id);

						// Capture old values before update
						$oldValues = $component->dynamicFields();

						// A manufactured part's NUMBER is its identity and must never be
						// re-derived from the DB row id on edit — that rewrote imported codes
						// like A06-0419-C to A06-<rowid>-C. Keep the existing number; still let
						// prefix / component-type / issue-code edits flow through. Any middle
						// segment (a legacy LH/RH hand suffix, e.g. A02-0044-LH-C) must also be
						// preserved — rebuilding as prefix-number-issue silently collapsed
						// A02-0044-LH-C and A02-0044-RH-C to the same A02-0044-C.
						if ($type == 'manufactured') {
							$existing = $WheeliamsComponents->component($id);
							$code     = $existing['partCode'] ?? '';
							// Structure: <PREFIX+TYPE>-<NUMBER>-[<HAND>-]<ISSUE>
							if ($code !== '' && preg_match('/^.*?-(\d+)-(.*)$/', $code, $m)) {
								$curNumber = $m[1];
								$tailParts = explode('-', $m[2]); // e.g. ["C"] or ["LH","C"]
								array_pop($tailParts);            // drop the old issue code (may be edited)
								$mid       = $tailParts ? implode('-', $tailParts).'-' : ''; // "LH-" / "RH-" / ""
								// The number can be changed via the Part Number field; blank keeps it.
								$manual = trim((string)($data['part_number'] ?? ''));
								$useManualNum  = ($manual !== '' && ctype_digit($manual));
								$number        = $useManualNum ? str_pad($manual, 4, '0', STR_PAD_LEFT) : $curNumber;
								$numberChanged = $useManualNum && ((int)$number !== (int)$curNumber);
								$newCode = strtoupper($data['part_no_prefix'].$data['component_type'].'-'.$number.'-'.$mid.$data['part_issue_code']);
								if($numberChanged){
									// Moving to a new number: it must be free across all prefixes.
									$conflict = wheeliams_part_number_conflict($number, (int)$id);
									if($conflict){
										PerchUtil::redirect('/components/?type=manufactured&edit=1&id='.(int)$id.'&dupcode='.rawurlencode($conflict));
									}
								}elseif($newCode !== $code && $WheeliamsComponents->byPartCode($newCode)){
									// Same number, but prefix/issue edit landed on an existing code.
									PerchUtil::redirect('/components/?type=manufactured&edit=1&id='.(int)$id.'&dupcode='.rawurlencode($newCode));
								}
								$record['partCode'] = $newCode;
							} else {
								unset($record['partCode']); // can't parse a number — leave the stored code untouched
							}
						}

						$component->update($record);
						
						// Log the change
						$WheeliamsChangelog->create([
							'componentID' => $id,
							'type'      => $type,
							'action'    => 'update',
							'oldValues' => $oldValues,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					} else {
						// Manufactured parts can take a MANUAL number (to match the client's
						// own numbering) or be auto-assigned the next in the series. Work the
						// code out first so a duplicate manual number is rejected before we
						// create anything.
						$manualNumber = ($type==='manufactured') ? trim((string)($data['part_number'] ?? '')) : '';
						$useManual    = ($manualNumber !== '' && ctype_digit($manualNumber));
						if($useManual){
							$num = str_pad($manualNumber, 4, '0', STR_PAD_LEFT);
							// The number must be free across ALL prefixes (global sequence).
							$conflict = wheeliams_part_number_conflict($num);
							if($conflict){
								PerchUtil::redirect('/components/?type=manufactured&dupcode='.rawurlencode($conflict));
							}
							$record['partCode'] = strtoupper($data['part_no_prefix'].$data['component_type'].'-'.$num.'-'.$data['part_issue_code']);
						}

						$result = $WheeliamsComponents->create($record);
						$component = $WheeliamsComponents->find($result->perch3_wheeliams_componentID());

						if($type==='manufactured' && !$useManual){
							// No manual number — assign the next in the series (continues from
							// the highest existing number).
							$number = wheeliams_consume_part_number($data['part_no_prefix'], $data['component_type']);
							$partCode = strtoupper($data['part_no_prefix'].$data['component_type'].'-'.$number.'-'.$data['part_issue_code']);
							$component->update(['partCode' => $partCode]);
						}
						
						// Log the creation
						$WheeliamsChangelog->create([
							'componentID' => $result->perch3_wheeliams_componentID(),
							'type'      => $type,
							'action'    => 'create',
							'oldValues' => null,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					}
				break;
				
				case 'delete_component':
					$WheeliamsComponents = new Wheeliams_Components($API);
				
					$result = $WheeliamsComponents->find($_GET['id']);
					$result->delete();
				break;
				
				case 'duplicate_component':
					$WheeliamsComponents = new Wheeliams_Components($API);

					$db = PerchDB::fetch();
					$row = $db->get_row('SELECT * FROM perch3_wheeliams_components
										 WHERE perch3_wheeliams_componentID='.(int)$_GET['id']);

					if ($row) {
						unset($row['perch3_wheeliams_componentID'], $row['timestamp']);
						// A duplicated manufactured part gets its OWN new base number from the
						// per-series counter — never a copy of the source's part number.
						if (($row['type'] ?? '') === 'manufactured') {
							$dyn = json_decode($row['dynamicFields'], true) ?: array();
							if (!empty($dyn['part_no_prefix']) && isset($dyn['component_type'])) {
								$number = wheeliams_consume_part_number($dyn['part_no_prefix'], $dyn['component_type']);
								$row['partCode'] = strtoupper($dyn['part_no_prefix'].$dyn['component_type'].'-'.$number.'-'.($dyn['part_issue_code'] ?? ''));
							}
						}
						$newID = $db->insert('perch3_wheeliams_components', $row);
						PerchUtil::redirect('/components/?type='.urlencode($_GET['type']).'&edit=1&id='.$newID);
					}
				break;
	
				case 'register':
				// submission came from <perch:form id="register" app="company_app"></perch:form>
				break;
				
				case 'supplier':
					$WheeliamsStaff = new Wheeliams_Staff_Members($API);
					$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
					$WheeliamsChangelog = new Wheeliams_Suppliers_Changelogs($API);
					$Session = PerchMembers_Session::fetch();
					$data = $SubmittedForm->data;
					
					// Pull out the fixed columns
					$id   = $_GET['id'] ?? null;
					$name = $data['name'] ?? null;
					
					// Everything else goes into dynamicFields
					$excluded = ['wheeliams_supplierID', 'name'];
					$dynamicFields = array_diff_key($data, array_flip($excluded));
					
					// Build the record to save
					$record = [
						'name'            => $name,
						'dynamicFields'   => json_encode($dynamicFields)
					];
					
					if ($id) {
						$supplier = $WheeliamsSuppliers->find($id);
						
						// Capture old values before update
						$oldValues = $supplier->dynamicFields();
						
						$supplier->update($record);
						
						// Log the change
						$WheeliamsChangelog->create([
							'supplierID' => $id,
							'action'    => 'update',
							'oldValues' => $oldValues,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					} else {
						$result = $WheeliamsSuppliers->create($record);
						
						//Log the creation
						$WheeliamsChangelog->create([
							'supplierID' => $result->wheeliams_supplierID(),
							'action'    => 'create',
							'oldValues' => null,
							'newValues' => json_encode($dynamicFields),
							'userID'    => $Session->get('memberID'),
							'timestamp' => date('Y-m-d H:i:s'),
						]);
					}
					// Land back on the Supplier List (with the add-new form) after
					// any save, rather than leaving the detail fields on screen.
					PerchUtil::redirect('/settings/suppliers/');
				break;

				case 'delete_supplier':
					$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
				
					$result = $WheeliamsSuppliers->find($_GET['id']);
					$result->delete();
				break;
				
				case 'supplier_contact_add':
					$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
					$WheeliamsSuppliers->assignContact($_GET['id'],$SubmittedForm->data);
				break;
				
				case 'supplier_contact_edit':
					$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
					$WheeliamsSuppliers->updateContact($_GET['id'],$SubmittedForm->data);
				break;
				
				case 'supplier_contact_delete':
					$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
					$WheeliamsSuppliers->deleteContact($_GET['contact']);
				break;
				
				case 'component_supplier_add':
					$WheeliamsComponents = new Wheeliams_Components($API);
					$WheeliamsComponents->assignSupplier($_GET['id'],$SubmittedForm->data['wheeliams_supplierID']);
				break;

				case 'job_notes':
					// Any logged-in staff member may record notes against a job.
					$Session = PerchMembers_Session::fetch();
					$jobID   = (int)($SubmittedForm->data['jobID'] ?? 0);
					if($jobID){
						wheeliams_job_note_save($jobID, $SubmittedForm->data['notes'] ?? '', $Session->get('memberID'));
					}
				break;

				case 'workshop_notes':
					// Workshop production notes against a BOM (kit/component).
					$Session = PerchMembers_Session::fetch();
					$wbomID  = (int)($SubmittedForm->data['bomID'] ?? 0);
					if($wbomID){
						wheeliams_workshop_note_save($wbomID, $SubmittedForm->data['notes'] ?? '', $Session->get('memberID'));
					}
					PerchUtil::redirect($_SERVER['REQUEST_URI']);
				break;
				
				case 'component_supplier_price':
					$WheeliamsComponents = new Wheeliams_Components($API);
					$supID = $SubmittedForm->data['wheeliams_supplierID'];
					$newPr = $SubmittedForm->data['price'] ?? '';
					$note  = trim((string)($SubmittedForm->data['cost_note'] ?? ''));
					// Normalise the chosen cost date (defaults to today).
					$costDateIn = $SubmittedForm->data['cost_date'] ?? null;
					$costDate   = ($costDateIn && strtotime($costDateIn)) ? date('Y-m-d', strtotime($costDateIn)) : date('Y-m-d');
					// Most recent recorded point for this supplier (price + date).
					$existing = $WheeliamsComponents->componentPrices($_GET['id'], $supID);
					$lastPr   = $existing ? $existing[0]['price'] : null;
					$lastDate = $existing ? (!empty($existing[0]['cost_date']) ? $existing[0]['cost_date'] : substr($existing[0]['timestamp'],0,10)) : null;
					// Record a price point on Update when the price changed, the cost
					// date differs from the last record, or a note was entered — so an
					// unchanged quote can still be stamped against today's date, and
					// editing just the part code / UOM doesn't add a duplicate row.
					if($newPr !== '' && ($lastPr === null || (float)$newPr != (float)$lastPr || $costDate != $lastDate || $note !== '')){
						$WheeliamsComponents->componentPrice($_GET['id'], $supID, $newPr, $costDate, $note);
					}
					$WheeliamsComponents->setSupplierDetails($_GET['id'], $supID, $SubmittedForm->data['supplier_part_code'] ?? '', $SubmittedForm->data['supplier_uom'] ?? '', $SubmittedForm->data['supplier_link'] ?? '');
					// The price form is rendered once per supplier; clear these POST values so they
					// don't repopulate (and overwrite) the other suppliers' fields on re-render.
					unset($_POST['price'], $_POST['cost_date'], $_POST['cost_note'], $_POST['supplier_part_code'], $_POST['supplier_uom'], $_POST['supplier_link']);
				break;

				case 'price_edit':
					// Correct a single recorded price point (cost + date).
					$WheeliamsComponents = new Wheeliams_Components($API);
					$priceID = (int)($SubmittedForm->data['wheeliams_components_suppliers_priceID'] ?? 0);
					if($priceID && ($SubmittedForm->data['price'] ?? '') !== ''){
						$WheeliamsComponents->updatePrice($priceID, $SubmittedForm->data['price'], $SubmittedForm->data['cost_date'] ?? null);
					}
					unset($_POST['price'], $_POST['cost_date'], $_POST['wheeliams_components_suppliers_priceID']);
				break;

				case 'price_delete':
					// Remove a single price point entered in error.
					$WheeliamsComponents = new Wheeliams_Components($API);
					$priceID = (int)($SubmittedForm->data['wheeliams_components_suppliers_priceID'] ?? 0);
					if($priceID){ $WheeliamsComponents->deletePrice($priceID); }
					unset($_POST['wheeliams_components_suppliers_priceID']);
				break;
				
				case 'component_supplier_remove':
					$WheeliamsComponents = new Wheeliams_Components($API);
					$WheeliamsComponents->removeSupplier($_GET['id'],$SubmittedForm->data['wheeliams_supplierID']);
				break;
				
				case 'component_supplier_current':
					$WheeliamsComponents = new Wheeliams_Components($API);
					$WheeliamsComponents->setCurrentSupplier($_GET['id'],$SubmittedForm->data['wheeliams_supplierID']);
				break;
				
				case 'staff_access':
					// Admin only; assign an MRP access-level tag to a member.
					if(!perch_member_has_tag('admin')) break;
					$staffID  = (int)($SubmittedForm->data['staffID'] ?? 0);
					$memberID = (int)($SubmittedForm->data['memberID'] ?? 0);
					$level    = $SubmittedForm->data['access_level'] ?? '';
					if($level === 'none') $level = ''; // sentinel -> remove all access
					$Session  = PerchMembers_Session::fetch();
					$status   = 'saved';
					if($memberID){
						// Don't let an admin remove their own admin access (self-lockout).
						if($memberID === (int)$Session->get('memberID') && $level !== 'admin'){
							$status = 'blocked';
						}else{
							wheeliams_set_member_access($memberID, $level);
						}
					}
					PerchUtil::redirect('/staff/staff-members/?id='.$staffID.'&access='.$status);
				break;

				case 'email_template_save':
					// Level 2/3 may manage order email templates.
					if(!wheeliams_can_order()) break;
					$Templates = new Wheeliams_Email_Templates($API);
					$Templates->save($SubmittedForm->data, (int)($SubmittedForm->data['id'] ?? 0));
					PerchUtil::redirect('/settings/email-templates/');
				break;

				case 'stock_manage':
					// Server-side gate: only Level 2/3 may change stock.
					if(!wheeliams_can_order()) break;
					$Session = PerchMembers_Session::fetch();
					$Stock = new Wheeliams_Stock($API);
					$componentID = (int)($SubmittedForm->data['component'] ?? 0);
					$memberID = $Session->get('memberID');
					if($componentID){
						$note = $SubmittedForm->data['note'] ?? '';
						// Stock location fields (free text), saved independently of the level.
						$Stock->setLocations(
							$componentID,
							$SubmittedForm->data['stock_location_1'] ?? '',
							$SubmittedForm->data['stock_location_2'] ?? '',
							$SubmittedForm->data['stock_location_3'] ?? '',
							$memberID
						);
						// 1. Absolute correction, if the current-level field was set.
						if($SubmittedForm->data['current_level'] !== ''){
							$Stock->setAbsolute($componentID, $SubmittedForm->data['current_level'], 'manual_set', $memberID, $note);
						}
						// 2. Add/remove delta on top.
						if($SubmittedForm->data['adjust'] !== '' && (float)$SubmittedForm->data['adjust'] != 0){
							$Stock->adjust($componentID, $SubmittedForm->data['adjust'], 'manual_adjust', $memberID, $note);
						}
					}
					// Return to the stock detail for the same part (shows the updated level).
					PerchUtil::redirect('/stock/?component='.$componentID);
				break;

				case 'bom_manufactured_add':
					$Session = PerchMembers_Session::fetch();
					$WheeliamsBoms = new Wheeliams_Boms($API);
					// Each form submits only ONE quantity field; coalesce the others to '' so
					// an absent field isn't mistaken for a value ('' keeps a quantity of 0 valid).
					$rm = $SubmittedForm->data['quantity_add_rm'] ?? '';
					$c  = $SubmittedForm->data['quantity_c'] ?? '';
					$f  = $SubmittedForm->data['quantity_f'] ?? '';
					$t  = $SubmittedForm->data['quantity_t'] ?? '';
					$tubeLength = $SubmittedForm->data['tube_length'] ?? null;
					if($rm !== ''){
						$quantity = $rm;
					}elseif($c !== ''){
						$quantity = $c;
					}elseif($t !== ''){
						$quantity = $t;
					}else{
						$quantity = $f;
					}
					// Only a tube line carries a per-use length.
					$WheeliamsBoms->addToBom($SubmittedForm->data['type'],$_GET['id'],$SubmittedForm->data['component'],$quantity,$Session->get('memberID'), ($t !== '' ? $tubeLength : null));
					PerchUtil::redirect($_SERVER['REQUEST_URI']);
				break;

				case 'bom_tube_length':
					// Edit a tube line's per-use length (Cutting & Rolling tab).
					$Session = PerchMembers_Session::fetch();
					$WheeliamsBoms = new Wheeliams_Boms($API);
					$WheeliamsBoms->updateTubeLength((int)($SubmittedForm->data['wheeliams_bomID'] ?? 0), $SubmittedForm->data['tube_length'] ?? null);
					PerchUtil::redirect($_SERVER['REQUEST_URI']);
				break;

				case 'bom_tube_manual':
					// "Add manual tube": create a one-off tube component from the entered
					// spec, then add it to this BOM. A rolled tube's length is per-line.
					$Session = PerchMembers_Session::fetch();
					$WheeliamsComponents = new Wheeliams_Components($API);
					$WheeliamsBoms = new Wheeliams_Boms($API);
					$data = $SubmittedForm->data;
					$isRolled = ($data['is_rolled'] ?? '') === 'ROLLED';
					$partCode = wheeliams_tube_partcode($data);
					$excluded = ['quantity_t', 'type'];
					$dynamicFields = array_diff_key($data, array_flip($excluded));
					if($isRolled) unset($dynamicFields['length']); // rolled length lives on the BOM line
					$result = $WheeliamsComponents->create(array(
						'type'          => 'tube',
						'userID'        => $Session->get('memberID'),
						'dynamicFields' => json_encode($dynamicFields),
						'partCode'      => $partCode,
					));
					$newID   = $result->perch3_wheeliams_componentID();
					$qty     = $data['quantity_t'] ?? '';
					$tubeLen = $isRolled ? ($data['length'] ?? null) : null;
					$WheeliamsBoms->addToBom('tube', $_GET['id'], $newID, $qty, $Session->get('memberID'), $tubeLen);
					PerchUtil::redirect($_SERVER['REQUEST_URI']);
				break;

				case 'bom_edit':
					$Session = PerchMembers_Session::fetch();
					$WheeliamsBoms = new Wheeliams_Boms($API);
					if($SubmittedForm->data['quantity'] !== ''){
						$quantity = $SubmittedForm->data['quantity'];
					}
					$WheeliamsBoms->updateBom($SubmittedForm->data['wheeliams_bomID'],$quantity,$Session->get('memberID'));
				break;
				
				case 'bom_delete':
					$Session = PerchMembers_Session::fetch();
					$WheeliamsBoms = new Wheeliams_Boms($API);
					$bom = $WheeliamsBoms->find($SubmittedForm->data['component']);
					$bom->delete();
					PerchUtil::redirect($_SERVER['REQUEST_URI']);
				break;
				
				case 'bom_notes':
					$WheeliamsBoms = new Wheeliams_Boms($API);
					$WheeliamsBoms->saveNotes($SubmittedForm->data);
				break;
			}
			
			// access logged errors
			$Perch = Perch::fetch();
			$form_errors = $Perch->get_form_errors($SubmittedForm->formID);
		}
	}
	
	function all_staff(){
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		
		$staff = $WheeliamsStaff->all_staff();
		return $staff;	
		
	}
	
	function list_staff(){
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		
		$staffs = $WheeliamsStaff->all_staff();
		
		if($staffs){
			echo '<div class="table-container"><table>';
			echo '<tr class="first-line"><th>Name</th><th>Email</th><th>Manage</th></tr>';
			foreach($staffs as $staff){
				echo "<tr><td>".$staff['name']."</td><td>".$staff['email']."</td><td><a class='button small' href='/staff/staff-members?id=".$staff['wheeliams_staffID']."'>Manage</a></td></tr>";
			}
			echo "</table>";
		}else{
			echo '<p><em>None</em></p>';
		}	
		echo '</div>';
		
	}
	
	function all_holidays($staffID){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		
		$staff = $Holidays->all_holidays($staffID);
		return $staff;	
		
	}
	
	function staff_status(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		
		$status = $Time->staff_status();
		
		if($status=='clock in'){
			return true;
		}else{
			return false;
		}
		
	}
	
	function staff_break($date, $breakLength){
		
		$Break = new Wheeliams_Staff_Member_Breaks();
		
		$Break->staff_break($date, $breakLength);
		
	}
	
	function get_break_length($date){
		
		$Break = new Wheeliams_Staff_Member_Breaks();
		
		$length = $Break->get_break_length($date);
		
		return $length;
		
	}
	
	function clock_in(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		
		$Time->clock_in();
		
	}
	
	function clock_out(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		
		$Time->clock_out();
		
	}
	
	function staff_hours($type, $date){
		
		$Time = new Wheeliams_Staff_Member_Times();
		
		$Session = PerchMembers_Session::fetch();
		$memberID = $Session->get('memberID');
		
		if($type=='daily'){
			$start = date('Y-m-d');
			$end = date('Y-m-d');
		}elseif($type=='weekly'){
			$start = $date->format('Y-m-d');
			$end = (clone $date)->modify('next sunday')->format('Y-m-d');
		}else{
			$dates = explode("-", $date);
			$year = $dates[0];
			$month = $dates[1];
			$day = $dates[0];
			
			$start = "$year-$month-25";
			$end = date("Y-m-d", mktime(0, 0, 0, $month+1, 24, $year));
		}
		
		$hours = $Time->hours($memberID, $type, $start, $end, 'all');
		return $hours;
		
	}
	
	function staff_wages($month, $year){
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		$Time = new Wheeliams_Staff_Member_Times();
		
		$staff = $WheeliamsStaff->all_staff();

		$day = date('j');
		$start = "$year-$month-25";
		$end = date("Y-m-d", mktime(0, 0, 0, $month+1, 24, $year));
		
		$type = 'wage period';
		
		$html = '';
		
		foreach($staff as $staffMember){
			if($staffMember['name']<>'Jack Barber' AND $staffMember['name']<>'William Smith'){
				
				$totalHours = $Time->hours($staffMember['memberID'], $type, $start, $end, 'total');
				
				$html .= "<div>
							<section>
								<header>
									<h2 class='full'>".$staffMember['name']." <span>$totalHours</span></h2>
								</header>
								<article class='collapse'>";
								
								$hours = $Time->hours($staffMember['memberID'], $type, $start, $end, 'all');
								$html .= $hours;
									
					$html .= "</article>
					</section>
				</div>";
			}
		}
		
		return $html;
		
	}
	
	function staff_log($type){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$log = $Time->staff_log();
		echo $log;
		
	}
	
	function staff_holiday_allowance(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		
		$Session = PerchMembers_Session::fetch();
		$staffID = $Session->get('memberID');
		
		$StaffMember = $WheeliamsStaff->byMemberID($staffID);
		
		echo $StaffMember['holidayAllowance'];
		
	}
	
	function staff_holiday_remaining(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		
		$Session = PerchMembers_Session::fetch();
		$staffID = $Session->get('memberID');
		
		$StaffMember = $WheeliamsStaff->byMemberID($staffID);
		$year = date('Y');
		$month = date('n');
		if($month<=3){
			$year--;
		}
		$start = $year.'-04-01';
		
		$year = $year+1;
		$end = $year.'-03-31';

		$taken = $Holidays->getListForYear($StaffMember['wheeliams_staffID'],$start,$end);
		
		$i = 0;
		foreach($taken as $holiday){
			$i = $i + $holiday['length'];
		}
		
		echo $StaffMember['holidayAllowance'] - $i;
		
	}
	
	function staff_holiday_taken(){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		
		$Session = PerchMembers_Session::fetch();
		$staffID = $Session->get('memberID');
		
		$StaffMember = $WheeliamsStaff->byMemberID($staffID);
		$year = date('Y');
		$month = date('n');
		if($month<=3){
			$year--;
		}
		$start = $year.'-04-01';
	
		$year = $year+1;
		$end = $year.'-03-31';

		$taken = $Holidays->getListForYear($StaffMember['wheeliams_staffID'],$start,$end);
		
		$holidays = false;
		
		echo "<ul>";
		foreach($taken as $holiday){
			$dates = explode("-", $holiday['date']);
			$date = "$dates[2]/$dates[1]/$dates[0]";
			echo "<li>$date ($holiday[length])</li>";
			$holidays == true;
		}
		echo "</ul>";
		
		if(!$holidays){
			echo '<p><em>None</em></p>';
		}
		
	}
	
	function check_log_owner($id){

		$Session = PerchMembers_Session::fetch();
		$staffID = $Session->get('memberID');
		
		$Time = new Wheeliams_Staff_Member_Times();
		$owner = $Time->staff_log_owner($staffID, $id);
		
		if($owner){
			return true;
		}else{
			return false;
		}
	}
	
	function get_timestamp($id){

		$Time = new Wheeliams_Staff_Member_Times();
		$timestamp = $Time->get_timestamp($id);
		return $timestamp['timeStamp'];
		
	}
	
	function update_timestamp($id, $timestamp){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$Time->update_timestamp($id, $timestamp);
		
	}
	
	function delete_timestamp($id){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$Time->delete_timestamp($id);
		
	}
	
	function staff_holiday_requests(){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Session = PerchMembers_Session::fetch();
		$staffID = $Session->get('memberID');
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		$staff = $WheeliamsStaff->byMemberID($Session->get('memberID'));	
		$requests = $Holidays->staff_holiday_requests($staff['memberID']);

		if($requests){
			echo "<ul class='items'>";
			foreach($requests as $request){
				$dates = explode("-", $request['start']);
				$start = "$dates[2]/$dates[1]/$dates[0]";
				$dates = explode("-", $request['end']);
				$end = "$dates[2]/$dates[1]/$dates[0]";
				echo "<li>$start -> $end <button type='submit' class='delete-request button small danger' data-requestID='".$request['wheeliams_staff_holidays_requestID']."'>Delete</button></li>";
			}
			echo "</ul>";
		}else{
			echo '<p><em>None</em></p>';
		}
	}
	
	function holiday_requests(){
		
		$WheeliamsStaff = new Wheeliams_Staff_Members($API);
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Session = PerchMembers_Session::fetch();

		$requests = $Holidays->staff_holiday_requests(NULL);

		if($requests){
			echo '<div class="table-container">';
			echo "<table>";
			echo "<tr class='first-line'><th>Staff Member</th><th>Start</th><th>End</th><th>Approve</th><th>Deny</th></tr>";
			foreach($requests as $request){
				$WheeliamsStaff = new Wheeliams_Staff_Members($API);
				$StaffMember = $WheeliamsStaff->find($request['staffID']);	
				$dates = explode("-", $request['start']);
				$start = "$dates[2]/$dates[1]/$dates[0]";
				$dates = explode("-", $request['end']);
				$end = "$dates[2]/$dates[1]/$dates[0]";
				echo "<tr><td>".$StaffMember->name()."</td><td>$start</td><td>$end</td><td><button type='submit' class='approve-request button small secondary' data-requestID='".$request['wheeliams_staff_holidays_requestID']."'>Approve</button></td><td><button type='submit' class='deny-request button small danger' data-requestID='".$request['wheeliams_staff_holidays_requestID']."'>Deny</button></td></tr>";
			}
			echo "</table>";
			echo '</div>';
		}else{
			echo '<p><em>None</em></p>';
		}
		
	}
	
	function delete_holiday_request($id){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Holidays->delete_request($id);
		
	}
	
	function decline_holiday_request($id){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Holidays->delete_request($id);
		
	}
	
	function approve_holiday_request($id){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Holidays->approve_request($id);
		
	}
	
	function get_holiday($id){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$holiday = $Holidays->get_holiday($id);
		return $holiday;
		
	}
	
	function delete_holiday($id, $type){
		
		$Holidays = new Wheeliams_Staff_Member_Holidays($API);
		$Holidays->delete_holiday($id, $type);
		
	}
	
	function update_time($staffID, $type, $date, $time){
		
		$Time = new Wheeliams_Staff_Member_Times();
		$time = $Time->update_time($staffID, $type, $date, $time);
		
		echo $time;
		
	}
	
	function wheeliams_settings_input_table($type){
		
		$Settings = new Wheeliams_Settings_Inputs();
		
		$existing = $Settings->existing($type);
		
		usort($existing, function($a, $b) {
			$dynamicA = json_decode($a['dynamicFields'], true);
			$dynamicB = json_decode($b['dynamicFields'], true);
			$firstA = strtolower(reset($dynamicA));
			$firstB = strtolower(reset($dynamicB));
			return strcmp($firstA, $firstB);
		});
		
		if($existing){
			
			$count = count(json_decode($existing[0]['dynamicFields'],true));
			$dynamic = json_decode($existing[0]['dynamicFields'],true);

			echo '<div class="table-container compact">';
			echo '<table class="">';
			echo '<tr class="first-row">';
			foreach($dynamic as $label=>$data){
				echo '<th>'.ucwords($label).'</th>';
			}
			echo '<th>Timestamp</th>';
		    echo '<th>Delete</th>';
			echo '</tr>';
			
			foreach($existing as $setting){
				$dynamic = json_decode($setting['dynamicFields'],true);
				echo '<tr>';
				$i = 0;
				foreach($dynamic as $label=>$data){
					if($i==0){
						echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&edit=1&id='.$setting['perch3_wheeliams_settings_inputID'].'">'.$data.'</a></td>';
					}else{
						echo '<td>'.$data.'</td>';	
					}
					$i++;
				}
				echo '<td>'.$setting['timestamp'].'</td>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&delete=1&id='.$setting['perch3_wheeliams_settings_inputID'].'" class="warning">Delete</a></td>';
				echo '</tr>';
			}
			echo '</table></div>';
		
		}	
	}
	
	function wheeliams_settings_changelog($type, $id){
		
		$Settings = new Wheeliams_Settings_Inputs();
		$Settings_Changelog = new Wheeliams_Settings_Changelogs();
		
		$Settings_Changelog = $Settings_Changelog->logs($type,$id);
		
		if($Settings_Changelog){
			echo '<h2>Version History</h2>';
		
			echo '<div class="table-container compact">';
			echo '<table class="">';
			echo '<tr class="first-row">';
			echo '<th>Action</th>';
			echo '<th>Old Values</th>';
			echo '<th>New Values</th>';
			echo '<th>User</th>';
			echo '<th>Timestamp</th>';
			echo '</tr>';
			
			foreach($Settings_Changelog as $log){
				echo '<tr>';
				echo '<td>'.$log['action'].'</td>';
				echo '<td>'.format_json_values($log['oldValues']).'</td>';
				echo '<td>'.format_json_values($log['newValues']).'</td>';
				echo '<td>'.$log['memberEmail'].'</td>';
				echo '<td>'.$log['timestamp'].'</td>';
				echo '</tr>';
			}
			echo '</table></div>';
		
		}	
		
	}
	
	function format_json_values($json) {
		$data = json_decode($json, true);
		if (!$data) return '—';
	
		$output = '<dl>';
		foreach ($data as $key => $value) {
			$label = ucwords(str_replace('_', ' ', $key));
			$output .= "<dt>{$label}</dt><dd>{$value}</dd>";
		}
		$output .= '</dl>';
		return $output;
	}
	
	function wheeliams_component_table($type){
		$Components = new Wheeliams_Components();
		
		$existing = $Components->existing($type);
		
		if($existing){
			
			$count = count(json_decode($existing[0]['dynamicFields'],true));
			$dynamic = json_decode($existing[0]['dynamicFields'],true);
			
			$show_fields = array('part_description');
		
			echo '<div class="table-container compact">';
			echo '<table class="datatable" data-search="start">';
			echo '<thead class="first-row">';
			echo '<th>#</th>';
			echo '<th>Part Code</th>';
			
			if($type=='manufactured'){
				echo '<th>Description</th><th>Product Group</th><th>Product Short Code</th><th>Part Status</th><th>Vehicle</th><th>UOM</th>';
			}elseif($type=='raw-materials'){
				echo '<th>Mass/Unit Length (Kg)</th><th>Usage UOM</th><th>Current Supplier</th><th>Min Stock</th><th>Reorder Qty</th><th>Rounding Qty</th>';
			}elseif($type=='fasteners'){
				echo '<th>Fastener Type</th><th>Thread Size</th><th>Length</th><th>Supplier</th><th>Current Cost</th>';
			}elseif($type=='tube'){
				echo '<th>Description</th><th>Raw Material</th><th>Shape</th><th>Length (mm)</th>';
			}
			
			echo '<th>Delete</th>';
			echo '</thead>';
			echo '<tbody>';
			
			foreach($existing as $setting){
				$dynamic = json_decode($setting['dynamicFields'],true);
				
				preg_match('/-(\d{4})-/', $setting['partCode'], $matches);
				$fourDigitNumber = $matches[1] ?? '';
				
				echo '<tr>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&edit=1&id='.$setting['perch3_wheeliams_componentID'].'">'.$fourDigitNumber.'</a></td>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&edit=1&id='.$setting['perch3_wheeliams_componentID'].'">'.$setting['partCode'].'</a></td>';
				if($type=='manufactured'){
					$vehicle = $dynamic['vehicle'] ?? '';
					if(is_array($vehicle)) $vehicle = implode(', ', $vehicle);
					echo '<td>'.htmlspecialchars($dynamic['part_description'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['product_group'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['product_short_code'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['part_status_code'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($vehicle).'</td>';
					echo '<td>'.htmlspecialchars($dynamic['unit_of_measure'] ?? '').'</td>';
				}elseif($type=='raw-materials'){
					$info = $Components->currentSupplierInfo($setting['perch3_wheeliams_componentID']);
					echo '<td>'.htmlspecialchars($dynamic['mass_per_unit_length'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['unit_of_measure'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($info['name']).'</td>';
					echo '<td>'.htmlspecialchars($dynamic['maximum_stock_level'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['reorder_quantity'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['batch_rounding_quantity'] ?? '').'</td>';
				}elseif($type=='fasteners'){
					$info = $Components->currentSupplierInfo($setting['perch3_wheeliams_componentID']);
					$cost = $info['price']!==null ? '&pound;'.number_format($info['price'],2) : '&mdash;';
					echo '<td>'.htmlspecialchars($dynamic['fastener_type'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['thread_size'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($dynamic['length'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($info['name']).'</td>';
					echo '<td>'.$cost.'</td>';
				}elseif($type=='tube'){
					// Raw material: resolve the referenced raw-material part code (new
					// model); fall back to the legacy section/size/grade text.
					$rawMat = '';
					if(!empty($dynamic['raw_material'])){
						$rm = $Components->component((int)$dynamic['raw_material']);
						$rawMat = $rm['partCode'] ?? '';
					}
					if($rawMat === ''){ $rawMat = trim(($dynamic['section'] ?? '').' '.($dynamic['size'] ?? '').' '.($dynamic['material'] ?? '')); }
					echo '<td>'.htmlspecialchars($dynamic['tube_description'] ?? '').'</td>';
					echo '<td>'.htmlspecialchars($rawMat).'</td>';
					echo '<td>'.htmlspecialchars(wheeliams_tube_shape_label($dynamic)).'</td>';
					echo '<td>'.htmlspecialchars($dynamic['length'] ?? '').'</td>';
				}
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&delete=1&id='.$setting['perch3_wheeliams_componentID'].'" class="warning">Delete</a></td>';
				echo '</tr>';
			}
			echo '</tbody>';
			echo '</table></div>';
		
		}
	}
	
	/* GET form to look components up by supplier name (Reports/Searches). */
	function wheeliams_component_supplier_search($selectedID=null){
		$Suppliers = new Wheeliams_Suppliers();
		$suppliers = $Suppliers->existing();
		echo '<form method="get" action="/components/" class="inline-search">';
		echo '<label for="supplier-search">Find components by supplier</label> ';
		echo '<select name="supplier" id="supplier-search" class="select-2">';
		echo '<option value="">Please Select…</option>';
		if($suppliers){
			foreach($suppliers as $s){
				$sel = ((int)$selectedID === (int)$s['wheeliams_supplierID']) ? ' selected' : '';
				echo '<option value="'.(int)$s['wheeliams_supplierID'].'"'.$sel.'>'.htmlspecialchars($s['name']).'</option>';
			}
		}
		echo '</select> ';
		echo '<button type="submit" class="button primary">Search</button>';
		echo '</form>';
	}

	/* Results table for the supplier look-up: every component linked to a supplier. */
	function wheeliams_components_by_supplier_table($supplierID){
		$Components = new Wheeliams_Components();
		$Suppliers  = new Wheeliams_Suppliers();
		$supplier   = $Suppliers->supplier($supplierID);
		$name       = $supplier['name'] ?? ('#'.$supplierID);
		$rows       = $Components->componentsBySupplier($supplierID);

		echo '<h1>Components supplied by '.htmlspecialchars($name).'</h1>';
		wheeliams_component_supplier_search($supplierID);

		if(!$rows){
			echo '<p>No components are linked to this supplier.</p>';
			echo '<p><a href="/components/" class="button back">&larr; Back to Components</a></p>';
			return;
		}

		$typeLabels = array('manufactured'=>'Manufactured &amp; Purchased','fasteners'=>'Fasteners','raw-materials'=>'Raw Materials','tube'=>'Tubes');
		echo '<div class="table-container compact"><table class="datatable" data-search="start">';
		echo '<thead class="first-row"><th>Part Code</th><th>Type</th><th>Description</th><th>Current Supplier?</th><th>Current Cost</th></thead><tbody>';
		foreach($rows as $r){
			$dyn  = json_decode($r['dynamicFields'], true) ?: array();
			$desc = $dyn['part_description'] ?? ($dyn['tube_description'] ?? '');
			$info = $Components->currentSupplierInfo($r['perch3_wheeliams_componentID']);
			$cost = $info['price']!==null ? '&pound;'.number_format($info['price'],2) : '&mdash;';
			$isCurrent = ((int)($r['cs_current'] ?? 0) === 1) ? 'Yes' : '';
			$editUrl = '/components/?type='.urlencode($r['type']).'&edit=1&id='.(int)$r['perch3_wheeliams_componentID'];
			echo '<tr>';
			echo '<td><a href="'.$editUrl.'">'.htmlspecialchars($r['partCode']).'</a></td>';
			echo '<td>'.($typeLabels[$r['type']] ?? htmlspecialchars($r['type'])).'</td>';
			echo '<td>'.htmlspecialchars($desc).'</td>';
			echo '<td>'.$isCurrent.'</td>';
			echo '<td>'.$cost.'</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<p><a href="/components/" class="button back">&larr; Back to Components</a></p>';
	}

	function wheeliams_component_changelog($type, $id){
		
		$Components = new Wheeliams_Components();
		$Components_Changelog = new Wheeliams_Components_Changelogs();
		
		$Component_Changelog = $Components_Changelog->logs($type,$id);
		
		if($Component_Changelog){
			echo '<h2>Version History</h2>';
		
			echo '<div class="table-container compact">';
			echo '<table class="">';
			echo '<tr class="first-row">';
			echo '<th>Action</th>';
			echo '<th>Old Values</th>';
			echo '<th>New Values</th>';
			echo '<th>User</th>';
			echo '<th>Timestamp</th>';
			echo '</tr>';
			
			foreach($Component_Changelog as $log){
				echo '<tr>';
				echo '<td>'.$log['action'].'</td>';
				echo '<td>'.format_json_values($log['oldValues']).'</td>';
				echo '<td>'.format_json_values($log['newValues']).'</td>';
				echo '<td>'.$log['memberEmail'].'</td>';
				echo '<td>'.$log['timestamp'].'</td>';
				echo '</tr>';
			}
			echo '</table></div>';
		
		}
	
	}
		
	function wheeliams_supplier_table($type){
		$Suppliers = new Wheeliams_Suppliers();
		
		$existing = $Suppliers->existing();
		
		if($existing){
			
			$count = count(json_decode($existing[0]['dynamicFields'],true));
			$dynamic = json_decode($existing[0]['dynamicFields'],true);
		
			echo '<div class="table-container compact">';
			echo '<table class="">';
			echo '<tr class="first-row">';
			echo '<th>Name</th>';
			echo '<th>Website</th>';
			echo '<th>Timestamp</th>';
			echo '<th>Delete</th>';
			echo '</tr>';

			foreach($existing as $setting){
				$dyn = json_decode($setting['dynamicFields'], true) ?: array();
				$web = trim($dyn['website'] ?? '');
				echo '<tr>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'?edit=1&id='.$setting['wheeliams_supplierID'].'">'.$setting['name'].'</a></td>';
				if($web !== ''){
					$href = preg_match('~^https?://~i', $web) ? $web : 'https://'.$web;
					$label = preg_replace('~^https?://~i', '', rtrim($web, '/'));
					echo '<td><a href="'.htmlspecialchars($href).'" target="_blank" rel="noopener">'.htmlspecialchars($label).'</a></td>';
				}else{
					echo '<td></td>';
				}
				echo '<td>'.$setting['timestamp'].'</td>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'?delete=1&id='.$setting['wheeliams_supplierID'].'" class="warning">Delete</a></td>';
				echo '</tr>';
			}
			
			echo '</table></div>';
		
		}
	}
	
	function wheeliams_supplier_changelog($id){
		
		$Suppliers = new Wheeliams_suppliers();
		$Suppliers_Changelog = new Wheeliams_Suppliers_Changelogs();
		
		$Supplier_Changelog = $Suppliers_Changelog->logs($id);

		if($Supplier_Changelog){
			echo '<h2>Version History</h2>';
		
			echo '<div class="table-container compact">';
			echo '<table class="">';
			echo '<tr class="first-row">';
			echo '<th>Action</th>';
			echo '<th>Old Values</th>';
			echo '<th>New Values</th>';
			echo '<th>User</th>';
			echo '<th>Timestamp</th>';
			echo '</tr>';
			
			foreach($Supplier_Changelog as $log){
				echo '<tr>';
				echo '<td>'.$log['action'].'</td>';
				echo '<td>'.format_json_values($log['oldValues']).'</td>';
				echo '<td>'.format_json_values($log['newValues']).'</td>';
				echo '<td>'.$log['memberEmail'].'</td>';
				echo '<td>'.$log['timestamp'].'</td>';
				echo '</tr>';
			}
			echo '</table></div>';
		
		}
		
	}
	
	function wheeliams_component_supplier_table($id){
		
		$Components = new Wheeliams_Components();
		$Suppliers = new Wheeliams_suppliers();

		$suppliers = $Components->componentSuppliers($id);

		// UOM options for the Stock UOM dropdown (standard list).
		$SettingsInput = new Wheeliams_Settings_Inputs();
		$uomOptions    = $SettingsInput->setting_values('uom', 'unit', '');

		// Raw materials are bought by length but used by the mm — the Stock UOM
		// defaults to Length (others EA), and we show a derived price-per-usage-unit.
		$comp            = $Components->component($id);
		$ctype           = $comp['type'] ?? '';
		$cdyn            = json_decode($comp['dynamicFields'] ?? '', true) ?: array();
		$stockLength     = (float)($cdyn['stock-length'] ?? 0);
		$usageUom        = $cdyn['unit_of_measure'] ?? '';
		$defaultStockUom = ($ctype === 'raw-materials') ? 'Length' : 'EA';

		echo '<section>';
		echo '<header>';
		echo '<h2>Existing Suppliers</h2>';
		echo '</header>';
		echo '<article class="grid">';
		
		foreach($suppliers as $supplier){
			
			$supplierData = $Suppliers->find($supplier['wheeliams_supplierID']);
			$latestPrice = $Components->latestComponentPrice($id);
			echo '<div class="card">';
			echo '<h3><a href="/settings/suppliers/?edit=1&id='.$supplier['wheeliams_supplierID'].'">'.$supplierData->name(); if($supplier['current']==1){ echo '<small>CURRENT</small>';} echo '</a></h3>';
			echo '<div class="graph" style="position: relative; width: 100%; height: 200px;">
				<canvas id="priceChart_'.$supplier['wheeliams_supplierID'].'"
					role="img" aria-label="Line chart showing price over time">
				</canvas>
				</div>';
			echo "<script>
			  // ── Replace this with data fetched from your database ──────────────
			  const rows_".$supplier['wheeliams_supplierID']." = ["; echo $Components->componentPriceGraph($id,$supplier['wheeliams_supplierID']); echo "];
			  // ───────────────────────────────────────────────────────────────────
			
			  const chartData_".$supplier['wheeliams_supplierID']." = rows_".$supplier['wheeliams_supplierID'].".map(r => ({ x: r.timestamp, y: r.price }));
			
			  new Chart(document.getElementById('priceChart_".$supplier['wheeliams_supplierID']."'), {
				type: 'line',
				data: {
				  datasets: [{
					label: 'Price',
					data: chartData_".$supplier['wheeliams_supplierID'].",
					borderColor: '#185FA5',
					backgroundColor: 'rgba(24, 95, 165, 0.08)',
					borderWidth: 2,
					pointRadius: 4,
					fill: true,
					tension: 0.35,
				  }]
				},
				options: {
				  responsive: true,
				  maintainAspectRatio: false,
				  plugins: {
					tooltip: {
					  callbacks: {
						label: ctx => '£' + ctx.parsed.y.toFixed(2)
					  }
					}
				  },
				  scales: {
					x: {
					  type: 'time',
					  time: { unit: 'day', tooltipFormat: 'dd MMM yyyy' }
					},
					y: {
					  ticks: { callback: v => '£' + v.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }
					}
				  }
				}
			  });
			</script>";
			$supID = $supplier['wheeliams_supplierID'];
			$sdet  = $Components->supplierDetails($id, $supID);

			PerchSystem::set_var('wheeliams_supplierID', $supID);
			PerchSystem::set_var('latestPrice', $latestPrice['price']);
			PerchSystem::set_var('price', $Components->getComponentPrice($id,$supID));
			PerchSystem::set_var('cost_date', date('Y-m-d')); // default the cost date to today
			PerchSystem::set_var('supplier_part_code', $sdet['supplier_part_code']);
			PerchSystem::set_var('supplier_uom', $sdet['supplier_uom'] !== '' ? $sdet['supplier_uom'] : $defaultStockUom); // Length for raw materials, else EA
			PerchSystem::set_var('supplier_link', $sdet['supplier_link']);
			PerchSystem::set_var('values-supplier_uom', $uomOptions);
			wheeliams_form('component_supplier_price.html');

			// Raw materials: derived price per usage unit (price ÷ stock length) — the
			// £/mm figure that BOM costing uses. Read-only, 4 dp.
			if($ctype === 'raw-materials'){
				$lp  = (float)$Components->getComponentPrice($id, $supID);
				$ppu = ($stockLength > 0) ? ($lp / $stockLength) : 0;
				echo '<div class="price-per-usage"><label>Price per Usage UOM</label><div>&pound;'.number_format($ppu, 4)
					.' <span class="muted">per '.htmlspecialchars($usageUom ?: 'unit').'</span></div></div>';
				if($stockLength <= 0){
					echo '<p class="muted"><small>Set a Stock Length on the material to calculate this.</small></p>';
				}
			}

			// Active link to this component on the supplier's own website, when set.
			if(!empty($sdet['supplier_link'])){
				echo '<p><a href="'.htmlspecialchars($sdet['supplier_link']).'" target="_blank" rel="noopener">View on supplier&rsquo;s site &#8599;</a></p>';
			}

			// Price history with per-row correct / delete (fix a mistyped cost or date).
			$prices = $Components->componentPrices($id, $supID);
			if($prices){
				echo '<details class="price-history"><summary>Price history ('.count($prices).')</summary>';
				echo '<table class="compact"><tr class="first-row"><th>Date</th><th>Price</th><th>Note</th><th>Correct</th><th></th></tr>';
				foreach($prices as $p){
					$pid   = $p['wheeliams_components_suppliers_priceID'];
					$pdate = !empty($p['cost_date']) ? $p['cost_date'] : explode(' ', $p['timestamp'])[0];
					echo '<tr><td>'.htmlspecialchars(date('d/m/y', strtotime($pdate))).'</td>';
					echo '<td>&pound;'.number_format((float)$p['price'], 2).'</td>';
					echo '<td>'.htmlspecialchars($p['cost_note'] ?? '').'</td>';
					echo '<td>';
					PerchSystem::set_var('wheeliams_components_suppliers_priceID', $pid);
					PerchSystem::set_var('price', $p['price']);
					PerchSystem::set_var('cost_date', $pdate);
					wheeliams_form('price_edit.html');
					echo '</td><td>';
					PerchSystem::set_var('wheeliams_components_suppliers_priceID', $pid);
					wheeliams_form('price_delete.html');
					echo '</td></tr>';
				}
				echo '</table></details>';
			}

			echo '<footer>';
			wheeliams_form('component_supplier_current.html');
			wheeliams_form('component_supplier_remove.html');
			echo '</footer>';
			echo '</div>';
		}
		
		echo '</article>';
		echo '</section>';
		
	}
	
	function component($id){
		$WheeliamsComponents = new Wheeliams_Components();
		$data = $WheeliamsComponents->component($id);	
		return $data;
	}
	
	function componentByPartCode($partCode){
		$WheeliamsComponents = new Wheeliams_Components();
		$data = $WheeliamsComponents->byPartCode($partCode);	
		return $data;
	}
	
	function bom($id){
		$WheeliamsBoms = new Wheeliams_Boms();
		$data = $WheeliamsBoms->bom($id);	
		return $data;
	}
	
	function wheeliams_bom_table($type){
		$WheeliamsBoms = new Wheeliams_Boms();
		
		$existing = $WheeliamsBoms->existing($type);
		
		if($existing){
			
			$count = count(json_decode($existing[0]['dynamicFields'],true));
			$dynamic = json_decode($existing[0]['dynamicFields'],true);
			
			$show_fields = array('part_description');
		
			echo '<div class="table-container compact">';
			echo '<table class="datatable" data-order=\'[[1,"asc"]]\'>';
			echo '<thead class="first-row">';
			echo '<th>Product Short Code</th>';
			echo '<th>Part Code</th>';
			echo '<th>Description</th>';
			echo '<th>Part Status</th>';
			echo '<th>Vehicle</th>';
			echo '<th>Timestamp</th>';
			echo '</thead>';
			echo '<tbody>';
			
			foreach($existing as $setting){
				$dynamic = json_decode($setting['dynamicFields'],true);
				echo '<tr>';
				$vehicle = $dynamic['vehicle'] ?? '';
				if(is_array($vehicle)) $vehicle = implode(', ', $vehicle);
				echo '<td>'.htmlspecialchars($dynamic['product_short_code'] ?? '').'</td>';
				echo '<td><a href="'.$_SERVER['REQUEST_URI'].'&edit=1&id='.$setting['perch3_wheeliams_componentID'].'">'.htmlspecialchars($setting['partCode']).'</a></td>';
				echo '<td>'.htmlspecialchars($dynamic['part_description'] ?? '').'</td>';
				echo '<td>'.htmlspecialchars($dynamic['part_status_code'] ?? '').'</td>';
				echo '<td>'.htmlspecialchars($vehicle).'</td>';
				echo '<td>'.htmlspecialchars($setting['timestamp']).'</td>';
				echo '</tr>';
			}
			echo '</tbody>';
			echo '</table></div>';
		
		}
	}
	
	function wheeliams_component_bom_table($partCode){
		
		$WheeliamsBoms = new Wheeliams_Boms();
		$WheeliamsComponents = new Wheeliams_Components();
		$existing = $WheeliamsBoms->byPartCode($partCode);
		
		if($existing){
		
			echo '<section>';
			echo '<header>BOMs</header>';
			echo '<article>';
			echo '<table class="datatable">';
			echo '<thead class="first-row">';
			echo '<th>Part Code</th>';
			echo '<th>Description</th>';	
			echo '</thead>';
			echo '<tbody>';
			
			foreach($existing as $setting){
				$dynamic = json_decode($setting['dynamicFields'],true);
				$product = $WheeliamsComponents->component($setting['id']);
				$productJson = json_decode($product['dynamicFields'], true);
				echo '<tr>';
				echo '<td><a href="?type='.$product['type'].'&edit=1&id='.$product['perch3_wheeliams_componentID'].'">'.$product['partCode'].'</a></td>';
				echo '<td>'.$productJson['part_description'].'</td>';
				echo '</tr>';
			}
			echo '</tbody>';
			echo '</table></article></section>';
		
		}
		
	}
	
	function wheeliams_component_material_table($partCode){
		
		$WheeliamsBoms = new Wheeliams_Boms();
		$WheeliamsComponents = new Wheeliams_Components();
		
		$existing = $WheeliamsBoms->bom($partCode);
		
		if($existing){
		
			echo '<section>';
			echo '<header>Materials</header>';
			echo '<article>';
			echo '<table class="datatable">';
			echo '<thead class="first-row">';
			echo '<th>Part Code</th>';
			echo '</thead>';
			echo '<tbody>';
			
			foreach($existing as $setting){
				// boms.partCode holds the CHILD componentID, so resolve by id (not part code).
				$product = $WheeliamsComponents->component((int)$setting['partCode']);
				if(!$product || empty($product['partCode'])) continue;
				$url = wheeliams_part_edit_url($product['perch3_wheeliams_componentID'], $product['type']);
				echo '<tr>';
				echo '<td><a href="'.$url.'">'.htmlspecialchars($product['partCode']).'</a></td>';
				echo '</tr>';
			}
			echo '</tbody>';
			echo '</table></article></section>';

		}

	}

	function wheeliams_supplier_contact_table($id){
		
		$WheeliamsSuppliers = new Wheeliams_Suppliers($API);
		
		$existing = $WheeliamsSuppliers->contacts($id);
		
		if($existing){
		
			echo '<section>';
			echo '<header>Contacts</header>';
			echo '<article class="table-container">';
			echo '<table>';
			echo '<thead class="first-row">';
			echo '<th>Name</th><th>Contact</th><th>Type</th><th>Edit</th><th>Delete</th>';
			echo '</thead>';
			echo '<tbody>';
			
			foreach($existing as $setting){
				echo '<tr>';
				echo '<td>'.$setting['first_name'].' '.$setting['last_name'].'</td>';
				echo '<td>'.$setting['email'].'<br />'.$setting['phone'].'</td>';
				echo '<td>'.$setting['contact_type'].'</td>';
				echo '<td><a href="/settings/suppliers/contact/?edit=1&supplier='.$id.'&contact='.$setting['contactID'].'">Edit</a></td>';
				echo '<td><a href="/settings/suppliers/contact/?delete=1&supplier='.$id.'&contact='.$setting['contactID'].'">Delete</a></td>';
				echo '</tr>';
			}
			echo '</tbody>';
			echo '</table></article></section>';

		}

	}

	/* ---------------------------------------------------------------------
	 * Access control — three levels via Perch Member tags:
	 *   view (L1) < view_order (L2) < admin (L3)
	 * Existing admins keep the 'admin' tag and pass every check.
	 * ------------------------------------------------------------------- */

	function wheeliams_access_level(){
		if(!perch_member_logged_in()) return false;
		if(perch_member_has_tag('admin'))      return 'admin';
		if(perch_member_has_tag('view_order')) return 'view_order';
		if(perch_member_has_tag('view'))       return 'view';
		return false;
	}

	function wheeliams_access_rank($level){
		switch($level){
			case 'admin':      return 3;
			case 'view_order': return 2;
			case 'view':       return 1;
			default:           return 0;
		}
	}

	/* Redirect to the home page unless the member meets the minimum level. */
	function wheeliams_require_level($min){
		if(wheeliams_access_rank(wheeliams_access_level()) < wheeliams_access_rank($min)){
			header('location:/');
			exit;
		}
	}

	/* True for Level 2 (View & Order) and Level 3 (Admin). */
	function wheeliams_can_order(){
		return wheeliams_access_rank(wheeliams_access_level()) >= 2;
	}

	/* The highest access-level tag a given member holds ('' = none). */
	function wheeliams_member_access_tag($memberID){
		$memberID = (int)$memberID;
		if(!$memberID) return '';
		$db = PerchDB::fetch();
		$sql = 'SELECT t.tag FROM '.PERCH_DB_PREFIX.'members_member_tags mt, '.PERCH_DB_PREFIX.'members_tags t
				WHERE mt.tagID=t.tagID AND mt.memberID='.$db->pdb($memberID);
		$held = array();
		foreach((array)$db->get_rows($sql) as $r){
			$held[$r['tag']] = true;
		}
		if(isset($held['admin']))      return 'admin';
		if(isset($held['view_order'])) return 'view_order';
		if(isset($held['view']))       return 'view';
		return '';
	}

	/*
	 * Render the MRP access-level panel for a staff member.
	 * Always outputs the section; shows a message when the staff member has no
	 * linked Perch member (tags can only attach to a login account).
	 */
	function wheeliams_staff_access_panel($staffID){
		$WheeliamsStaff = new Wheeliams_Staff_Members();
		$staff = $WheeliamsStaff->staff($staffID);
		if(!$staff || empty($staff['memberID'])){
			echo '<section><header><h2>MRP Access Level</h2></header><article>';
			echo '<p>This staff member has no login account yet, so MRP access levels can’t be assigned. Create their login first.</p>';
			echo '</article></section>';
			return;
		}
		wheeliams_form('staff_access.html');
	}

	/* Set a member's MRP access level, replacing any existing level tag. */
	function wheeliams_set_member_access($memberID, $level){
		$levels = array('view', 'view_order', 'admin');
		$Tags = new PerchMembers_Tags();

		// Remove any access-level tag the member currently holds.
		foreach($levels as $slug){
			$Tag = $Tags->find_by_tag($slug);
			if($Tag){ $Tag->remove_from_member($memberID); }
		}

		// Grant the chosen level (empty = no access).
		if(in_array($level, $levels, true)){
			$Tag = $Tags->find_or_create($level);
			$Tag->add_to_member($memberID);
		}
	}

	/* ---------------------------------------------------------------------
	 * Stock control helpers (Phase 1)
	 * ------------------------------------------------------------------- */

	/* Format a stock number without trailing zeros: 12.500 -> 12.5, 12.000 -> 12 */
	function wheeliams_num($n){
		$s = number_format((float)$n, 3, '.', '');
		if(strpos($s, '.') !== false){
			$s = rtrim(rtrim($s, '0'), '.');
		}
		return $s;
	}

	/* Echo a <select> of components, grouped by type. Pass $only to limit types. */
	function wheeliams_component_dropdown($name, $selected=0, $autosubmit=false, $only=null){
		$Components = new Wheeliams_Components();
		$types = array(
			'manufactured'  => 'Manufactured & Purchased',
			'fasteners'     => 'Fasteners',
			'raw-materials' => 'Raw Materials',
		);
		if($only){
			$types = array_intersect_key($types, array_flip((array)$only));
		}
		echo '<select name="'.htmlspecialchars($name).'" id="'.htmlspecialchars($name).'" class="component-select"'.($autosubmit ? ' onchange="this.form.submit()"' : '').'>';
		echo '<option value="">Please Select</option>';
		foreach($types as $t => $label){
			$rows = $Components->existing($t);
			if(!$rows) continue;
			echo '<optgroup label="'.htmlspecialchars($label).'">';
			foreach($rows as $c){
				if(empty($c['partCode'])) continue;
				$sel = ((int)$c['perch3_wheeliams_componentID'] === (int)$selected) ? ' selected' : '';
				echo '<option value="'.(int)$c['perch3_wheeliams_componentID'].'"'.$sel.'>'.htmlspecialchars($c['partCode']).'</option>';
			}
			echo '</optgroup>';
		}
		echo '</select>';
	}

	/*
	 * Immediate parent part codes that use this component (one BOM level).
	 * NOTE: full multi-level roll-up to the top saleable product arrives with
	 * the BOM explosion engine (Foundation B) — this is the one-level version.
	 */
	function wheeliams_used_on($componentID){
		$Boms = new Wheeliams_Boms();
		$Components = new Wheeliams_Components();
		$rows = $Boms->byPartCode($componentID); // BOM rows where this component is a child
		$codes = array();
		foreach((array)$rows as $r){
			$parent = $Components->component($r['id']);
			if($parent && !empty($parent['partCode'])){
				$codes[$parent['partCode']] = true;
			}
		}
		return array_keys($codes);
	}

		/*
		 * Detail behind the "Used On" count: the parent parts that consume this
		 * component, each with the per-parent quantity. Summed where a parent
		 * lists the child on more than one line.
		 */
		function wheeliams_used_on_detail($componentID){
			$Boms       = new Wheeliams_Boms();
			$Components  = new Wheeliams_Components();
			$parents    = array();
			foreach((array)$Boms->byPartCode($componentID) as $r){
				$parent = $Components->component($r['id']);
				if(!$parent || empty($parent['partCode'])) continue;
				$pid = (int)$r['id'];
				if(!isset($parents[$pid])){
					$dyn = json_decode($parent['dynamicFields'], true) ?: array();
					$parents[$pid] = array(
						'id'          => $pid,
						'partCode'    => $parent['partCode'],
						'description' => $dyn['part_description'] ?? '',
						'type'        => $parent['type'],
						'qty'         => 0,
					);
				}
				$parents[$pid]['qty'] += (float)$r['quantity'];
			}
			return array_values($parents);
		}

		/* The /components or /boms edit URL for a part (kits live under /boms). */
		function wheeliams_part_edit_url($id, $type){
			return ($type === 'products')
				? '/boms/?type=products&edit=1&id='.(int)$id
				: '/components/?type='.rawurlencode((string)$type).'&edit=1&id='.(int)$id;
		}

	/* A panel on the Manage Stock screen listing the part's PDF drawing(s), viewable
	 * inline via the download proxy (read-only lister; no Drive mutation on stock views). */
	function wheeliams_component_drawings_panel($componentID){
		$Components = new Wheeliams_Components();
		$c = $Components->component($componentID);
		if(!$c) return;
		$code = htmlspecialchars($c['partCode'], ENT_QUOTES);
		$dt   = htmlspecialchars(wheeliams_drive_type_for($c['partCode'], $c['type']), ENT_QUOTES);
		echo '<section class="flow no-print"><header><h2>Drawing</h2></header><article>';
		echo '<div id="stock-drawings">Loading drawing&hellip;</div>';
		echo '</article></section>';
		echo <<<JS
<script>
(function(){
	var box = document.getElementById('stock-drawings');
	fetch('/drive_files.php?productCode=' + encodeURIComponent('$code') + '&type=' + encodeURIComponent('$dt'))
		.then(function(r){ return r.json(); })
		.then(function(d){
			if(d.error){ box.textContent = d.error; return; }
			var pdfs = (d.files || []).filter(function(f){ return /\.pdf$/i.test(f.name); });
			if(!pdfs.length){ box.textContent = 'No PDF drawing attached.'; return; }
			box.innerHTML = pdfs.map(function(f){
				var id = encodeURIComponent(f.id);
				return '<p><a href="/drive_download.php?id=' + id + '&inline=1" target="_blank" rel="noopener">View ' + f.name + '</a> '
					 + '<a href="/drive_download.php?id=' + id + '" download="' + f.name + '" class="button small subtle">Download</a></p>';
			}).join('');
		})
		.catch(function(){ box.textContent = 'Error loading drawing.'; });
})();
</script>
JS;
	}

	/*
	 * "Quick Import" panel for a BOM page. The user pastes tab-separated rows
	 * from their BOM spreadsheet; the panel previews them (matching each part
	 * number to the database and flagging any that don't exist) and, only when
	 * every line matches, imports them as BOM lines. Talks to /bom_import.php.
	 */
	function wheeliams_bom_import_panel($kitID, $type){
		$kitID = (int)$kitID;
		$type  = ($type === 'products') ? 'products' : 'manufactured';
		echo '<section id="bom-import" class="bom-import flow" data-kit="'.$kitID.'" data-type="'.$type.'">';
		echo '<header><h2>Quick Import</h2></header>';
		echo '<article class="flow">';
		echo '<p class="muted">Paste rows copied from your BOM spreadsheet &mdash; Part Number, Description and Qty columns. Every part number must already exist in the database.</p>';
		echo '<textarea class="bi-input" rows="6" placeholder="Paste your rows here&hellip;"></textarea>';
		echo '<div><button type="button" class="button primary bi-preview">Preview</button></div>';
		echo '<div class="bi-result" hidden></div>';
		echo '</article>';
		echo '</section>';
		echo <<<'JS'
<script>
(function(){
	var box = document.getElementById('bom-import');
	if(!box || box.dataset.wired) return;
	box.dataset.wired = '1';
	var kitID = box.dataset.kit, type = box.dataset.type;
	var ta        = box.querySelector('.bi-input');
	var previewBtn= box.querySelector('.bi-preview');
	var result    = box.querySelector('.bi-result');
	var columns   = [];

	function esc(s){ return (window.escapeHtml ? escapeHtml(String(s)) : String(s)); }

	function post(action, extra){
		var fd = new FormData();
		fd.append('action', action);
		fd.append('kitID', kitID);
		fd.append('type', type);
		fd.append('data', ta.value);
		if(extra){ Object.keys(extra).forEach(function(k){ if(extra[k] !== null && extra[k] !== undefined) fd.append(k, extra[k]); }); }
		return fetch('/bom_import.php', { method:'POST', body:fd }).then(function(r){ return r.json().then(function(j){ return { status:r.status, body:j }; }); });
	}

	function mappingFromControls(){
		var hdr  = box.querySelector('.bi-header');
		var part = box.querySelector('.bi-col-part');
		var desc = box.querySelector('.bi-col-desc');
		var qty  = box.querySelector('.bi-col-qty');
		return {
			has_header: (hdr && hdr.checked) ? 1 : 0,
			part_col: part ? part.value : '',
			desc_col: desc ? desc.value : '',
			qty_col:  qty  ? qty.value  : ''
		};
	}

	function columnSelect(cls, selectedIdx, allowNone){
		var s = '<select class="'+cls+'">';
		if(allowNone) s += '<option value="">(none)</option>';
		columns.forEach(function(label, i){
			s += '<option value="'+i+'"'+(i === selectedIdx ? ' selected' : '')+'>'+esc(label)+'</option>';
		});
		return s + '</select>';
	}

	function render(d){
		columns = d.columns || [];
		var m = d.mapping || {};
		var html = '';

		html += '<div class="bi-mapping">';
		html += '<label><input type="checkbox" class="bi-header"'+(d.hasHeader ? ' checked' : '')+'> First row is a header</label>';
		html += '<div class="bi-map-row"><span>Part Number</span>'+columnSelect('bi-col-part', m.part, false)+'</div>';
		html += '<div class="bi-map-row"><span>Description</span>'+columnSelect('bi-col-desc', m.desc, true)+'</div>';
		html += '<div class="bi-map-row"><span>Quantity</span>'+columnSelect('bi-col-qty', m.qty, false)+'</div>';
		html += '</div>';

		var lines = d.lines || [];
		html += '<div class="table-container compact"><table><thead class="first-row">'
			 + '<th>#</th><th>Part Number</th><th>Description</th><th>Qty</th><th>Status</th></thead><tbody>';
		lines.forEach(function(l){
			var cls = l.status === 'error' ? ' class="bi-error"' : '';
			var icon = l.status === 'error' ? '&#10007; ' : '&#10003; ';
			html += '<tr'+cls+'><td>'+l.row+'</td><td>'+esc(l.partNumber)+'</td><td>'+esc(l.description)+'</td><td>'+esc(l.quantity)+'</td>'
				 + '<td>'+icon+esc(l.message || (l.status === 'ok' ? 'OK' : ''))+'</td></tr>';
		});
		html += '</tbody></table></div>';

		if(d.errorCount > 0){
			html += '<p class="alert error">'+d.errorCount+' line(s) can&rsquo;t be imported &mdash; fix or remove the highlighted rows. Nothing is imported until every line matches.</p>';
		}else{
			html += '<p class="alert success">'+d.okCount+' line(s) ready to import.</p>';
		}
		html += '<div><button type="button" class="button primary bi-import"'+(d.canImport ? '' : ' disabled')+'>Import '+d.okCount+' line(s)</button></div>';

		result.innerHTML = html;
		result.hidden = false;

		box.querySelectorAll('.bi-header, .bi-col-part, .bi-col-desc, .bi-col-qty').forEach(function(el){
			el.addEventListener('change', doPreview);
		});
		var imp = box.querySelector('.bi-import');
		if(imp) imp.addEventListener('click', doImport);
	}

	function doPreview(useMapping){
		if(!ta.value.trim()){ result.hidden = true; return; }
		previewBtn.disabled = true;
		var extra = (useMapping === true) ? mappingFromControls() : null;
		post('preview', extra).then(function(res){
			previewBtn.disabled = false;
			if(res.body.error){ result.hidden = false; result.innerHTML = '<p class="alert error">'+esc(res.body.error)+'</p>'; return; }
			render(res.body);
		}).catch(function(){ previewBtn.disabled = false; result.hidden = false; result.innerHTML = '<p class="alert error">Could not read the pasted data.</p>'; });
	}

	function doImport(){
		var imp = box.querySelector('.bi-import');
		if(imp) imp.disabled = true;
		post('import', mappingFromControls()).then(function(res){
			if(res.body.ok){
				result.innerHTML = '<p class="alert success">Imported '+res.body.total+' line(s) ('+res.body.added+' added, '+res.body.updated+' updated). Reloading&hellip;</p>';
				setTimeout(function(){ location.reload(); }, 900);
				return;
			}
			if(imp) imp.disabled = false;
			if(res.body.lines){ render({ columns: columns, hasHeader: (box.querySelector('.bi-header')||{}).checked, mapping: mappingFromControls2(), lines: res.body.lines, okCount: (res.body.lines.length - (res.body.errorCount||0)), errorCount: res.body.errorCount||0, canImport:false }); }
			result.insertAdjacentHTML('afterbegin', '<p class="alert error">'+esc(res.body.error || 'Import failed.')+'</p>');
		}).catch(function(){ if(imp) imp.disabled = false; });
	}

	// Map current control values back to numeric indexes for a re-render.
	function mappingFromControls2(){
		var m = mappingFromControls();
		return { part: m.part === '' ? null : parseInt(m.part,10), desc: m.desc === '' ? null : parseInt(m.desc,10), qty: m.qty === '' ? null : parseInt(m.qty,10) };
	}

	previewBtn.addEventListener('click', function(){ doPreview(false); });
})();
</script>
JS;
	}

	function wheeliams_stock_movements_table($componentID){
		$Stock = new Wheeliams_Stock();
		$rows = $Stock->movements($componentID);
		if(!$rows) return;
		echo '<h2>Recent Movements</h2>';
		echo '<div class="table-container compact"><table class="">';
		echo '<tr class="first-row"><th>Date</th><th>Change</th><th>Reason</th><th>Note</th><th>User</th></tr>';
		foreach($rows as $m){
			$q = (float)$m['qty'];
			$user = $m['staff_name'] ?: ($m['memberEmail'] ?: '—');
			echo '<tr>';
			echo '<td>'.htmlspecialchars($m['created_at']).'</td>';
			echo '<td>'.($q > 0 ? '+' : '').wheeliams_num($q).'</td>';
			echo '<td>'.htmlspecialchars(str_replace('_', ' ', $m['reason'])).'</td>';
			echo '<td>'.htmlspecialchars($m['note']).'</td>';
			echo '<td>'.htmlspecialchars($user).'</td>';
			echo '</tr>';
		}
		echo '</table></div>';
	}

	/*
	 * Unified Stock Control screen: one searchable table of every part. DataTables
	 * search/sort IS the look-up; the per-row Manage link opens that part's stock
	 * detail (level form + summary + used-on + drawing + movements). Replaces the
	 * old separate Manage / Look-up / Report screens.
	 */
	function wheeliams_stock_table($type=null){
		$Stock = new Wheeliams_Stock();
		$rows = $Stock->report($type);
		if(!$rows){ echo '<p>No items found.</p>'; return; }

		$data = array();
		foreach($rows as $r){
			if(empty($r['partCode'])) continue;
			$dyn = json_decode($r['dynamicFields'], true) ?: array();
			$usedOn = wheeliams_used_on($r['componentID']);
			$data[] = array(
				'id'          => (int)$r['componentID'],
				'type'        => $r['type'],
				'statusCode'  => $dyn['part_status_code'] ?? '',
				'partCode'    => $r['partCode'],
				'description' => $dyn['part_description'] ?? '',
				'usedOnCount' => count($usedOn),
				'usedOnSort'  => $usedOn ? $usedOn[0] : 'zzzz',
				'stock'       => (float)$r['current_level'],
				'uom'         => $dyn['unit_of_measure'] ?? '',
				'reorder'     => $dyn['reorder_quantity'] ?? '',
			);
		}
		usort($data, function($a, $b){
			$c = strcmp($a['usedOnSort'], $b['usedOnSort']);
			return $c !== 0 ? $c : strcmp($a['partCode'], $b['partCode']);
		});

		// Default to Part Code order (column 1) now that Part Status Code is column 0.
		echo '<div class="table-container compact"><table class="datatable" data-order=\'[[1,"asc"]]\'>';
		echo '<thead class="first-row"><th>Part Status Code</th><th>Part Code</th><th>Description</th><th>Used On</th><th>In Stock</th><th>UOM</th><th>Reorder Qty</th><th></th></thead><tbody>';
		foreach($data as $d){
			$edit   = wheeliams_part_edit_url($d['id'], $d['type']);
			$manage = '?component='.$d['id'];
			$usedCell = $d['usedOnCount']
				? '<a href="'.$manage.'#usedon">'.(int)$d['usedOnCount'].'</a>'
				: '&mdash;';
			echo '<tr>';
			echo '<td>'.htmlspecialchars($d['statusCode']).'</td>';
			echo '<td><a href="'.$edit.'">'.htmlspecialchars($d['partCode']).'</a></td>';
			echo '<td>'.htmlspecialchars($d['description']).'</td>';
			echo '<td data-order="'.(int)$d['usedOnCount'].'">'.$usedCell.'</td>';
			echo '<td>'.wheeliams_num($d['stock']).'</td>';
			echo '<td>'.htmlspecialchars($d['uom']).'</td>';
			echo '<td>'.htmlspecialchars($d['reorder']).'</td>';
			echo '<td><a href="'.$manage.'" class="button small">Manage</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/* "Used On" detail: the parent parts (and per-parent qty) that use this part. */
	function wheeliams_stock_used_on_panel($id){
		$parents = wheeliams_used_on_detail($id);
		echo '<section class="flow" id="usedon"><header><h2>Used On</h2></header><article>';
		if(!$parents){ echo '<p>Not used on any product or kit.</p>'; echo '</article></section>'; return; }
		echo '<div class="table-container compact"><table class="">';
		echo '<tr class="first-row"><th>Part Code</th><th>Description</th><th>Qty Used</th></tr>';
		foreach($parents as $p){
			$edit = wheeliams_part_edit_url($p['id'], $p['type']);
			echo '<tr>';
			echo '<td><a href="'.$edit.'">'.htmlspecialchars($p['partCode']).'</a></td>';
			echo '<td>'.htmlspecialchars($p['description']).'</td>';
			echo '<td>'.wheeliams_num($p['qty']).'</td>';
			echo '</tr>';
		}
		echo '</table></div></article></section>';
	}

	/* ---------------------------------------------------------------------
	 * BOM explosion viewer (Foundation B — Job Details, read-only)
	 * ------------------------------------------------------------------- */

	/*
	 * Render an indented multilevel BOM for a component (built for one unit).
	 * $editable adds Edit/Delete for this product's DIRECT BOM lines (level 1);
	 * $type is the BOM page type ('products'/'manufactured') for the edit links.
	 */
	function wheeliams_bom_explosion_table($componentID, $editable=false, $type=null, $showFiles=false){
		$Boms = new Wheeliams_Boms();
		$tree = $Boms->explode($componentID, 1);
		if(!$tree){ echo '<p>Component not found.</p>'; return; }
		if(empty($tree['children'])){ echo '<p>No BOM defined for this item.</p>'; return; }

		// Direct BOM lines in part-code order; the item itself is pinned on the top
		// line below. (No DataTables here — it would re-sort the whole table, pushing
		// the pinned top line into the middle and scrambling the multilevel indenting.)
		usort($tree['children'], function($a, $b){ return strnatcasecmp($a['partCode'], $b['partCode']); });

		// Process + supplier/cost columns are only shown on the editable (admin) BOM.
		$canCost = $editable && wheeliams_can_order();

		echo '<div class="table-container compact"><table class="bom-explosion">';
		echo '<thead class="first-row">';
		echo '<th>Part Code</th><th>Description</th><th>Qty</th><th>UOM</th><th>Material</th>';
		if($canCost){ echo '<th>Supplier</th><th>Unit Cost</th><th>Line Cost</th>'; }
		if($showFiles){ echo '<th class="no-print">Drawings</th>'; }
		if($editable){ echo '<th>Edit</th><th>Delete</th>'; }
		echo '</thead><tbody>';

		// Top line: the component itself with its own assigned cost, so the total includes
		// it and you can see at a glance whether the component has a cost of its own.
		echo '<tr class="bom-self first-line">';
		if($editable){
			// On the editable BOM, link the item itself back to its component entry.
			$selfUrl = wheeliams_part_edit_url($componentID, $tree['type']);
			echo '<td><strong><a href="'.$selfUrl.'">'.htmlspecialchars($tree['partCode']).'</a></strong></td>';
		}else{
			// Read-only (Job Details): the top row IS the current job — no self link.
			echo '<td><strong>'.htmlspecialchars($tree['partCode']).'</strong></td>';
		}
		echo '<td>'.htmlspecialchars($tree['description']).'</td>';
		echo '<td>'.wheeliams_num($tree['extended_qty']).'</td>';
		echo '<td>'.htmlspecialchars($tree['uom']).'</td>';
		echo '<td>'.htmlspecialchars($tree['generic_material']).'</td>';
		if($canCost){
			echo '<td>'.htmlspecialchars($tree['supplierName']).'</td>';
			echo '<td>'.((float)$tree['unit_cost'] ? '£'.number_format($tree['unit_cost'], 2) : 'no cost').'</td>';
			echo '<td>'.((float)$tree['line_cost'] ? '£'.number_format($tree['line_cost'], 2) : '').'</td>';
		}
		if($showFiles){ echo '<td class="no-print"></td>'; }
		if($editable){ echo '<td></td><td></td>'; }
		echo '</tr>';

		// Render the BOM contents (the component's materials/fasteners).
		foreach($tree['children'] as $child){
			wheeliams_bom_rows($child, $canCost, $editable, $type, $showFiles);
		}

		echo '</tbody>';
		if($canCost){
			// Total = the component's own cost + its rolled-up material/fastener cost.
			$rollup = (float)$tree['line_cost'] + wheeliams_bom_rollup($tree);
			$totalLabel = ($type === 'products') ? 'Total kit material cost' : 'Total material cost';
			echo '<tfoot><tr><th colspan="7" style="text-align:right">'.$totalLabel.'</th><th>£'.number_format($rollup, 2).'</th>';
			if($showFiles){ echo '<td class="no-print"></td>'; }
			if($editable){ echo '<td></td><td></td>'; }
			echo '</tr></tfoot>';
		}
		echo '</table></div>';
	}

	/* Recursively echo one BOM row per node, indented by depth (top-level BOM lines flush-left). */
	function wheeliams_bom_rows($node, $canCost, $editable=false, $type=null, $showFiles=false){
		$depth  = max(0, (int)$node['level'] - 1); // level 1 = direct BOM line = no indent
		$indent = str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', $depth);
		echo '<tr class="bom-level-'.$depth.'">';
		// Link each part code to its component page — the same on the editable BOM
		// and the read-only Job Details view.
		$clink = '/components/?type='.htmlspecialchars((string)$node['type']).'&edit=1&id='.(int)$node['componentID'];
		echo '<td>'.$indent.'<a href="'.$clink.'">'.htmlspecialchars($node['partCode']).'</a></td>';
		echo '<td>'.htmlspecialchars($node['description']).'</td>';
		echo '<td>'.wheeliams_num($node['extended_qty']).'</td>';
		echo '<td>'.htmlspecialchars($node['uom']).'</td>';
		echo '<td>'.htmlspecialchars($node['generic_material']).'</td>';
		if($canCost){
			// Supplier name, hyperlinked to their site when we have one (the "buy" link).
			$sup = htmlspecialchars($node['supplierName']);
			if(!empty($node['supplierUrl'])){
				$sup = '<a href="'.htmlspecialchars($node['supplierUrl']).'" target="_blank" rel="noopener">'.$sup.'</a>';
			}
			echo '<td>'.$sup.'</td>';
			echo '<td>'.($node['unit_cost'] ? '£'.number_format($node['unit_cost'], 2) : '').'</td>';
			echo '<td>'.($node['line_cost'] ? '£'.number_format($node['line_cost'], 2) : '').'</td>';
		}
		if($showFiles){
			$dt = wheeliams_drive_type_for($node['partCode'], $node['type']);
			echo '<td class="no-print"><button type="button" class="button small" onclick="wheeliamsJobFiles(\''.htmlspecialchars($node['partCode'], ENT_QUOTES).'\',\''.htmlspecialchars($dt, ENT_QUOTES).'\')">Files</button></td>';
		}
		if($editable){
			// Edit/Delete apply only to this product's own (direct) BOM lines.
			if((int)$node['level'] === 1 && !empty($node['bom_id'])){
				echo '<td><a href="/boms/component/?type='.htmlspecialchars((string)$type).'&edit=1&id='.(int)$node['parent_id'].'&component='.(int)$node['bom_id'].'">Edit</a></td>';
				echo '<td>';
				PerchSystem::set_var('component', $node['bom_id']);
				wheeliams_form('bom_delete_row.html');
				echo '</td>';
			}else{
				echo '<td></td><td></td>';
			}
		}
		echo '</tr>';
		foreach($node['children'] as $child){
			wheeliams_bom_rows($child, $canCost, $editable, $type, $showFiles);
		}
	}

	/* Rolled-up material cost: leaves contribute their line cost; assemblies sum their children. */

	/* A generic, labelled schematic of a rolled tube — shows what the bend
	   parameters (angle, radius, distance from short end, seam) mean. */
	function wheeliams_tube_schematic_svg(){
		return <<<'SVG'
<figure class="cr-schematic">
<svg viewBox="0 0 520 190" role="img" aria-label="Tube bend parameters diagram">
	<title>Tube bend parameters</title>
	<!-- tube path: short end, bend 1, mid, bend 2 -->
	<path d="M30,150 L150,150 Q190,150 190,110 L190,70 Q190,40 230,40 L430,40"
		  fill="none" stroke="#185FA5" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/>
	<!-- short end marker -->
	<circle cx="30" cy="150" r="5" fill="#d9534f"/>
	<text x="18" y="172" font-size="11" fill="#555">SHORT END</text>
	<!-- D1 distance -->
	<line x1="30" y1="168" x2="150" y2="168" stroke="#999" stroke-width="1"/>
	<text x="70" y="182" font-size="11" fill="#333">D1 (distance to bend 1)</text>
	<!-- bend 1 label -->
	<text x="150" y="128" font-size="11" fill="#333">BEND 1</text>
	<text x="150" y="142" font-size="10" fill="#777">A1 angle · R1 radius</text>
	<!-- bend 2 label -->
	<text x="235" y="28" font-size="11" fill="#333">BEND 2</text>
	<text x="235" y="16" font-size="10" fill="#777">A2 angle · R2 radius</text>
	<!-- D2 distance -->
	<line x1="30" y1="150" x2="30" y2="150" stroke="none"/>
	<text x="320" y="30" font-size="11" fill="#333">D2 (distance to bend 2, from short end)</text>
	<!-- seam note -->
	<text x="360" y="62" font-size="10" fill="#777">SEAM: up / down / any</text>
</svg>
<figcaption>Bend parameters: A = angle (°), R = radius (mm), D = distance from the short end (mm), plus spring-back and seam orientation.</figcaption>
</figure>
SVG;
	}

	/*
	 * Cutting & Rolling panel for a kit/component BOM — a tube-focused, mobile
	 * friendly view of the tubes in this BOM, with add-standard / add-manual and
	 * per-line length editing. Tube costs/lengths come from the exploded tree so
	 * they match the BOM exactly. Straight tubes are listed first, then rolled.
	 */
	/* Walk an exploded tree collecting tube nodes. Tubes added directly to this
	   BOM go in $direct; tubes that belong to a child component are grouped under
	   that component in $byComponent (so a kit shows its components' tubes too). */
	function wheeliams_cr_collect($node, &$direct, &$byComponent, $isRoot){
		foreach((array)($node['children'] ?? array()) as $child){
			if(($child['type'] ?? '') === 'tube'){
				if($isRoot){
					$direct[] = $child;
				}else{
					$pid = (int)$node['componentID'];
					if(!isset($byComponent[$pid])){
						$byComponent[$pid] = array('node' => $node, 'tubes' => array());
					}
					$byComponent[$pid]['tubes'][] = $child;
				}
			}else{
				wheeliams_cr_collect($child, $direct, $byComponent, false);
			}
		}
	}

	/* Render one tube card. $opts: editable, canCost, editUrl, editLabel, indent. */
	function wheeliams_cr_card($n, $d, $source, $opts){
		$rolled  = !empty($n['tube_is_rolled']);
		$canCost = !empty($opts['canCost']);
		$shapeImg = wheeliams_tube_shape_image($d);
		echo '<div class="cr-card'.(!empty($opts['indent']) ? ' cr-indent' : '').'">';
		echo '<div class="cr-card-head"><span class="cr-type">'.htmlspecialchars(wheeliams_tube_shape_label($d)).'</span> '
			.'<strong>'.htmlspecialchars($n['partCode']).'</strong> <span class="cr-source">'.htmlspecialchars($source).'</span></div>';
		// The diagram for this tube's shape (replaces the old generic schematic).
		if($shapeImg !== ''){
			echo '<div class="cr-diagram"><img src="'.htmlspecialchars($shapeImg).'" alt="'.htmlspecialchars(wheeliams_tube_shape_label($d)).'"></div>';
		}
		echo '<dl class="cr-fields">';
		echo '<dt>Description</dt><dd>'.htmlspecialchars($d['tube_description'] ?? '').'</dd>';
		echo '<dt>Raw Material</dt><dd>'.htmlspecialchars($n['generic_material'] ?? '').'</dd>';
		echo '<dt>Length</dt><dd>'.wheeliams_num($n['tube_length']).' mm</dd>';
		echo '<dt>Qty</dt><dd>'.wheeliams_num($n['extended_qty']).'</dd>';
		if($rolled){
			echo '<dt>Seam</dt><dd>'.htmlspecialchars($d['seam_orientation'] ?? 'ANY').'</dd>';
			echo '<dt>Bend 1</dt><dd>A'.htmlspecialchars($d['bend1_angle'] ?? '').'&deg; R'.htmlspecialchars($d['bend1_radius'] ?? '').' D'.htmlspecialchars($d['bend1_distance'] ?? '').' SB'.htmlspecialchars($d['bend1_springback'] ?? '').'</dd>';
			if(($d['bend2_angle'] ?? '') !== '' || ($d['bend2_radius'] ?? '') !== '' || ($d['bend2_distance'] ?? '') !== ''){
				echo '<dt>Bend 2</dt><dd>A'.htmlspecialchars($d['bend2_angle'] ?? '').'&deg; R'.htmlspecialchars($d['bend2_radius'] ?? '').' D'.htmlspecialchars($d['bend2_distance'] ?? '').' SB'.htmlspecialchars($d['bend2_springback'] ?? '').'</dd>';
			}
		}
		if($canCost){
			echo '<dt>Line Cost</dt><dd>'.((float)$n['line_cost'] ? '&pound;'.number_format($n['line_cost'], 2) : '&mdash;').'</dd>';
		}
		echo '</dl>';
		echo '<div class="cr-actions">';
		// Length is fixed in the standard tube now — change it via "Edit standard
		// tube", not here (no per-line length edit).
		if(!empty($opts['editUrl'])){
			echo '<a class="button small subtle" href="'.$opts['editUrl'].'">'.htmlspecialchars($opts['editLabel'] ?? 'Edit').'</a>';
		}
		if(!empty($opts['editable']) && !empty($n['bom_id'])){
			PerchSystem::set_var('component', $n['bom_id']);
			wheeliams_form('bom_delete_row.html');
		}
		echo '</div>';
		echo '</div>';
	}

	/*
	 * Cutting & Rolling panel for a kit/component BOM — a tube-focused, mobile
	 * friendly view. Shows tubes added directly to this BOM (editable here) plus
	 * tubes inherited from child components, grouped and indented under each
	 * component (edited on that component — associative). Straight tubes first.
	 */
	function wheeliams_cutting_rolling_panel($kitID, $type){
		$Boms       = new Wheeliams_Boms();
		$Components  = new Wheeliams_Components();
		$canCost    = wheeliams_can_order();

		$tree = $Boms->explode((int)$kitID, 1);
		$direct = array(); $byComponent = array();
		if($tree){ wheeliams_cr_collect($tree, $direct, $byComponent, true); }

		$sortTubes = function(&$arr){
			usort($arr, function($a, $b){
				$ar = !empty($a['tube_is_rolled']); $br = !empty($b['tube_is_rolled']);
				if($ar !== $br) return $ar ? 1 : -1;
				return strnatcasecmp($a['partCode'], $b['partCode']);
			});
		};
		$sortTubes($direct);

		echo '<style>
		.cr-add{margin:0 0 1.2rem;max-width:460px}
		.cr-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:1rem;margin:1rem 0}
		.cr-card{border:1px solid #d4d9e0;border-radius:10px;padding:.8rem;background:#fff}
		.cr-card.cr-indent{border-left:3px solid #185FA5}
		.cr-card-head{display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;margin-bottom:.4rem}
		.cr-card-head .cr-type{font-size:.68rem;font-weight:700;letter-spacing:.03em;text-transform:uppercase;background:#eef2f7;color:#185FA5;padding:.15rem .5rem;border-radius:999px}
		.cr-card-head strong{font-size:.82rem}
		.cr-card-head .cr-source{font-size:.62rem;color:#8a94a2;margin-left:auto}
		.cr-diagram{text-align:center;margin:.2rem 0 .6rem}
		.cr-diagram img{max-width:190px;width:100%;height:auto}
		.cr-fields{display:grid;grid-template-columns:auto 1fr;gap:.12rem .6rem;margin:0}
		.cr-fields dt{font-weight:600;color:#5b6572;font-size:.78rem}
		.cr-fields dd{margin:0;font-size:.84rem}
		.cr-actions{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.6rem;align-items:center}
		.cr-group{margin:1.2rem 0}
		.cr-group-head{font-size:.9rem;margin:.5rem 0}
		.cr-count{color:#5b6572;font-size:.85rem}
		</style>';

		// Assign a standard tube. Length & bend profile come from the chosen tube;
		// only the quantity is set here (all tubes are standard tubes now).
		echo '<div class="cr-add"><h3>Assign a tube</h3>';
		wheeliams_form('bom_tubes.html');
		echo '</div>';

		// Total tube count across direct + inherited.
		$totalQty = 0;
		foreach($direct as $n){ $totalQty += (float)$n['extended_qty']; }
		foreach($byComponent as $g){ foreach($g['tubes'] as $n){ $totalQty += (float)$n['extended_qty']; } }
		echo '<p class="cr-count">['.wheeliams_num($totalQty).'] tube'.($totalQty == 1 ? '' : 's').' in this cutting list.</p>';

		if(!$direct && !$byComponent){
			echo '<p>No tubes added yet.</p>';
		}else{
			echo '<div class="cr-list">';
			// Returning here after editing a standard tube on its own page.
			$returnUrl = '/boms/?type='.rawurlencode($type).'&edit=1&id='.(int)$kitID.'&tab=cutting';
			foreach($direct as $n){
				$comp = $Components->component($n['componentID']);
				$d    = $comp ? (json_decode($comp['dynamicFields'], true) ?: array()) : array();
				wheeliams_cr_card($n, $d, 'STANDARD', array(
					'editable' => true,
					'canCost'  => $canCost,
					'editUrl'  => '/components/?type=tube&edit=1&id='.(int)$n['componentID'].'&return='.rawurlencode($returnUrl),
					'editLabel'=> 'Edit standard tube',
				));
			}
			echo '</div>';

			// Tubes inherited from child components — grouped, read-only (edit on the component).
			foreach($byComponent as $pid => $g){
				$tubes = $g['tubes']; $sortTubes($tubes);
				echo '<div class="cr-group">';
				echo '<h3 class="cr-group-head">From component '.htmlspecialchars($g['node']['partCode'])
					.' <span class="muted">'.htmlspecialchars($g['node']['description'] ?? '').'</span></h3>';
				echo '<div class="cr-list">';
				foreach($tubes as $n){
					$comp = $Components->component($n['componentID']);
					$d    = $comp ? (json_decode($comp['dynamicFields'], true) ?: array()) : array();
					wheeliams_cr_card($n, $d, 'COMPONENT', array(
						'editable' => false,
						'canCost'  => $canCost,
						'indent'   => true,
						'editUrl'  => '/boms/?type=manufactured&edit=1&id='.$pid.'&tab=cutting',
						'editLabel'=> 'Edit on component',
					));
				}
				echo '</div></div>';
			}
		}

	}

	function wheeliams_bom_rollup($node){
		if(empty($node['children'])){
			return (float)$node['line_cost'];
		}
		$sum = 0;
		foreach($node['children'] as $child){
			$sum += wheeliams_bom_rollup($child);
		}
		return $sum;
	}

	/* ---------------------------------------------------------------------
	 * Order Analysis (Phase 3)
	 * ------------------------------------------------------------------- */

	/*
	 * Shopify GraphQL Admin API call. Delegates to the shared helper in
	 * /shopify-graphql.php, which handles the Dev Dashboard client-credentials
	 * token (fetched + cached, ~24h) and secrets.php config in one place.
	 */
	function wheeliams_shopify_graphql($query, $variables = array()){
		include_once $_SERVER['DOCUMENT_ROOT'].'/shopify-graphql.php';
		return wheeliams_shopify_gql($query, $variables);
	}

	/*
	 * Saleable products currently on order, from Shopify open orders.
	 * Matches each order line to a Perch component by partCode == line SKU.
	 * Returns [componentID => ['component'=>row, 'qty'=>fulfillable qty on order]].
	 * Uses the GraphQL Admin API (REST orders endpoint is deprecated); paginates
	 * open orders and reads each line's unfulfilledQuantity (≈ REST fulfillable_quantity).
	 */
	function wheeliams_demand_on_order(){
		$Components = new Wheeliams_Components();
		$demand = array();

		$query = <<<'GRAPHQL'
query($cursor: String) {
  orders(first: 15, after: $cursor, query: "status:open", sortKey: CREATED_AT) {
    pageInfo { hasNextPage endCursor }
    edges {
      node {
        lineItems(first: 50) {
          edges {
            node {
              sku
              unfulfilledQuantity
            }
          }
        }
      }
    }
  }
}
GRAPHQL;

		$cursor = null;
		$guard = 0; // hard stop against runaway pagination
		do{
			$res = wheeliams_shopify_graphql($query, array('cursor' => $cursor));
			$orders = $res['data']['orders'] ?? null;
			if(!$orders) break; // token/query error → return whatever we have

			foreach(($orders['edges'] ?? array()) as $edge){
				foreach(($edge['node']['lineItems']['edges'] ?? array()) as $liEdge){
					$item = $liEdge['node'];
					$qty = (float)($item['unfulfilledQuantity'] ?? 0);
					if($qty <= 0) continue;
					$sku = trim($item['sku'] ?? '');
					if($sku === '') continue;

					$c = $Components->bySku($sku); // match by SKU (first 8 chars = part-code base)
					if(!$c) continue;

					$id = (int)$c['perch3_wheeliams_componentID'];
					if(!isset($demand[$id])){
						$demand[$id] = array('component' => $c, 'qty' => 0);
					}
					$demand[$id]['qty'] += $qty;
				}
			}

			$hasNext = !empty($orders['pageInfo']['hasNextPage']);
			$cursor  = $orders['pageInfo']['endCursor'] ?? null;
		}while($hasNext && $cursor && ++$guard < 200);

		return $demand;
	}

	/*
	 * Round a required quantity up to the nearest batch-rounding multiple.
	 * Excel: IF((INT(QT/BRQ))*BRQ=QT, QT, (INT(QT/BRQ))*BRQ+BRQ)  ==  ceil(QT/BRQ)*BRQ
	 * A BRQ of 0 or 1 leaves the quantity unchanged.
	 */
	function wheeliams_batch_round($qt, $brq){
		$qt = (float)$qt;
		$brq = (float)$brq;
		if($brq <= 0) return $qt;
		return ceil($qt / $brq) * $brq;
	}

	/* Render the reorder list for a run, with editable Actual Order Quantity (AQ). */
	function wheeliams_reorder_list_table($runID){
		$Analysis = new Wheeliams_Analysis();
		$lines = $Analysis->lines($runID);
		if(!$lines){ echo '<p>No components were flagged for reorder in this run.</p>'; return; }
		echo '<div class="table-container compact">';
		echo '<section>';
		echo '<form method="post" action="/reorder/" class="flow">';
		echo '<input type="hidden" name="action" value="update_aq">';
		echo '<input type="hidden" name="run" value="'.(int)$runID.'">';
		echo '<div class="table-container"><table class="datatable">';
		echo '<thead class="first-row">';
		echo '<th>Supplier</th><th>Part Code</th><th>Description</th><th>Used On</th><th>Type</th><th>Process</th><th title="Qty needed to build the open orders">Demand</th><th title="Stock on hand when the analysis ran">In Stock</th><th title="Suggested order to bring stock up to the minimum level">Order Qty</th><th>UOM</th><th>Order Qty (AQ)</th>';
		echo '</thead><tbody>';
		foreach($lines as $line){
			echo '<tr>';
			echo '<td>'.htmlspecialchars($line['supplierName'] ?: '—').'</td>';
			$clink = '/components/?type='.htmlspecialchars((string)$line['type']).'&edit=1&id='.(int)$line['componentID'];
			echo '<td><a href="'.$clink.'">'.htmlspecialchars($line['partCode']).'</a></td>';
			echo '<td>'.htmlspecialchars($line['description']).'</td>';
			echo '<td>'.htmlspecialchars($line['used_on']).'</td>';
			echo '<td>'.htmlspecialchars($line['type']).'</td>';
			echo '<td>'.htmlspecialchars($line['process_type']).'</td>';
			echo '<td>'.wheeliams_num($line['demand_qty'] ?? 0).'</td>';
			echo '<td>'.wheeliams_num($line['in_stock'] ?? 0).'</td>';
			echo '<td>'.wheeliams_num($line['total_qty']).'</td>';
			echo '<td>'.htmlspecialchars($line['uom']).'</td>';
			echo '<td><input type="text" name="aq['.(int)$line['perch3_wheeliams_reorder_lineID'].']" value="'.htmlspecialchars(wheeliams_num($line['actual_qty'])).'" size="8" inputmode="decimal"></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<footer><button type="submit" class="button primary">Save order quantities</button></footer>';
		echo '</form>';
		echo '</section>';
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Order emails (Phase 3 — templates + preview, no sending yet)
	 * ------------------------------------------------------------------- */

	function wheeliams_email_templates(){
		$Templates = new Wheeliams_Email_Templates();
		return $Templates->all();
	}

	/* Replace {PLACEHOLDER} tokens in a string. */
	function wheeliams_render_placeholders($text, $vars){
		if($text === null) return '';
		// Conditional blocks: {IF_FLAG}...{/IF_FLAG}. Kept when the FLAG var is
		// truthy, removed entirely otherwise — e.g. an attachments note that should
		// only appear when files are actually attached ({IF_ATTACHMENTS}...).
		$text = preg_replace_callback('/\{IF_([A-Z0-9_]+)\}(.*?)\{\/IF_\1\}/s', function($m) use ($vars){
			return !empty($vars[$m[1]]) ? $m[2] : '';
		}, $text);
		foreach($vars as $k => $v){
			if(is_bool($v)) continue; // flags drive {IF_...} blocks only, not substitution
			$text = str_replace('{'.$k.'}', $v, $text);
		}
		return $text;
	}

	/* ---------------------------------------------------------------------
	 * Job notes — free-text staff notes per job (keyed by the job's
	 * componentID), shown on the read-only /job/ page. Any logged-in staff
	 * member can record queries / information about a job.
	 * ------------------------------------------------------------------- */
	function wheeliams_job_notes_install(){
		$db = PerchDB::fetch();
		$db->execute("CREATE TABLE IF NOT EXISTS perch3_wheeliams_job_notes (
			jobID INT UNSIGNED NOT NULL,
			notes TEXT,
			updated_at DATETIME DEFAULT NULL,
			updated_by INT UNSIGNED DEFAULT NULL,
			PRIMARY KEY (jobID)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	function wheeliams_job_note($jobID){
		wheeliams_job_notes_install();
		$db = PerchDB::fetch();
		return $db->get_row('SELECT * FROM perch3_wheeliams_job_notes WHERE jobID='.(int)$jobID);
	}

	function wheeliams_job_note_save($jobID, $notes, $memberID){
		wheeliams_job_notes_install();
		$db    = PerchDB::fetch();
		$jobID = (int)$jobID;
		$now   = date('Y-m-d H:i:s');
		if($db->get_row('SELECT jobID FROM perch3_wheeliams_job_notes WHERE jobID='.$jobID)){
			$db->update('perch3_wheeliams_job_notes', array('notes' => $notes, 'updated_at' => $now, 'updated_by' => (int)$memberID), 'jobID', $jobID);
		}else{
			$db->insert('perch3_wheeliams_job_notes', array('jobID' => $jobID, 'notes' => $notes, 'updated_at' => $now, 'updated_by' => (int)$memberID));
		}
	}

	/* ---------------------------------------------------------------------
	 * Workshop notes — per-BOM (kit/component) production notes, shown on the
	 * Workshop Notes tab of the BOM page. Keyed by the part's componentID.
	 * ------------------------------------------------------------------- */
	function wheeliams_workshop_notes_install(){
		$db = PerchDB::fetch();
		$db->execute("CREATE TABLE IF NOT EXISTS perch3_wheeliams_workshop_notes (
			bomID INT UNSIGNED NOT NULL,
			notes TEXT,
			updated_at DATETIME DEFAULT NULL,
			updated_by INT UNSIGNED DEFAULT NULL,
			PRIMARY KEY (bomID)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	function wheeliams_workshop_note($bomID){
		wheeliams_workshop_notes_install();
		$db = PerchDB::fetch();
		return $db->get_row('SELECT * FROM perch3_wheeliams_workshop_notes WHERE bomID='.(int)$bomID);
	}

	function wheeliams_workshop_note_save($bomID, $notes, $memberID){
		wheeliams_workshop_notes_install();
		$db    = PerchDB::fetch();
		$bomID = (int)$bomID;
		$now   = date('Y-m-d H:i:s');
		if($db->get_row('SELECT bomID FROM perch3_wheeliams_workshop_notes WHERE bomID='.$bomID)){
			$db->update('perch3_wheeliams_workshop_notes', array('notes' => $notes, 'updated_at' => $now, 'updated_by' => (int)$memberID), 'bomID', $bomID);
		}else{
			$db->insert('perch3_wheeliams_workshop_notes', array('bomID' => $bomID, 'notes' => $notes, 'updated_at' => $now, 'updated_by' => (int)$memberID));
		}
	}

	/* The Workshop Notes tab content: free-text notes + a Drive photo gallery. */
	function wheeliams_workshop_notes_panel($bomID, $partCode, $type){
		$note = wheeliams_workshop_note($bomID);
		echo '<section class="flow"><header><h2>Notes</h2></header><article>';
		PerchSystem::set_var('bomID', $bomID);
		PerchSystem::set_var('notes', $note['notes'] ?? '');
		wheeliams_form('workshop_notes.html');
		if($note && !empty($note['updated_at'])){
			echo '<p class="muted"><small>Last updated '.htmlspecialchars(date('d/m/y H:i', strtotime($note['updated_at']))).'</small></p>';
		}
		echo '</article></section>';

		// Photos stored in the part's Drive folder (WORKSHOP NOTES area), shown inline.
		$driveType = wheeliams_drive_type_for($partCode, ($type === 'products') ? 'manufactured' : $type);
		$canEdit   = wheeliams_can_order() ? 'true' : 'false';
		echo '<section class="flow"><header><h2>Photos</h2></header><article>';
		echo '<div id="workshop-photos"></div>';
		echo '<script>wheeliamsWorkshopPhotos("workshop-photos", '
			.json_encode($partCode).', '.json_encode($driveType).', '.$canEdit.');</script>';
		echo '</article></section>';
	}

	/* Seed the Tube Descriptions settings list with the client's standard set (once).
	   Idempotent — only inserts when the list is currently empty. */
	function wheeliams_seed_tube_descriptions(){
		$db = PerchDB::fetch();
		$row = $db->get_row("SELECT perch3_wheeliams_settings_inputID FROM perch3_wheeliams_settings_inputs WHERE type='tube-description' LIMIT 1");
		if($row) return;
		$values = array(
			'BACKRACK RAIL – NARROW',
			'BACKRACK RAIL - WIDE',
			'LADDER RAIL – CRANKED TYPE A',
			'LADDER RAIL – CRANKED TYPE B',
			'LADDER RAIL – CRANKED TYPE C',
			'LADDER RAIL – CRANKED TYPE D',
			'LADDER RAIL – STRAIGHT',
			'LADDER RAIL – STRAIGHT+90 BEND',
			'LADDER RUNG – SHORT',
			'LADDER RUNG – STANDARD',
			'WHEEL CARRIER – TUBE A',
			'WHEEL CARRIER – TUBE B',
			'WHEEL CARRIER – TUBE C',
			'WHEEL CARRIER – TUBE D',
		);
		$Settings = new Wheeliams_Settings_Inputs();
		foreach($values as $v){
			$Settings->create(array(
				'type'          => 'tube-description',
				'userID'        => 0,
				'dynamicFields' => json_encode(array('description' => $v)),
			));
		}
	}

	/* Sequential PO / enquiry numbers (0001-9999, never reset). */
	function wheeliams_counters_install(){
		$db = PerchDB::fetch();
		$db->execute("CREATE TABLE IF NOT EXISTS perch3_wheeliams_counters (
			ckey VARCHAR(32) NOT NULL,
			cval INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (ckey)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	/* The next order number WITHOUT consuming it (preview only). */
	function wheeliams_peek_number($isPO){
		wheeliams_counters_install();
		$db  = PerchDB::fetch();
		$key = $isPO ? 'po' : 'enquiry';
		$row = $db->get_row('SELECT cval FROM perch3_wheeliams_counters WHERE ckey='.$db->pdb($key));
		$next = ($row ? (int)$row['cval'] : 0) + 1;
		return ($isPO ? 'PO' : 'ENQ').str_pad($next, 4, '0', STR_PAD_LEFT);
	}

	/* Consume and return the next order number (used when an order is saved). */
	function wheeliams_consume_number($isPO){
		wheeliams_counters_install();
		$db  = PerchDB::fetch();
		$key = $isPO ? 'po' : 'enquiry';
		$row = $db->get_row('SELECT cval FROM perch3_wheeliams_counters WHERE ckey='.$db->pdb($key));
		if($row){
			$next = (int)$row['cval'] + 1;
			$db->execute('UPDATE perch3_wheeliams_counters SET cval='.(int)$next.' WHERE ckey='.$db->pdb($key));
		}else{
			$next = 1;
			$db->insert('perch3_wheeliams_counters', array('ckey' => $key, 'cval' => 1));
		}
		return ($isPO ? 'PO' : 'ENQ').str_pad($next, 4, '0', STR_PAD_LEFT);
	}

	/*
	 * Per-series part number.
	 *
	 * Manufactured components/kits are all stored in the one components table, so
	 * their old part number (the auto-increment row id) jumped every time ANY item
	 * — a fastener, raw material, or a component in another series — was added. The
	 * client expects each series (prefix + component type, e.g. "A02", "A06") to
	 * increment on its own: 0001, 0002, 0003 …
	 *
	 * We keep a counter per series in perch3_wheeliams_counters, keyed 'part:<series>'.
	 * On first use the counter is SEEDED from the highest number already present in
	 * that series (under the old row-id scheme) so new parts carry on from where the
	 * series currently sits rather than colliding with existing codes. At go-live the
	 * client can re-import their real index and reset the counter (UPDATE the row) so
	 * each series restarts at the correct number.
	 *
	 * Returns the next sequential number as a zero-padded 4-digit string.
	 */
	function wheeliams_consume_part_number($prefix=null, $componentType=null){
		// Part numbers are a SINGLE GLOBAL sequence across ALL manufactured parts —
		// the A02 / A06 / A11 … prefix is a category, NOT a separate number space.
		// So the next number is one more than the highest number used by ANY
		// manufactured part, which means AUTO never reuses a number already taken
		// under another prefix (the bug the client hit: A02 got 1535, but 1535 was
		// already A06-1535). The prefix/type args are unused now — kept so the
		// existing call sites don't need changing.
		$db     = PerchDB::fetch();
		$maxRow = $db->get_row(
			"SELECT MAX(CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(partCode,'-',2),'-',-1) AS UNSIGNED)) AS m "
			."FROM perch3_wheeliams_components WHERE type='manufactured'");
		$next = (($maxRow && $maxRow['m'] !== null) ? (int)$maxRow['m'] : 0) + 1;
		return str_pad($next, 4, '0', STR_PAD_LEFT);
	}

	/* Does a part number already exist on any manufactured part (any prefix)?
	   Returns the conflicting part code, or null. Optionally excludes one row (for
	   edits). Part numbers are globally unique for new parts; only legacy LH/RH
	   pairs historically share a number, which is why edits only check on change. */
	function wheeliams_part_number_conflict($number, $excludeID=0){
		$db  = PerchDB::fetch();
		$n   = (int)$number;
		$sql = "SELECT partCode FROM perch3_wheeliams_components WHERE type='manufactured' "
			 . "AND CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(partCode,'-',2),'-',-1) AS UNSIGNED) = ".$n;
		if((int)$excludeID){ $sql .= " AND perch3_wheeliams_componentID <> ".(int)$excludeID; }
		$sql .= " LIMIT 1";
		$row = $db->get_row($sql);
		return $row ? $row['partCode'] : null;
	}

	/* Distinct suppliers / component types / process types present in a run. */
	function wheeliams_run_suppliers($runID){
		// Suppliers in this run that have NOT yet had a PO/enquiry raised for it
		// (cascading exclusion — work through until the list is empty).
		$db = PerchDB::fetch();
		return $db->get_rows('SELECT DISTINCT rl.supplierID, rl.supplierName
			FROM perch3_wheeliams_reorder_lines rl
			WHERE rl.runID='.$db->pdb((int)$runID).'
			AND rl.supplierID NOT IN (
				SELECT po.supplierID FROM perch3_wheeliams_purchase_orders po WHERE po.runID='.$db->pdb((int)$runID).'
			)
			ORDER BY rl.supplierName ASC');
	}
	function wheeliams_run_types($runID){
		$db = PerchDB::fetch();
		return $db->get_rows('SELECT DISTINCT type FROM perch3_wheeliams_reorder_lines WHERE runID='.$db->pdb((int)$runID).' AND type<>"" ORDER BY type ASC');
	}
	function wheeliams_run_process_types($runID){
		$db = PerchDB::fetch();
		return $db->get_rows('SELECT DISTINCT process_type FROM perch3_wheeliams_reorder_lines WHERE runID='.$db->pdb((int)$runID).' AND process_type<>"" ORDER BY process_type ASC');
	}

	function wheeliams_reorder_lines_filtered($runID, $supplierID, $type, $process){
		$db  = PerchDB::fetch();
		$sql = 'SELECT * FROM perch3_wheeliams_reorder_lines WHERE runID='.$db->pdb((int)$runID);
		if($supplierID !== '' && $supplierID !== null){ $sql .= ' AND supplierID='.$db->pdb((int)$supplierID); }
		if($type    !== '' && $type    !== null){ $sql .= ' AND type='.$db->pdb($type); }
		if($process !== '' && $process !== null){ $sql .= ' AND process_type='.$db->pdb($process); }
		$sql .= ' ORDER BY partCode ASC';
		return $db->get_rows($sql);
	}

	/* Build the {ORDER_TABLE} HTML for a set of reorder lines. */
	function wheeliams_order_table_html($lines){
		$Components = new Wheeliams_Components();
		$html  = '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse">';
		$html .= '<thead><tr><th>Part Code</th><th>Description</th><th>Order Qty</th><th>UOM</th><th>Supplier Note</th></tr></thead><tbody>';
		foreach($lines as $line){
			$c    = $Components->component($line['componentID']);
			$dyn  = $c ? (json_decode($c['dynamicFields'], true) ?: array()) : array();
			$note = $dyn['supplier_notes'] ?? '';
			$html .= '<tr>';
			$html .= '<td>'.htmlspecialchars($line['partCode']).'</td>';
			$html .= '<td>'.htmlspecialchars($line['description']).'</td>';
			$html .= '<td>'.wheeliams_num($line['actual_qty']).'</td>';
			$html .= '<td>'.htmlspecialchars($line['uom']).'</td>';
			$html .= '<td>'.htmlspecialchars($note).'</td>';
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';
		return $html;
	}

	/* Render a read-only preview of the order email for the current selection. */
	function wheeliams_order_email_preview($runID, $supplierID, $type, $process, $isPO, $templateID){
		$Templates = new Wheeliams_Email_Templates();
		$tpl = $Templates->get($templateID);
		if(!$tpl){ echo '<p class="alert warning">Choose an email template to preview.</p>'; return; }

		$lines = wheeliams_reorder_lines_filtered($runID, $supplierID, $type, $process);
		if(!$lines){ echo '<p>No matching lines for this selection.</p>'; return; }

		$supplierName  = $lines[0]['supplierName'] ?: 'Supplier';
		$supplierEmail = '';
		if($supplierID){
			$Suppliers = new Wheeliams_Suppliers();
			$s = $Suppliers->supplier($supplierID);
			$sdyn = $s ? (json_decode($s['dynamicFields'], true) ?: array()) : array();
			// Prefer the supplier's ORDERING contact (the address orders actually send to);
			// fall back to the general email field where no ORDERING contact exists.
			$ordering = $Suppliers->orderingContact($supplierID);
			$orderingEmail = $ordering ? trim($ordering['email']) : '';
			$supplierEmail = $orderingEmail !== '' ? $orderingEmail : ($sdyn['email'] ?? '');
		}

		$number    = wheeliams_peek_number($isPO);
		$orderType = $isPO ? 'Purchase Order' : 'Enquiry';
		$reference = $number.' '.$supplierName.' '.date('Y-m-d');

		$vars = array(
			'SUPPLIER_NAME'   => $supplierName,
			'SUPPLIER_EMAIL'  => $supplierEmail,
			'ORDER_TYPE'      => $orderType,
			'ORDER_NUMBER'    => $number,
			'ORDER_REFERENCE' => $reference,
			'DATE'            => date('d/m/Y'),
			'COMPONENT_TYPE'  => $type,
			'PROCESS_TYPE'    => $process,
			'ORDER_TABLE'     => wheeliams_order_table_html($lines),
		);

		$to      = wheeliams_render_placeholders($tpl['email_to'], $vars);
		$bcc     = wheeliams_render_placeholders($tpl['email_bcc'], $vars);
		$subject = wheeliams_render_placeholders($tpl['subject'], $vars);
		// nl2br the content text before {ORDER_TABLE} is substituted, so the table HTML isn't broken up.
		$content = wheeliams_render_placeholders(nl2br($tpl['content']), $vars);

		echo '<section class="email-preview flow">';
		echo '<header><h2>Email preview &mdash; '.htmlspecialchars($orderType).' '.htmlspecialchars($number).'</h2></header>';
		echo '<article class="flow">';
		echo '<dl class="stock-info">';
		echo '<dt>To:</dt><dd>'.htmlspecialchars($to ?: '—').'</dd>';
		echo '<dt>BCC:</dt><dd>'.htmlspecialchars($bcc ?: '—').'</dd>';
		echo '<dt>Subject:</dt><dd>'.htmlspecialchars($subject).'</dd>';
		echo '<dt>Reference:</dt><dd>'.htmlspecialchars($reference).'</dd>';
		echo '</dl>';
		echo '<div class="email-body">'.$content.'</div>';

		echo '<h3>Attachments (from Google Drive)</h3>';
		if(!empty($tpl['attachments'])){
			echo '<p>Template rule: <strong>'.htmlspecialchars($tpl['attachments']).'</strong></p>';
		}
		echo '<p>Drive files matching these part codes will be attached when the order is sent:</p><ul>';
		$seen = array();
		foreach($lines as $line){
			if(isset($seen[$line['partCode']])) continue;
			$seen[$line['partCode']] = true;
			echo '<li>'.htmlspecialchars($line['partCode']).'</li>';
		}
		echo '</ul>';

		// Save this selection as a Purchase Order / Enquiry (per supplier).
		if($supplierID){
			echo '<form method="post" action="/reorder/" class="flow no-print">';
			echo '<input type="hidden" name="action" value="save_po">';
			echo '<input type="hidden" name="run" value="'.(int)$runID.'">';
			echo '<input type="hidden" name="supplier" value="'.htmlspecialchars((string)$supplierID).'">';
			echo '<input type="hidden" name="ctype" value="'.htmlspecialchars((string)$type).'">';
			echo '<input type="hidden" name="ptype" value="'.htmlspecialchars((string)$process).'">';
			echo '<input type="hidden" name="otype" value="'.($isPO ? 'po' : 'enquiry').'">';
			echo '<input type="hidden" name="template" value="'.(int)$templateID.'">'; // chosen here, persisted onto the PO
			echo '<button type="submit" class="button primary">Save as '.htmlspecialchars($orderType).'</button>';
			echo '</form>';
		}else{
			echo '<p class="no-print"><em>Select a specific supplier above to save this as an order.</em></p>';
		}
		echo '</article></section>';
	}

	/* ---------------------------------------------------------------------
	 * Purchase Orders (Phase 3)
	 * ------------------------------------------------------------------- */

	/* Map a component type to the Drive folder type used by organise_drive_files.php. */
	function wheeliams_drive_type($componentType){
		switch($componentType){
			case 'fasteners':     return 'FASTENER';
			case 'raw-materials': return 'RAW MATERIALS';
			case 'products':      return 'KIT';
			default:              return 'COMPONENT';
		}
	}

	/* Drive folder type for a specific part — A06=KIT, A02=COMPONENT, else by type. */
	function wheeliams_drive_type_for($partCode, $componentType){
		if(strncmp((string)$partCode, 'A06', 3) === 0) return 'KIT';
		if(strncmp((string)$partCode, 'A02', 3) === 0) return 'COMPONENT';
		if($componentType === 'fasteners')     return 'FASTENER';
		if($componentType === 'raw-materials') return 'RAW MATERIALS';
		return 'COMPONENT';
	}

	/* Save a supplier's filtered reorder lines as a PO / enquiry. Returns PO id (0 if not saved). */
	function wheeliams_save_purchase_order($runID, $supplierID, $type, $process, $isPO, $memberID, $templateID = 0){
		// A PO is per-supplier — require a specific supplier, not "All".
		if($supplierID === '' || $supplierID === null) return 0;

		$lines = wheeliams_reorder_lines_filtered($runID, $supplierID, $type, $process);
		if(!$lines) return 0;

		$PO = new Wheeliams_Purchase_Orders();
		$PO->install(); // ensure the PO tables exist (the save may be the first use)

		$supplierName = $lines[0]['supplierName'] ?: 'Supplier';
		$number = wheeliams_consume_number($isPO); // consume only once we're sure we'll save
		return $PO->createFromLines($number, !$isPO, $supplierID, $supplierName, $type, $process, $runID, $lines, $memberID, $templateID);
	}

	/* Table of all purchase orders (optionally filtered by supplier). */
	function wheeliams_po_list_table($supplierFilter=null){
		$PO = new Wheeliams_Purchase_Orders();
		$rows = $PO->orders($supplierFilter);
		if(!$rows){ echo '<p>No purchase orders yet.</p>'; return; }
		echo '<section>';
		echo '<header>';
		echo '<h2>Items</h2>';
		echo '</header>';
		echo '<article>';
		echo '<div class="table-container compact"><table class="datatable">';
		echo '<thead class="first-row"><th>Number</th><th>Type</th><th>Supplier</th><th>Date</th><th>Status</th><th></th></thead><tbody>';
		foreach($rows as $r){
			$id = (int)$r['perch3_wheeliams_purchase_orderID'];
			echo '<tr>';
			echo '<td>'.htmlspecialchars($r['number']).'</td>';
			echo '<td>'.($r['is_enquiry'] ? 'Enquiry' : 'Purchase Order').'</td>';
			echo '<td>'.htmlspecialchars($r['supplierName'] ?: '—').'</td>';
			echo '<td>'.htmlspecialchars($r['created_at']).'</td>';
			echo '<td>'.htmlspecialchars(ucfirst(str_replace('-', ' ', $r['status']))).'</td>';
			echo '<td><a class="button small" href="?po='.$id.'">View</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '</article>';
		echo '</section>';
	}

	/* Full purchase order: header, lines, check-in form, print + drawing links. */
	function wheeliams_po_detail($poID){
		$PO = new Wheeliams_Purchase_Orders();
		$po = $PO->order($poID);
		if(!$po){ echo '<p>Purchase order not found.</p>'; return; }
		$lines = $PO->lines($poID);
		$typeLabel = $po['is_enquiry'] ? 'Enquiry' : 'Purchase Order';

		// Fully received = every line checked in. Once complete, re-sending and
		// checking in are redundant, so those controls are hidden below.
		$allReceived = !empty($lines);
		foreach($lines as $l){
			if(empty($l['checked_in'])){ $allReceived = false; break; }
		}

		echo '<section>';
		echo '<header>';
		echo $typeLabel;
		echo '</header>';
		echo '<article>';
		echo '<dl class="stock-info">';
		echo '<dt>'.$typeLabel.' number:</dt><dd>'.htmlspecialchars($po['number']).'</dd>';
		echo '<dt>Supplier:</dt><dd>'.htmlspecialchars($po['supplierName'] ?: '—').'</dd>';
		echo '<dt>Date:</dt><dd>'.htmlspecialchars($po['created_at']).'</dd>';
		echo '<dt>Reference:</dt><dd>'.htmlspecialchars($po['reference']).'</dd>';
		echo '<dt>Status:</dt><dd>'.htmlspecialchars(ucfirst(str_replace('-', ' ', $po['status']))).'</dd>';
		if(!empty($po['sent_at'])){
			echo '<dt>Sent:</dt><dd>'.htmlspecialchars($po['sent_at']).' to '.htmlspecialchars($po['sent_to'] ?: '—').'</dd>';
		}
		echo '</dl>';
		echo '</article>';
		//echo '<footer>';
		//echo '<button type="button" class="button" onclick="window.print()">Print</button>';
		//echo '</footer>';
		echo '</section>';
		
		echo '<a href="/purchase-orders/" class="button back">&larr; All orders</a>';

		

		// Send to supplier (Brevo). The template was chosen on the Reorder page and saved
		// onto this order; the parts' Drive files attach at send time.
		$templates = wheeliams_email_templates();
		echo '<section class="flow no-print email-preview"><header><h2>Send to Supplier</h2></header><article>';

		// The order email goes to the supplier's ORDERING contact — require one.
		$Suppliers = new Wheeliams_Suppliers();
		$ordering  = $po['supplierID'] ? $Suppliers->orderingContact($po['supplierID']) : null;

		$sendTemplateID = 0; // resolved below; drives the send form in the footer

		if(!$ordering || trim($ordering['email']) === ''){
			echo '<p class="alert warning">This supplier has no <strong>ORDERING</strong> contact with an email address. Add one before this order can be sent.</p>';
			if($po['supplierID'] && perch_member_has_tag('admin')){
				echo '<p><a class="button" href="/settings/suppliers/?edit=1&id='.(int)$po['supplierID'].'">Add ORDERING contact</a></p>';
			}else{
				echo '<p><em>Ask an administrator to add an ORDERING contact to '.htmlspecialchars($po['supplierName'] ?: 'this supplier').'.</em></p>';
			}
		}elseif(!$templates){
			echo '<p>No email templates yet. <a href="/settings/email-templates/?new=1">Create one</a> first.</p>';
		}else{
			// The template chosen on the Reorder page. Fall back to the first template for
			// orders saved before the template was stored on the PO.
			$tpl = null;
			foreach($templates as $t){
				if((int)$t['perch3_wheeliams_email_templateID'] === (int)$po['template_id']){ $tpl = $t; break; }
			}
			$isFallback = !$tpl;
			if(!$tpl){ $tpl = reset($templates); }
			$sendTemplateID = (int)$tpl['perch3_wheeliams_email_templateID'];

			// Full message preview, built by the same code that sends it.
			include_once $_SERVER['DOCUMENT_ROOT'].'/admin/addons/apps/wheeliams/Wheeliams.orderemail.class.php';
			$Mailer = new Wheeliams_Order_Email();
			$pv = $Mailer->preview($po, $lines, $tpl);
			echo '<dl class="stock-info">';
			echo '<dt>To:</dt><dd>'.htmlspecialchars($pv['to'] ?: '—').'</dd>';
			echo '<dt>BCC:</dt><dd>'.htmlspecialchars($pv['bcc'] ?: '—').'</dd>';
			echo '<dt>Subject:</dt><dd>'.htmlspecialchars($pv['subject'] ?: '—').'</dd>';
			echo '<dt>Reference:</dt><dd>'.htmlspecialchars($po['reference']).'</dd>';
			echo '<dt>Template:</dt><dd>'.htmlspecialchars($tpl['name']).'</dd>';
			echo '</dl>';
			echo '<div class="email-body">'.$pv['html'].'</div>';
		}
		echo '</article>';
		if($sendTemplateID && !$allReceived){
			echo '<footer>';
			echo '<form method="post" action="/purchase-orders/?po='.(int)$poID.'">';
			echo '<input type="hidden" name="action" value="send_email">';
			echo '<input type="hidden" name="po" value="'.(int)$poID.'">';
			echo '<input type="hidden" name="template" value="'.$sendTemplateID.'">';
			$label = !empty($po['sent_at']) ? 'Re-send to Supplier' : 'Send to Supplier';
			echo '<button type="submit" class="button primary" onclick="return confirm(\'Send this order to the supplier now?\')">'.$label.'</button>';
			echo '</form>';
			echo '</footer>';
		}
		echo '</section>';

		echo '<section>';
		echo '<header>Lines</header>';
		echo '<article>';
		echo '<form method="post" action="/purchase-orders/?po='.(int)$poID.'" class="flow">';
		echo '<input type="hidden" name="action" value="checkin">';
		echo '<input type="hidden" name="po" value="'.(int)$poID.'">';
		echo '<div class="table-container"><table class="datatable">';
		echo '<thead class="first-row"><th>Part Code</th><th>Description</th><th>Order Qty</th><th>UOM</th><th>Supplier Note</th><th>Received</th><th>Check In</th><th class="no-print">Drawing</th></thead><tbody>';
		foreach($lines as $line){
			$lid  = (int)$line['perch3_wheeliams_purchase_order_lineID'];
			$done = !empty($line['checked_in']);
			echo '<tr>';
			echo '<td>'.htmlspecialchars($line['partCode']).'</td>';
			echo '<td>'.htmlspecialchars($line['description']).'</td>';
			echo '<td>'.wheeliams_num($line['order_qty']).'</td>';
			echo '<td>'.htmlspecialchars($line['uom']).'</td>';
			echo '<td>'.htmlspecialchars($line['supplier_note']).'</td>';
			if($done){
				echo '<td>'.wheeliams_num($line['qty_received']).'</td>';
				echo '<td>Received</td>';
			}else{
				echo '<td><input type="text" name="received['.$lid.']" value="'.htmlspecialchars(wheeliams_num($line['order_qty'])).'" size="6" inputmode="decimal"></td>';
				echo '<td><input type="checkbox" name="checked['.$lid.']" value="1"></td>';
			}
			$dt = wheeliams_drive_type($line['type']);
			echo '<td class="no-print"><button type="button" class="button small" onclick="wheeliamsPoFiles(\''.htmlspecialchars($line['partCode'], ENT_QUOTES).'\',\''.htmlspecialchars($dt, ENT_QUOTES).'\')">Files</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		if(!$allReceived){
			echo '<footer class="no-print"><button type="submit" class="button primary">Check In Ticked Lines</button></footer>';
		}else{
			echo '<footer class="no-print"><p class="alert success">All lines received &mdash; this order is complete.</p></footer>';
		}
		echo '</form>';
		echo '</article>';
		echo '</section>';

		// Files modal — the "Files" button opens the parts' drawings in an overlay.
		// Loads on click only (the endpoint moves files into place as a side effect).
		echo <<<'JS'
<style>
.files-modal{ position:fixed; inset:0; z-index:2000; display:none; align-items:center; justify-content:center; }
.files-modal.open{ display:flex; }
.files-modal-backdrop{ position:absolute; inset:0; background:rgba(0,0,0,.55); }
.files-modal-box{ position:relative; background:#fff; max-width:600px; width:90%; max-height:80vh; overflow:auto; padding:1.5rem 1.75rem; border-radius:6px; box-shadow:0 12px 44px rgba(0,0,0,.3); }
.files-modal-close{ position:absolute; top:.35rem; right:.6rem; border:0; background:none; font-size:1.7rem; line-height:1; cursor:pointer; }
.files-modal-box h4{ margin:1rem 0 .25rem; }
</style>
<div id="poFilesModal" class="files-modal" aria-hidden="true">
	<div class="files-modal-backdrop" data-close></div>
	<div class="files-modal-box">
		<button type="button" class="files-modal-close" data-close aria-label="Close">&times;</button>
		<h3 id="poFilesModalTitle">Files</h3>
		<div id="poFilesModalBody">Loading&hellip;</div>
	</div>
</div>
<script>
function wheeliamsPoFilesClose(){ document.getElementById('poFilesModal').classList.remove('open'); }

function wheeliamsPoFiles(code, type){
	var modal = document.getElementById('poFilesModal');
	document.getElementById('poFilesModalTitle').textContent = code + ' — Files';
	var body = document.getElementById('poFilesModalBody');
	body.textContent = 'Loading…';
	modal.classList.add('open');
	fetch('/organise_drive_files.php?productCode=' + encodeURIComponent(code) + '&type=' + encodeURIComponent(type))
		.then(function(r){ return r.json(); })
		.then(function(d){
			if(d.error){ body.textContent = d.error; return; }
			if(!d.files || !d.files.length){ body.textContent = 'No files found.'; return; }
			var groups = {};
			d.files.forEach(function(f){ var cat = f.path || 'Files'; (groups[cat] = groups[cat] || []).push(f); });
			var html = '';
			Object.keys(groups).sort().forEach(function(cat){
				html += '<h4>' + cat + '</h4><ul>';
				groups[cat].forEach(function(f){ html += '<li><a href="' + f.webViewLink + '" target="_blank" rel="noopener">' + f.name + '</a></li>'; });
				html += '</ul>';
			});
			body.innerHTML = html;
		})
		.catch(function(){ body.textContent = 'Error loading files.'; });
}

document.addEventListener('click', function(e){ if(e.target.hasAttribute('data-close')) wheeliamsPoFilesClose(); });
document.addEventListener('keydown', function(e){ if(e.key === 'Escape') wheeliamsPoFilesClose(); });
</script>
JS;
	}

	/* ---------------------------------------------------------------------
	 * Phase 6 — automatic stock decrement on job completion
	 * ------------------------------------------------------------------- */

	/*
	 * When a job (a Shopify order line) is marked complete, remove the completed
	 * quantity of the saleable product AND its exploded BOM components from
	 * stock. $reverse=true restores them (job re-opened). Services are skipped.
	 * Matches the product by partCode == SKU. Movements are logged with reason
	 * 'completion', attributed to the member who marked it.
	 */
	function wheeliams_complete_job_stock($sku, $qty, $memberID, $reverse=false){
		$sku = trim((string)$sku);
		$qty = (float)$qty;
		if($sku === '' || $qty <= 0) return;

		$Components = new Wheeliams_Components();
		$product = $Components->bySku($sku); // match by SKU (first 8 chars = part-code base)
		if(!$product) return;
		$productID = (int)$product['perch3_wheeliams_componentID'];

		$Stock = new Wheeliams_Stock();
		$Boms  = new Wheeliams_Boms();

		$sign = $reverse ? 1 : -1; // complete removes stock, re-open restores it
		$note = 'Job '.($reverse ? 're-opened' : 'complete').' '.$sku;

		// The saleable product itself (unless it's a service).
		if($product['type'] !== 'services'){
			$Stock->adjust($productID, $sign * $qty, 'completion', $memberID, $note);
		}

		// Every component / fastener / material in the BOM, × completed qty.
		foreach($Boms->explodeFlat($productID, $qty) as $cid => $node){
			if(!empty($node['is_service'])) continue; // services carry no stock
			$Stock->adjust($cid, $sign * (float)$node['total_qty'], 'completion', $memberID, $note);
		}
	}

	/*
	 * The BOM page type for a part code. The BOM app categorises by prefix:
	 * A02 = manufactured component, A06 = kit/product. Others aren't BOM-able.
	 */
	function wheeliams_bom_type_for_partcode($partCode){
		if(strncmp((string)$partCode, 'A02', 3) === 0) return 'manufactured';
		if(strncmp((string)$partCode, 'A06', 3) === 0) return 'products';
		return null;
	}

	/* Job Details URL for a Shopify SKU (matched to a component by partCode), or null.
	   Points at the read-only /job/ view (L1+); admins get an "Edit BOM" link there. */
	function wheeliams_bom_link_for_sku($sku){
		$sku = trim((string)$sku);
		if($sku === '') return null;
		$Components = new Wheeliams_Components();
		$c = $Components->bySku($sku);
		if(!$c) return null;
		if(!wheeliams_bom_type_for_partcode($c['partCode'])) return null; // only A02/A06 have a BOM view
		return '/job/?id='.(int)$c['perch3_wheeliams_componentID'];
	}