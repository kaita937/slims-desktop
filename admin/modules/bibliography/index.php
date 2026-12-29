<?php
/**
 * Copyright (C) 2007,2008,2009,2010  Arie Nugraha (dicarve@yahoo.com)
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301  USA
 *
 */

/* Bibliography Management section */

// key to authenticate
if (!defined('INDEX_AUTH')) {
    define('INDEX_AUTH', '1');
}

#use SLiMS\AdvancedLogging;
use SLiMS\AlLibrarian;
use SLiMS\Filesystems\Storage;
use SLiMS\Form\FormAjaxWithCustomField;
use SLiMS\Plugins;
use SLiMS\SearchEngine\DefaultEngine;
use SLiMS\SearchEngine\Engine;
use SLiMS\SearchEngine\SphinxSearchEngine;
use SLiMS\Ucs;

// key to get full database access
define('DB_ACCESS', 'fa');

if (!defined('SB')) {
    // main system configuration
    require '../../../sysconfig.inc.php';
    // start the session
    require SB . 'admin/default/session.inc.php';
}
// IP based access limitation
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-bibliography');

require SB . 'admin/default/session_check.inc.php';
require SIMBIO . 'simbio_GUI/table/simbio_table.inc.php';
require SIMBIO . 'simbio_GUI/form_maker/simbio_form_table_AJAX.inc.php';
require SIMBIO . 'simbio_GUI/paging/simbio_paging.inc.php';
require SIMBIO . 'simbio_DB/datagrid/simbio_dbgrid.inc.php';
require SIMBIO . 'simbio_DB/simbio_dbop.inc.php';
require SIMBIO . 'simbio_FILE/simbio_file_upload.inc.php';
require MDLBS . 'system/biblio_indexer.inc.php';

// privileges checking
$can_read = utility::havePrivilege('bibliography', 'r');
$can_write = utility::havePrivilege('bibliography', 'w');

if (!$can_read) {
    die('<div class="errorBox">' . __('_You are not authorized to view this section') . '</div>');
}
# CHECK ACCESS
if ($_SESSION['uid'] != 1) {
    if (!utility::haveAccess('bibliography.bibliography-list')) {
        die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
    }
}

// execute registered hook
Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_INIT);

// load settings
utility::loadSettings($dbs);

$in_pop_up = false;
// check if we are inside pop-up window
if (isset($_GET['inPopUp'])) {
    $in_pop_up = true;
}

if (!function_exists('getimagesizefromstring')) {
    function getimagesizefromstring($string_data)
    {
        $uri = 'data://application/octet-stream;base64,' . base64_encode($string_data);
        return getimagesize($uri);
    }
}

// RDA Content, Media and Carrier
$rda_cmc = array('content' => 'Content Type', 'media' => 'Media Type', 'carrier' => 'Carrier Type');

/* REMOVE IMAGE */
if (isset($_POST['removeImage']) && isset($_POST['bimg']) && isset($_POST['img'])) {
    // validate post image
    $biblio_id = utility::filterData('bimg', 'post', true, true, true);
    $image_name = utility::filterData('img', 'post', true, true, true);

    $query_image = $dbs->query("SELECT biblio_id FROM biblio WHERE biblio_id='{$biblio_id}' AND image='{$image_name}'");
    if ($query_image->num_rows > 0) {
        $_delete = $dbs->query(sprintf('UPDATE biblio SET image=NULL WHERE biblio_id=%d', $biblio_id));
        $_delete2 = $dbs->query(sprintf('UPDATE search_biblio SET image=NULL WHERE biblio_id=%d', $biblio_id));
        if ($_delete) {
            $postImage = stripslashes($_POST['img']);
            $postImage = str_replace('/', '', $postImage);
            @unlink(sprintf(IMGBS . 'docs/%s', $postImage));
            utility::jsToastr('Bibliography', str_replace('{imageFilename}', $_POST['img'], __('{imageFilename} successfully removed!')), 'success');
            // exit('<script type="text/javascript">$(\'#biblioImage, #imageFilename\').remove();</script>');
            exit('<img src="../lib/minigalnano/createthumb.php?filename=images/default/image.png&width=130" class="img-fluid rounded" alt="">');
        }
    }
    exit();
}
/* RECORD OPERATION */
if (isset($_POST['saveData']) AND $can_read AND $can_write) {
    # CHECK ACCESS
    if ($_SESSION['uid'] != 1) {
        if (!utility::haveAccess('bibliography.bibliography-add')) {
            utility::jsToastr('Bibliography', __('You are not authorized to view this section'), 'error');
            writeLog('staff', $_SESSION['uid'], 'system', $_SESSION['realname'] . ' try to access bibliography module without having access right from ' . $_SERVER['REMOTE_ADDR']);
            exit();
        }
    }
    if (!simbio_form_maker::isTokenValid()) {
        utility::jsToastr('Bibliography', __('Invalid form submission token!'), 'error');
        writeLog('staff', $_SESSION['uid'], 'system', 'Invalid form submission token, might be a CSRF attack from ' . $_SERVER['REMOTE_ADDR']);
        exit();
    }
    $title = trim(strip_tags($_POST['title']));
    // check form validity
    if (empty($title)) {
        utility::jsToastr('Bibliography', __('Title can not be empty'), 'error');
        exit();
    } else {
        // include custom fields file
        if (file_exists(MDLBS . 'bibliography/custom_fields.inc.php')) {
            include MDLBS . 'bibliography/custom_fields.inc.php';
        }

        // create biblio_indexer class instance
        $indexer = new biblio_indexer($dbs);

        /**
         * Custom fields
         */
        if (isset($biblio_custom_fields)) {
            if (is_array($biblio_custom_fields) && $biblio_custom_fields) {
                foreach ($biblio_custom_fields as $fid => $cfield) {
                    // custom field data
                    $cf_dbfield = $cfield['dbfield'];
                    if (isset($_POST[$cf_dbfield])) {
                        if (is_array($_POST[$cf_dbfield])) {
                            foreach ($_POST[$cf_dbfield] as $value) {
                                $arr[$value] = $value;
                            }
                            $custom_data[$cf_dbfield] = serialize($arr);
                        } else {
                            $cf_val = $dbs->escape_string(strip_tags(trim($_POST[$cf_dbfield]), $sysconf['content']['allowable_tags']));
                            if ($cfield['type'] == 'numeric' && (!is_numeric($cf_val) && $cf_val != '')) {
                                utility::jsToastr(__('Bibliography'), sprintf(__('Field %s only number for allowed'), $cfield['label']), 'error');
                                exit();
                            } elseif ($cfield['type'] == 'date' && $cf_val == '') {
                                utility::jsToastr(__('Bibliography'), sprintf(__('Field %s is date format, empty not allowed'), $cfield['label']), 'error');
                                exit();
                            }
                            $custom_data[$cf_dbfield] = $cf_val;
                        }
                    } else {
                        $custom_data[$cf_dbfield] = serialize(array());
                    }
                }
            }
        }

        // Register advance custom field data
        Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_CUSTOM_FIELD_DATA, ['custom_data' => &$custom_data]);

        $data['title'] = $dbs->escape_string($title);
        /* modified by hendro */
        $data['sor'] = trim($dbs->escape_string(strip_tags($_POST['sor'])));
        /* end of modification */
        $data['edition'] = trim($dbs->escape_string(strip_tags($_POST['edition'])));
        $data['gmd_id'] = $_POST['gmdID'];
        $data['isbn_issn'] = trim($dbs->escape_string(strip_tags($_POST['isbn_issn'])));

        $class = str_ireplace('NEW:', '', trim(strip_tags($_POST['class'])));
        $data['classification'] = trim($dbs->escape_string(strip_tags($class)));
        $data['uid'] = $_SESSION['uid'];

        // check publisher
        // echo stripos($_POST['publisherID'], 'NEW:');
        if (stripos($_POST['publisherID'], 'NEW:') === 0) {
            $new_publisher = str_ireplace('NEW:', '', trim(strip_tags($_POST['publisherID'])));
            $new_id = utility::getID($dbs, 'mst_publisher', 'publisher_id', 'publisher_name', $new_publisher);
            $data['publisher_id'] = $new_id;
        } else if (intval($_POST['publisherID']) > 0) {
            $data['publisher_id'] = intval($_POST['publisherID']);
        }

        $data['publish_year'] = trim($dbs->escape_string(strip_tags($_POST['year'])));
        $data['collation'] = trim($dbs->escape_string(strip_tags($_POST['collation'])));
        $data['series_title'] = trim($dbs->escape_string(strip_tags($_POST['seriesTitle'])));
        $data['call_number'] = trim($dbs->escape_string(strip_tags($_POST['callNumber'])));
        $data['language_id'] = trim($dbs->escape_string(strip_tags($_POST['languageID'])));
        // check place
        if (stripos($_POST['placeID'], 'NEW:') === 0) {
            $new_place = str_ireplace('NEW:', '', trim(strip_tags($_POST['placeID'])));
            $new_id = utility::getID($dbs, 'mst_place', 'place_id', 'place_name', $new_place);
            $data['publish_place_id'] = $new_id;
        } else if (intval($_POST['placeID']) > 0) {
            $data['publish_place_id'] = intval($_POST['placeID']);
        }

        $data['notes'] = trim($dbs->escape_string(strip_tags($_POST['notes'], '<br><p><div><span><i><em><strong><b><code>s')));
        $data['opac_hide'] = ($_POST['opacHide'] == '0') ? 'literal{0}' : '1';
        $data['promoted'] = ($_POST['promote'] == '0') ? 'literal{0}' : '1';
        // labels
        $arr_label = array();
        if (!empty($_POST['labels'])) {
            foreach ($_POST['labels'] as $label) {
                if (trim($label) != '') {
                    $arr_label[] = array($label, isset($_POST['label_urls'][$label]) ? $_POST['label_urls'][$label] : null);
                }
            }
        }

        $data['labels'] = $arr_label ? serialize($arr_label) : 'literal{NULL}';
        $data['frequency_id'] = ($_POST['frequencyID'] == '0') ? 'literal{0}' : (integer)$_POST['frequencyID'];
        $data['spec_detail_info'] = trim($dbs->escape_string(strip_tags($_POST['specDetailInfo'])));

        // RDA Content, Media anda Carrier Type
        foreach ($rda_cmc as $cmc => $cmc_name) {
            if (isset($_POST[$cmc . 'TypeID']) && $_POST[$cmc . 'TypeID'] <> 0) {
                $data[$cmc . '_type_id'] = filter_input(INPUT_POST, $cmc . 'TypeID', FILTER_SANITIZE_NUMBER_INT);
            }
        }

        $data['input_date'] = date('Y-m-d H:i:s');
        $data['last_update'] = date('Y-m-d H:i:s');

        // image uploading
        $images_disk = Storage::images();
        if (!empty($_FILES['image']) AND $_FILES['image']['size']) {
            // Title
            $img_title = $data['title'].'_'.date("YmdHis");
            if(strlen($data['title']) > 70){
                $img_title = substr($data['title'], 0, 70).'_'.date("YmdHis");
            }

            // create upload object
            $image_upload = $images_disk->upload('image', function($images) use($sysconf) {
                // Extension check
                $images->isExtensionAllowed($sysconf['allowed_images']);

                // File size check
                $images->isLimitExceeded($sysconf['max_image_upload']*1024);

                // destroy it if failed
                if (!empty($images->getError())) $images->destroyIfFailed();

                // remove exif data
                if (empty($images->getError())) $images->cleanExifInfo();

                $images->sanitizeImageWithGD();

            })->as('docs/' . strtolower('cover_'. preg_replace("/[^a-zA-Z0-9]+/", "-", $img_title)));

            
            if ($image_upload->getUploadStatus()) {
                $data['image'] = $dbs->escape_string($image_upload->getUploadedFileName());
                // write log
                writeLog('staff', $_SESSION['uid'], 'bibliography', $_SESSION['realname'] . ' upload image file ' . $image_upload->getUploadedFileName());
                utility::jsToastr('Bibliography', __('Image Uploaded Successfully'), 'success');
            } else {
                // write log
                $data['image'] = NULL;
                writeLog('staff', $_SESSION['uid'], 'bibliography', 'ERROR : ' . $_SESSION['realname'] . ' FAILED TO upload image file ' . $image_upload->getUploadedFileName() . ', with error (' . $image_upload->getError() . ')');
                utility::jsToastr('Bibliography', __('Image Uploaded Failed').'<br/>'.$image_upload->getError(), 'error');
            }
        } else if (!empty($_POST['base64picstring'])) {
            list($filedata, $filedom) = explode('#image/type#', $_POST['base64picstring']);
            $filedata = base64_decode(trim($filedata), true);
            $fileinfo = $filedata !== false ? getimagesizefromstring($filedata) : false;
            $fileMime = $fileinfo ? ($fileinfo['mime'] ?? '') : '';
            $filedom = $fileinfo ? ltrim(strtolower(image_type_to_extension($fileinfo[2], false)), '.') : strtolower($filedom);
            $filedom = $fileMime && !$filedom && strpos($fileMime, 'image/') === 0 ? substr($fileMime, 6) : $filedom;
            $fileMimeLower = strtolower($fileMime);

            $sizeAllowed = $filedata !== false && (strlen($filedata) <= ($sysconf['max_image_upload'] * 1024));
            $allowedMimes = array_map('strtolower', (array)$sysconf['allowed_images_mimetype']);
            $allowedExts = array_map('strtolower', (array)$sysconf['allowed_images']);
            $mimeAllowed = $fileMime && in_array($fileMimeLower, $allowedMimes, true);
            $extAllowed = $filedom && in_array($filedom, $allowedExts, true);
            $valid = $fileinfo && $sizeAllowed && $mimeAllowed && $extAllowed;
            $new_filename = strtolower('cover_'
                . preg_replace("/[^a-zA-Z0-9]+/", "_", substr($data['title'], 0,70)) . '-' . date('this')
                . '.' . $filedom);

            if ($valid) {
                @$images_disk->put('docs/' . $new_filename, $filedata);
                
                if ($images_disk->isExists('docs/' . $new_filename))
                {
                    $data['image'] = $dbs->escape_string($new_filename);
                    if (!defined('UPLOAD_SUCCESS')) define('UPLOAD_SUCCESS', 1);
                    $upload_status = UPLOAD_SUCCESS;
                }
            } else {
                utility::jsToastr('Bibliography', __('Image Uploaded Failed').'<br/>'.__('Cropped image data is invalid, uses disallowed type, or exceeds max size.'), 'error');
            }
        }

        // create sql op object
        $sql_op = new simbio_dbop($dbs);
        if (isset($_POST['updateRecordID'])) {
            $_POST['updateRecordID'] = (integer)$_POST['updateRecordID'];

            if ($_POST['updateRecordID'] < 1) { die("Invalid updateRecordID"); }
            if ($sysconf['log']['biblio']) {
                $_prevrawdata = api::biblio_load($dbs, $_POST['updateRecordID']);
            }

            // Remove previous popular biblio data from cache if opac use default template
            if ($sysconf['template']['theme'] == 'default' && $_POST['opacHide'] != $_POST['opacHideOrigin']) {
                require SB . 'api/v1/helpers/Cache.php';
                Cache::destroy('biblio_popular');
            }

            /* UPDATE RECORD MODE */
            // remove input date
            unset($data['input_date']);
            unset($data['uid']);
            // filter update record ID
            $updateRecordID = (integer)$_POST['updateRecordID'];
            Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_BEFORE_UPDATE, ['data' => array_merge($data, ['biblio_id' => $updateRecordID])]);
            // update data
            $update = $sql_op->update('biblio', $data, 'biblio_id=' . $updateRecordID);
            // send an alert
            if ($update) {

                // execute registered hook
                Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_AFTER_UPDATE, ['data' => array_merge($data, ['biblio_id' => $updateRecordID])]);

                // Self-learning catalog memory: teach empty mst_topic.classification values
                if ($class !== '') {
                    require_once MDLBS . 'bibliography/auto_classify.inc.php';
                    slims_learn_topic_classifications($dbs, $updateRecordID, $class);
                }

                // update custom data
                if (isset($custom_data)) {
                    // check if custom data for this record exists
                    $_sql_check_custom_q = sprintf('SELECT biblio_id FROM biblio_custom WHERE biblio_id=%d', $updateRecordID);
                    $check_custom_q = $dbs->query($_sql_check_custom_q);
                    if ($check_custom_q->num_rows) {
                        $update2 = @$sql_op->update('biblio_custom', $custom_data, 'biblio_id=' . $updateRecordID);
                    } else {
                        $custom_data['biblio_id'] = $updateRecordID;
                        @$sql_op->insert('biblio_custom', $custom_data);
                    }
                }
                if ($sysconf['bibliography_update_notification']) {
                    utility::jsToastr('Bibliography', __('Bibliography Data Successfully Updated'), 'success');
                }
                // auto insert catalog to UCS if enabled
                if ($sysconf['ucs']['enable']) {
                    echo '<script type="text/javascript">parent.ucsUpload(\'' . MWB . 'bibliography/ucs_upload.php\', \'itemID[]=' . $updateRecordID . '\', false);</script>';
                }
                // write log
                writeLog('staff', $_SESSION['uid'], 'bibliography', $_SESSION['realname'] . ' update bibliographic data (' . $data['title'] . ') with biblio_id (' . $updateRecordID . ')');

                if ($sysconf['log']['biblio']) {
                    $_currrawdata = api::biblio_load($dbs, $updateRecordID);
                    api::bibliolog_compare($dbs, $updateRecordID, $_SESSION['uid'], $_SESSION['realname'], $data['title'], $_currrawdata, $_SESSION['_prevrawdata'][$updateRecordID]);
                    unset($_SESSION['_prevrawdata'][$updateRecordID]);
                }
                if ($sysconf['index']['engine']['enable']) {
                    api::update_to_index($_currrawdata);
                }
                // close window OR redirect main page
                if ($in_pop_up) {
                    $itemCollID = (integer)$_POST['itemCollID'];
                    echo '<script type="text/javascript">top.$(\'#mainContent\').simbioAJAX(parent.jQuery.ajaxHistory[0].url, {method: \'post\', addData: \'' . ($itemCollID ? 'itemID=' . $itemCollID . '&detail=true' : '') . '\'});</script>';
                    echo '<script type="text/javascript">top.closeHTMLpop();</script>';
                } else {
                    echo '<script type="text/javascript">top.$(\'#mainContent\').simbioAJAX(parent.jQuery.ajaxHistory[0].url);</script>';
                }
                // update index
                $indexer->updateIndex($updateRecordID);
            } else {
                utility::jsToastr('Bibliography', __('Bibliography Data FAILED to Updated. Please Contact System Administrator') . "\n" . $sql_op->error, 'error');
            }

        } else {

            // execute registered hook
            Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_BEFORE_SAVE, ['data' => &$data]);

            /* INSERT RECORD MODE */
            // insert the data
            $insert = $sql_op->insert('biblio', $data);
            if ($insert) {
                // get auto id of this record
                $last_biblio_id = $sql_op->insert_id;

                // execute registered hook
                $data['biblio_id'] = $last_biblio_id;
                Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_AFTER_SAVE, ['data' => &$data]);

                // add authors
                if ($_SESSION['biblioAuthor']) {
                    foreach ($_SESSION['biblioAuthor'] as $author) {
                        $sql_op->insert('biblio_author', array('biblio_id' => $last_biblio_id, 'author_id' => $author[0], 'level' => $author[1]));
                    }
                }
                // add topics
                if ($_SESSION['biblioTopic']) {
                    foreach ($_SESSION['biblioTopic'] as $topic) {
                        $sql_op->insert('biblio_topic', array('biblio_id' => $last_biblio_id, 'topic_id' => $topic[0], 'level' => $topic[1]));
                    }
                }
                // Self-learning catalog memory: teach empty mst_topic.classification values
                if ($class !== '') {
                    require_once MDLBS . 'bibliography/auto_classify.inc.php';
                    slims_learn_topic_classifications($dbs, $last_biblio_id, $class);
                }
                // add attachment
                if ($_SESSION['biblioAttach']) {
                    foreach ($_SESSION['biblioAttach'] as $attachment) {
                        $sql_op->insert('biblio_attachment', array('biblio_id' => $last_biblio_id, 'file_id' => $attachment['file_id'], 'access_type' => $attachment['access_type']));
                    }
                }
                // biblio to biblio
                if ($_SESSION['biblioToBiblio']) {
                    foreach ($_SESSION['biblioToBiblio'] as $rel_biblio_id) {
                        $sql_op->insert('biblio_relation', array('biblio_id' => $last_biblio_id, 'rel_biblio_id' => $rel_biblio_id[0]));
                    }
                }
                // insert custom data
                if (isset($custom_data)) {
                    $custom_data['biblio_id'] = $last_biblio_id;
                    @$sql_op->insert('biblio_custom', $custom_data);
                }

                utility::jsToastr('Bibliography', __('New Bibliography Data Successfully Saved'), 'success');
                // write log
                writeLog('staff', $_SESSION['uid'], 'bibliography', $_SESSION['realname'] . ' insert bibliographic data (' . $data['title'] . ') with biblio_id (' . $last_biblio_id . ')');
                if ($sysconf['log']['biblio']) {
                    $_rawdata = api::biblio_load($dbs, $last_biblio_id);
                    api::bibliolog_write($dbs, $last_biblio_id, $_SESSION['uid'], $_SESSION['realname'], $data['title'], 'create', 'description', $_rawdata, 'New data. Bibliography.');
                    api::bibliolog_compare($dbs, $last_biblio_id, $_SESSION['uid'], $_SESSION['realname'], $data['title'], $_rawdata, NULL);
                }
                if ($sysconf['index']['engine']['enable']) {
                    api::update_to_index($_rawdata);
                }
                // clear related sessions
                $_SESSION['biblioAuthor'] = array();
                $_SESSION['biblioTopic'] = array();
                $_SESSION['biblioAttach'] = array();
                $_SESSION['biblioToBiblio'] = array();

                // make index
                $indexer->makeIndex($last_biblio_id);
                $indexer->makeIndexWord($last_biblio_id);

                // auto insert catalog to UCS if enabled
                if ($sysconf['ucs']['enable'] && $sysconf['ucs']['auto_insert']) {
                    echo '<script type="text/javascript">parent.ucsUpload(\'' . MWB . 'bibliography/ucs_upload.php\', \'itemID[]=' . $last_biblio_id . '\');</script>';
                }
            } else {
                utility::jsToastr('Bibliography', __('Bibliography Data FAILED to Save. Please Contact System Administrator') . "\n" . $sql_op->error, 'error');
            }
        }

        // item batch insert
        if (trim($_POST['itemCodePattern']) != '' && $_POST['totalItems'] > 0) {
            $pattern = trim($_POST['itemCodePattern']);
            $total = (integer)$_POST['totalItems'];
            $regex = '/0{3,}/';

            if ($total > $sysconf['max_insert_batch']) {
                utility::jsToastr('Bibliography', sprintf(__('Item Data FAILED to Save. Insert batch item maximum %s copies'), $sysconf['max_insert_batch']), 'warning');
                die();
            }
            preg_match($regex, $pattern, $result);
            $zeros = strlen($result[0]);
            $chars = preg_split($regex, $pattern);
            $chars_first = trim($chars[0]); 
            $chars_last = (isset($chars[1]) && !empty(trim($chars[1]))) ? trim($chars[1]) : '';
            $safe_chars_first = preg_quote($chars_first, '/');
            $safe_chars_last = preg_quote($chars_last, '/');
            $sql_pattern = '^' . $safe_chars_first . '[0-9]{'.$zeros.',}' . $safe_chars_last . '$';
            $last_q = $dbs->query("SELECT item_code FROM item WHERE item_code REGEXP '{$sql_pattern}' ORDER BY item_code DESC LIMIT 1");
            if (!$dbs->errno && $last_q->num_rows > 0) {
                $last_d = $last_q->fetch_row();
                $ptn = '/' . $safe_chars_first . '|' . $safe_chars_last . '$/';
                $last = preg_replace($ptn, '', $last_d[0]);
                $start = intval($last) + 1;
            } else {
                $start = 1;
            }
            $start = $start+1;
            $end = $start + $total;
            for ($b = $start; $b < $end; $b++) {
                $itemcode = $chars_first; 
                if ($zeros > 0) {
                    $itemcode .= str_pad((string)$b, $zeros, '0', STR_PAD_LEFT);
                } else {
                    $itemcode .= $b;
                }
                $itemcode .= $chars_last;
                $item_insert_sql = sprintf("INSERT IGNORE INTO item (biblio_id, item_code, received_date, supplier_id, order_no, order_date, item_status_id, site, source, invoice, price, price_currency, invoice_date, call_number, coll_type_id, location_id, input_date, last_update, uid)
        VALUES ( %d, '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', %d, '%s', '%s', '%s', '%s', '%s', '%s', '%s', %d)",
                    isset($updateRecordID) ? $updateRecordID : $last_biblio_id, $itemcode, $dbs->escape_string($_POST['recvDate']), intval($_POST['supplierID']), $dbs->escape_string($_POST['ordNo']), $dbs->escape_string($_POST['orDate']), $dbs->escape_string($_POST['itemStatusID']), $dbs->escape_string($_POST['itemSite']), intval($_POST['source']), $dbs->escape_string($_POST['invoice']), intval($_POST['price']), $dbs->escape_string($_POST['priceCurrency']), $dbs->escape_string($_POST['invcDate']), $data['call_number'], intval($_POST['collTypeID']), $dbs->escape_string($_POST['locationID']), date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $_SESSION['uid']);
                @$dbs->query($item_insert_sql);
            }

            // update items data into search_biblio
            $indexer->updateItems((isset($updateRecordID) ? $updateRecordID : $last_biblio_id));
        }

        #$isset = array_key_exists('last_biblio_id', get_defined_vars());
        if (array_key_exists('last_biblio_id', get_defined_vars())) {
            echo '<script type="text/javascript">parent.$(\'#mainContent\').simbioAJAX(\'' . MWB . 'bibliography/index.php\', {method: \'post\', addData: \'itemID=' . (isset($updateRecordID) ? $updateRecordID : $last_biblio_id) . '&detail=true\'});</script>';
        }
        exit();
    }
    exit();
} else if (isset($_POST['itemID']) AND !empty($_POST['itemID']) AND isset($_POST['itemAction'])) {
    if (!($can_read AND $can_write)) {
        die();
    }
    if (!simbio_form_maker::isTokenValid()) {
        utility::jsToastr('Bibliography', __('Invalid form submission token!'), 'error');
        writeLog('staff', $_SESSION['uid'], 'system', 'Invalid form submission token, might be a CSRF attack from ' . $_SERVER['REMOTE_ADDR']);
        exit();
    }

    $indexer = new biblio_indexer($dbs);

    /* DATA DELETION PROCESS */
    // create sql op object
    $sql_op = new simbio_dbop($dbs);
    $failed_array = array();
    $error_num = 0;
    $still_have_item = array();
    if (!is_array($_POST['itemID'])) {
        // make an array
        $_POST['itemID'] = array((integer)$_POST['itemID']);
    }
    // loop array
    $http_query = '';
    foreach ($_POST['itemID'] as $itemID) {
        $itemID = (integer)$itemID;
        // check if this biblio data still have an item
        $_sql_biblio_item_q = sprintf('SELECT b.title, COUNT(item_id) FROM biblio AS b
      LEFT JOIN item AS i ON b.biblio_id=i.biblio_id
      WHERE b.biblio_id=%d GROUP BY title', $itemID);
        $biblio_item_q = $dbs->query($_sql_biblio_item_q);
        $biblio_item_d = $biblio_item_q->fetch_row();
        
        if (($biblio_item_d[1]??0) < 1) {

            if ($sysconf['log']['biblio']) {
                $_rawdata = api::biblio_load($dbs, $itemID);
                api::bibliolog_write($dbs, $itemID, $_SESSION['uid'], $_SESSION['realname'], $biblio_item_d[0]??'Item Undefined', 'delete', 'description', $_rawdata, 'Data bibliografi dihapus.');
            }

            // execute registered hook
            Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_BEFORE_DELETE, [$itemID]);
            
            if (!$sql_op->delete('biblio', "biblio_id=$itemID")) {
                $error_num++;
            } else {

                // execute registered hook
                Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_AFTER_DELETE, [$itemID]);

                // write log
                writeLog('staff', $_SESSION['uid'], 'bibliography', $_SESSION['realname'] . ' DELETE bibliographic data (' . ($biblio_item_d[0]??'?') . ') with biblio_id (' . $itemID . ')');
                // delete related data
                $sql_op->delete('biblio_topic', "biblio_id=$itemID");
                $sql_op->delete('biblio_author', "biblio_id=$itemID");
                $sql_op->delete('biblio_attachment', "biblio_id=$itemID");
                $sql_op->delete('biblio_relation', "biblio_id=$itemID");

                # delete from index
                $indexer->deleteIndex($itemID);

                // delete serial data
                // check kardex if exist
                $_sql_serial_kardex_q = sprintf(' SELECT biblio_id, serial_id 
                FROM serial WHERE biblio_id=%d', $itemID);
                $serial_kardex_q = $dbs->query($_sql_serial_kardex_q);
                if ($serial_kardex_q) {
                    while ($data = $serial_kardex_q->fetch_row()) {
                        $sql_op->delete('kardex', "serial_id=" . $data[1]);
                    };
                }
                //delete serial data
                $sql_op->delete('serial', "biblio_id=$itemID");

                //delete custom data
                $sql_op->delete('biblio_custom', "biblio_id=$itemID");

                // add to http query for UCS delete
                $http_query .= "itemID[]=$itemID&";
                $_itemID[] = $itemID;
                $itemIDs = implode(',', $_itemID);
            }
        } else {
            $still_have_item[] = substr($biblio_item_d[0], 0, 45) . '... still have ' . $biblio_item_d[1] . ' copies';
            $error_num++;
        }
    }

    if ($still_have_item) {
        $titles = '';
        foreach ($still_have_item as $title) {
            $titles .= $title . "\n";
        }
        utility::jsToastr('Bibliography', __('Below data can not be deleted:') . "\n" . $titles, 'error');
        echo '<script type="text/javascript">parent.$(\'#mainContent\').simbioAJAX(\'' . $_SERVER['PHP_SELF'] . '\', {addData: \'' . ($_POST['lastQueryStr']??$_SERVER['HTTP_REFERER']??'') . '\'});</script>';
        exit();
    }
    // auto delete data on UCS if enabled
    if ($http_query && $sysconf['ucs']['enable'] && $sysconf['ucs']['auto_delete']) {
        Ucs::auto_delete($itemIDs);
    }
    // error alerting
    if ($error_num == 0) {
        utility::jsToastr('Bibliography', __('All Data Successfully Deleted'), 'success');
        echo '<script type="text/javascript">parent.$(\'#mainContent\').simbioAJAX(\'' . $_SERVER['PHP_SELF'] . '\', {addData: \'' . ($_POST['lastQueryStr']??$_SERVER['HTTP_REFERER']??'') . '\'});</script>';
    } else {
        utility::jsToastr('Bibliography', __('Some or All Data NOT deleted successfully!\nPlease contact system administrator'), 'warning');
        echo '<script type="text/javascript">parent.$(\'#mainContent\').simbioAJAX(\'' . $_SERVER['PHP_SELF'] . '\', {addData: \'' . ($_POST['lastQueryStr']??$_SERVER['HTTP_REFERER']??'') . '\'});</script>';
    }
    exit();
}
/* RECORD OPERATION END */
if (!$in_pop_up) {
    /* search form */
    ?>
    <div class="menuBox">
        <div class="menuBoxInner biblioIcon">
            <div class="per_title">
                <h2><?php echo __('Bibliographic'); ?></h2>
            </div>
            <div class="sub_section">
                <div class="btn-group">
                    <a href="<?php echo MWB; ?>bibliography/index.php"
                       class="btn btn-default"><?php echo __('Bibliographic List'); ?></a>
                    <a href="<?php echo MWB; ?>bibliography/index.php?action=detail"
                       class="btn btn-default"><?php echo __('Add New Bibliography'); ?></a>
                </div>
                <form name="search" action="<?php echo MWB; ?>bibliography/index.php" id="search" method="get"
                      class="form-inline"><?php echo __('Search'); ?>
                    <input type="text" name="keywords" id="keywords" class="form-control col-md-3"/>
                    <select name="field" class="form-control col-md-2">
                        <option value="0"><?php echo __('All Fields'); ?></option>
                        <option value="title"><?php echo __('Title/Series Title'); ?> </option>
                        <option value="subject"><?php echo __('Topics'); ?></option>
                        <option value="author"><?php echo __('Authors'); ?></option>
                        <option value="isbn"><?php echo __('ISBN/ISSN'); ?></option>
                        <option value="publisher"><?php echo __('Publisher'); ?></option>
                    </select>
                    <input type="submit" id="doSearch" value="<?php echo __('Search'); ?>"
                           class="s-btn btn btn-default"/>
                    <div class="btn btn-info" data-toggle="collapse" data-target="#advancedFilter"
                         aria-expanded="false"><?php echo __('Advanced Filter'); ?></div>
                    <div class="collapse" id="advancedFilter"
                         style="padding-top:10px;width:100%; text-align:left !important;">
                        <?php echo __('Hide in OPAC'); ?>&nbsp;
                        <select name="opac_hide" class="form-control col-md-2">
                            <option value=""><?php echo __('ALL'); ?></option>
                            <option value="0"><?php echo __('Show'); ?> </option>
                            <option value="1"><?php echo __('Hide'); ?></option>
                        </select>
                        <?php echo __('Promote To Homepage'); ?>&nbsp;
                        <select name="promoted" class="form-control col-md-2">
                            <option value=""><?php echo __('ALL'); ?></option>
                            <option value="0"><?php echo __('Don\'t Promote'); ?> </option>
                            <option value="1"><?php echo __('Promote'); ?></option>
                        </select>
                    </div>
                    <?php
                    // enable UCS?
                    if ($sysconf['ucs']['enable']) {
                        ?>
                        <a href="#"
                           onclick="ucsUpload('<?php echo MWB; ?>bibliography/ucs_upload.php', serializeChbox('dataList'))"
                           class="s-btn btn btn-default notAJAX"><?php echo __('Upload Selected Bibliographic data to Union Catalog Server*'); ?></a>
                        <?php
                    }
                    ?>
                </form>
            </div>
        </div>
    </div>
    <?php
    /* search form end */
}
/* main content */
if (isset($_GET['action']) && $_GET['action'] == 'history') {

    $biblioID = utility::filterData('biblioID', 'get', true, true, true);
    $table_spec = 'biblio_log AS bl';
    $criteria = 'bl.biblio_id=' . $biblioID;
    // create datagrid
    $datagrid = new simbio_datagrid();
    $datagrid->setSQLColumn('bl.date AS \'' . __('Date') . '\'',
        'bl.realname AS \'' . __('User Name') . '\'',
        'bl.additional_information AS \'' . __('Additional Information') . '\'');
    $datagrid->modifyColumnContent(2, 'callback{affectedDetail}');
    $datagrid->setSQLorder('bl.biblio_log_id DESC');
    $datagrid->sql_group_by = 'bl.date';
    $datagrid->setSQLCriteria($criteria);
    // set table and table header attributes
    $datagrid->table_attr = 'id="dataList" class="s-table table"';
    $datagrid->table_header_attr = 'class="dataListHeader" style="font-weight: bold;"';

    function affectedDetail($obj_db, $array_data)
    {
        $_q = $obj_db->query("SELECT action,affectedrow,title,additional_information FROM biblio_log WHERE `date` LIKE '" . $array_data[0] . "'");
        $str = '';
        $title = '';
        if ($_q->num_rows > 0) {
            while ($_data = $_q->fetch_assoc()) {
                $title = $_data['title'];
                $str .= ' - ' . $_data['action'] . ' ' . $_data['affectedrow'] . ' : <i>' . $_data['additional_information'] . '</i><br/>';
            }
        }
        return $title . '</br>' . $str;
    }

    // put the result into variables
    $datagrid_result = $datagrid->createDataGrid($dbs, $table_spec, 20, false);

    $_q = $dbs->query("SELECT title FROM biblio WHERE biblio_id=" . $biblioID);
    if ($_q->num_rows > 0) {
        $_d = $_q->fetch_row();
        echo '<div class="infoBox">' . __('Biblio Log') . ' : <strong>' . $_d[0] . '</strong></div>';
    }

    echo $datagrid_result;
} elseif (isset($_POST['detail']) OR (isset($_GET['action']) AND $_GET['action'] == 'detail')) {
    # CHECK ACCESS
    if ($_SESSION['uid'] != 1) {
        if (!utility::haveAccess('bibliography.bibliography-add')) {
            die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
        }
    }

    if ((isset($_GET['action'])) AND ($_GET['action'] == 'detail')) {
        # ADV LOG SYSTEM - STIIL EXPERIMENTAL
        $log = new AlLibrarian('1153', array("username" => $_SESSION['uname'], "uid" => $_SESSION['uid'], "realname" => $_SESSION['realname']));
    } elseif ((isset($_GET['itemID'])) AND (isset($_GET['detail'])) AND ($_GET['detail'] == true)) {
        $log = new AlLibrarian('1155', array("username" => $_SESSION['uname'], "uid" => $_SESSION['uid'], "realname" => $_SESSION['realname'], "biblio_id" => $_GET['itemID']));
    }

    if (!($can_read AND $can_write)) {

        die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
    }
    /* RECORD FORM */
    // try query
    $itemID = (integer)isset($_POST['itemID']) ? $_POST['itemID'] : 0;
    $_sql_rec_q = sprintf('SELECT b.*, p.publisher_name, pl.place_name FROM biblio AS b
    LEFT JOIN mst_publisher AS p ON b.publisher_id=p.publisher_id
    LEFT JOIN mst_place AS pl ON b.publish_place_id=pl.place_id
    WHERE biblio_id=%d', $itemID);
    $rec_q = $dbs->query($_sql_rec_q);
    $rec_d = $rec_q->fetch_assoc();

    // create new instance
    $form = new FormAjaxWithCustomField('mainForm', $_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'], 'post');
    $form->submit_button_attr = 'name="saveData" value="' . __('Save') . '" class="s-btn btn btn-default"';
    // form table attributes
    $form->table_attr = 'id="dataList" cellpadding="0" cellspacing="0"';
    $form->table_header_attr = 'class="alterCell"';
    $form->table_content_attr = 'class="alterCell2"';

    //custom button
    if (isset($itemID)) {
        $form->addCustomBtn('history', __('Log'), $_SERVER['PHP_SELF'] . '?action=history&ajaxLoad=true&biblioID=' . $itemID, ' class="s-btn btn btn-success"');
    }

    $visibility = 'makeVisible s-margin__bottom-1';
    // edit mode flag set
    if ($rec_q->num_rows > 0) {
        $form->edit_mode = true;
        // record ID for delete process
        if (!$in_pop_up) {
            // form record id
            $form->record_id = $itemID;
        } else {
            $form->addHidden('updateRecordID', $itemID);
            if (isset($_POST['itemCollID'])) {
                $form->addHidden('itemCollID', $_POST['itemCollID']);
            }
            $form->back_button = false;
        }
        // form record title
        $form->record_title = $rec_d['title'];
        // submit button attribute
        $form->submit_button_attr = 'name="saveData" value="' . __('Update') . '" class="s-btn btn btn-primary"';
        // element visibility class toogle
        $visibility = 'makeHidden s-margin__bottom-1';

        // custom field data query
        $_sql_rec_cust_q = sprintf('SELECT * FROM biblio_custom WHERE biblio_id=%d', $itemID);
        $rec_cust_q = $dbs->query($_sql_rec_cust_q);
        $rec_cust_d = $rec_cust_q->fetch_assoc();
    } else {
        $_SESSION['biblioToBiblio'] = array();
    }

    // include custom fields file
    if (file_exists(MDLBS . 'bibliography/custom_fields.inc.php')) {
        include MDLBS . 'bibliography/custom_fields.inc.php';
    }

    /* Form Element(s) */
    // biblio title
    $form->addTextField('textarea', 'title', __('Title') . '*', stripslashes(($rec_d ?? [])['title'] ?? ''), 'rows="1" class="form-control"',
        __('Main title of collection. Separate child title with colon and pararel title with equal (=) sign.'));

    // biblio authors
    // $str_input = '<div class="'.$visibility.'"><a class="notAJAX button" href="javascript: openHTMLpop(\''.MWB.'bibliography/pop_author.php?biblioID='.$rec_d['biblio_id'].'\', 500, 200, \''.__('Authors/Roles').'\')">'.__('Add Author(s)').'</a></div>';
    $str_input = '<div class="' . $visibility . '"><a class="s-btn btn btn-default notAJAX openPopUp" href="' . MWB . 'bibliography/pop_author.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '" title="' . __('Authors/Roles') . '">' . __('Add Author(s)') . '</a></div>';
    $str_input .= '<iframe name="authorIframe" id="authorIframe" class="form-control auto-resize-iframe" style="width: 100%; min-height: 80px; max-height: 300px;" src="' . MWB . 'bibliography/iframe_author.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '&block=1"></iframe>';
    $form->addAnything(__('Author(s)'), $str_input);

    // modified by hendro wicaksono
    // biblio sor statement of responsibility
    $form->addTextField('text', 'sor', __('Statement of Responsibility'), $rec_d['sor'] ?? '', 'class="form-control" style="width: 50%;"', __('Main source of information to show who has written, composed, illustrated, or in other ways contributed to the existence of the item.'));
    // end of modification

    // biblio edition
    $form->addTextField('text', 'edition', __('Edition'), $rec_d['edition'] ?? '', 'class="form-control" style="width: 50%;"', __('A version of publication having substantial changes or additions.'));
    // biblio specific detail info/area
    $form->addTextField('textarea', 'specDetailInfo', __('Specific Detail Info'), $rec_d['spec_detail_info'] ?? '', 'rows="2" class="form-control', __('explain more details about an item e.g. scale within a map, running time in a movie dvd.'));
    // biblio item batch add (by.ido alit)
    $pattern_options = array(
        // default value
        array($sysconf['batch_item_code_pattern'], $sysconf['batch_item_code_pattern'])
    );
    // get pattern from database
    $pattern_q = $dbs->query('SELECT setting_value FROM setting WHERE setting_name = \'batch_item_code_pattern\'');
    if (!$dbs->errno) {
        // empty pattern
        $pattern_options = array(array('', '-- ' . __('Choose pattern') . ' --'));
        $pattern_d = $pattern_q->fetch_row();
        $val = unserialize($pattern_d[0]??'');
        if (!empty($val)) {
            foreach ($val as $v) {
                $pattern_options[] = array($v, $v);
            }
        }
    }

    // Modified by Eddy Subratha
    // To avoid a miss processing after a pattern created, I think we should hide the Item Code Manager below
    // $str_input .= '<a href="'.MWB.'master_file/item_code_pattern.php" height="420px" class="s-btn btn btn-default notAJAX openPopUp notIframe" title="'.__('Item code pattern manager').'">'.__('View available pattern').'</a>';
    $str_input = '<div class="form-inline">';
    $str_input .= simbio_form_element::selectList('itemCodePattern', $pattern_options, '', 'class="form-control col"') . '&nbsp;';
    $str_input .= '<input type="text" class="form-control col-4 noAutoFocus" name="totalItems" placeholder="' . __('Total item(s)') . '" />&nbsp;';
    $str_input .= '<div class="' . $visibility . '">
  <div class="bnt btn-group"><div class="btn btn-info" data-toggle="collapse" data-target="#batchItemDetail" aria-expanded="false" aria-controls="batchItemDetail">' . __('Options') . '</div>';
    $str_input .= '<a href="' . MWB . 'bibliography/pop_pattern.php" height="420px" class="s-btn btn btn-default notAJAX openPopUp notIframe"  title="' . __('Add new pattern') . '">' . __('Add New Pattern') . '</a></div></div>';
    $str_input .= '<div class="collapse" id="batchItemDetail" style="padding:10px;width:100%; text-align:left !important;">';

    // location
    $location_q = $dbs->query("SELECT location_id, location_name FROM mst_location");
    $location_options = array(array('', '-- ' . __('Location') . ' --'));
    while ($location_d = $location_q->fetch_row()) {
        $location_options[] = array($location_d[0], $location_d[1]);
    }
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Location') . '</div>';
    $str_input .= simbio_form_element::selectList('locationID', $location_options, '', 'class="form-control col-4"') . '</div>';

    // item site
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Shelf Location') . '</div>';
    $str_input .= simbio_form_element::textField('text', 'itemSite', '', 'class="form-control col-4"') . '</div>';

    // collection type
    $coll_type_q = $dbs->query("SELECT coll_type_id, coll_type_name FROM mst_coll_type");
    $coll_type_options = array(array('', '--' . __('Collection Type') . '--'));
    while ($coll_type_d = $coll_type_q->fetch_row()) {
        $coll_type_options[] = array($coll_type_d[0], $coll_type_d[1]);
    }
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Collection Type') . '</div>';
    $str_input .= simbio_form_element::selectList('collTypeID', $coll_type_options, '', 'class="form-control col-4"') . '</div> ';

    // item status
    $item_status_q = $dbs->query("SELECT item_status_id, item_status_name FROM mst_item_status");
    $item_status_options[] = array('0', __('Available'));
    while ($item_status_d = $item_status_q->fetch_row()) {
        $item_status_options[] = array($item_status_d[0], $item_status_d[1]);
    }
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Item Status') . '</div>';
    $str_input .= simbio_form_element::selectList('itemStatusID', $item_status_options, '', 'class="form-control col-4"') . '</div> ';

    // item source
    $source_options[] = array('1', __('Buy'));
    $source_options[] = array('2', __('Prize/Grant'));
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Source') . '</div>';
    $str_input .= simbio_form_element::selectList('source', $source_options, '', 'class="form-control col-4"') . '</div> ';

    //order date
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Order Date') . '</div>';
    $str_input .= simbio_form_element::dateField('orDate', date('Y-m-d'), 'class="form-control"') . '</div>';

    //receiving date
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Receiving Date') . '</div>';
    $str_input .= simbio_form_element::dateField('recvDate', date('Y-m-d'), ' class="form-control col-12"') . '</div>';

    // order number
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Order Number') . '</div>';
    $str_input .= simbio_form_element::textField('text', 'ordNo', '', 'class="form-control"') . '</div>';

    // invoice
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Invoice') . '</div>';
    $str_input .= simbio_form_element::textField('text', 'invoice', '', 'class="form-control col-4"') . '</div>';

    // invoice date
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Invoice Date') . '</div>';
    $str_input .= simbio_form_element::dateField('invcDate', date('Y-m-d'), ' class="form-control col-12"') . '</div>';

    // supplier
    $supplier_q = $dbs->query("SELECT supplier_id, supplier_name FROM mst_supplier");
    $supplier_options[] = array('0', __('Not Applicable'));
    while ($supplier_d = $supplier_q->fetch_row()) {
        $supplier_options[] = array($supplier_d[0], $supplier_d[1]);
    }
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Supplier') . '</div>';
    $str_input .= simbio_form_element::selectList('supplierID', $supplier_options, '', 'class="form-control col-4"') . '</div> ';

    //price
    $str_input .= '<div class="form-group divRow p-1"><div class="col-3">' . __('Price') . '</div>';
    $str_input .= simbio_form_element::textField('text', 'price', '0', 'class="form-control col-3"');
    $str_input .= simbio_form_element::selectList('priceCurrency', $sysconf['currencies'], '', 'class="form-control col-2"') . '</div> ';

    $str_input .= '</div>';
    $form->addAnything(__('Item(s) code batch generator'), $str_input);
    // biblio item add
    if (!$in_pop_up AND $form->edit_mode) {
        // $str_input = '<div class="makeHidden s-margin__bottom-1"><a class="notAJAX button" href="javascript: openHTMLpop(\''.MWB.'bibliography/pop_item.php?inPopUp=true&action=detail&biblioID='.$rec_d['biblio_id'].'\', 650, 400, \''.__('Items/Copies').'\')">'.__('Add New Items').'</a></div>';
        $str_input = '<div class="makeHidden s-margin__bottom-1"><a class="s-btn btn btn-default notAJAX openPopUp" href="' . MWB . 'bibliography/pop_item.php?inPopUp=true&action=detail&biblioID=' . $rec_d['biblio_id'] . '" title="' . __('Items/Copies') . '" width="780" height="500">' . __('Add New Items') . '</a></div>';
        $str_input .= '<iframe name="itemIframe" id="itemIframe" class="form-control auto-resize-iframe" style="width: 100%; height: 100px; min-height: 80px; max-height: 400px;" src="' . MWB . 'bibliography/iframe_item_list.php?biblioID=' . $rec_d['biblio_id'] . '&block=1"></iframe>' . "\n";
        $form->addAnything(__('Item(s) Data'), $str_input);
    }
    // biblio gmd
    // get gmd data related to this record from database
    $gmd_q = $dbs->query('SELECT gmd_id, gmd_name FROM mst_gmd');
    $gmd_options = array();
    while ($gmd_d = $gmd_q->fetch_row()) {
        $gmd_options[] = array($gmd_d[0], $gmd_d[1]);
    }
    $form->addSelectList('gmdID', __('GMD'), $gmd_options, $rec_d['gmd_id'] ?? '', 'class="select2"', __('General material designation. The physical form of publication.'));

    // biblio RDA content, media, carrier type
    foreach ($rda_cmc as $cmc => $cmc_name) {
        $cmc_options = array();
        $cmc_q = $dbs->query('SELECT id, ' . $cmc . '_type FROM mst_' . $cmc . '_type');
        $cmc_options = array();
        $cmc_options[] = array(0, __('Not set'));
        while (isset($cmc_q->num_rows) && $cmc_q->num_rows > 0 && $cmc_d = $cmc_q->fetch_row()) {
            $cmc_options[] = array($cmc_d[0], $cmc_d[1]);
        }
        if (isset($rec_d[$cmc . '_type_id'])) {
            $form->addSelectList($cmc . 'TypeID', __($cmc_name), $cmc_options, $rec_d[$cmc . '_type_id'] ?? '', 'class="select2"', __('RDA ' . $cmc_name . ' designation.'));
        } else {
            $form->addSelectList($cmc . 'TypeID', __($cmc_name), $cmc_options, '', 'class="select2"', __('RDA ' . $cmc_name . ' designation.'));
        }
    }


    // biblio publish frequencies
    // get frequency data related to this record from database
    $freq_q = $dbs->query('SELECT frequency_id, frequency FROM mst_frequency');
    $freq_options[] = array('0', __('Not Applicable'));
    while ($freq_d = $freq_q->fetch_row()) {
        $freq_options[] = array($freq_d[0], $freq_d[1]);
    }
    $str_input = '<div class="form-inline">';
    $str_input .= simbio_form_element::selectList('frequencyID', $freq_options, $rec_d['frequency_id'] ?? '', 'class="select2 col-3"');
    $str_input .= '<div class="col">' . __('Use this for Serial publication') . '</div>';
    $str_input .= '</div>';
    $form->addAnything(__('Frequency'), $str_input);
    // biblio ISBN/ISSN + Quick ISBN Metadata & Auto DDC (Layer 1)
    $str_isbn  = '<div class="form-inline">';
    $str_isbn .= simbio_form_element::textField('text', 'isbn_issn', $rec_d['isbn_issn'] ?? '', 'class="form-control mr-2" style="width: 40%;" title="' . __('Unique publishing number for each title of publication.') . '"');
    $str_isbn .= '<button type="button" id="btnFetchIsbnMeta" class="s-btn btn btn-primary">Tarik ISBN &amp; Auto DDC</button>';
    $str_isbn .= '</div>';
    $str_isbn .= '<div id="isbnLookupStatus" class="small text-muted mt-1">Scan barcode ISBN (Enter) atau klik tombol untuk menarik Judul, Pengarang, Penerbit, Tahun, Subjek &amp; Call Number otomatis (Open Library + Library of Congress).</div>';
    $form->addAnything(__('ISBN/ISSN'), $str_isbn);
    // biblio publisher
    $publ_options[] = array('NONE', '');
    if (isset($rec_d['publisher_id'])) {
        $publ_q = $dbs->query(sprintf('SELECT publisher_id, publisher_name FROM mst_publisher WHERE publisher_id=%d', $rec_d['publisher_id'] ?? ''));
        while ($publ_d = $publ_q->fetch_row()) {
            $publ_options[] = array($publ_d[0], $publ_d[1]);
        }
    }
    $form->addSelectList('publisherID', __('Publisher'), $publ_options, $rec_d['publisher_id'] ?? '', 'class="select2" data-src="' . SWB . 'admin/AJAX_lookup_handler.php" data-src-table="new:mst_publisher" data-src-cols="publisher_id:publisher_name"');
    // biblio publish year
    $form->addTextField('text', 'year', __('Publishing Year'), $rec_d['publish_year'] ?? '', 'class="form-control" style="width: 40%;"', __('Year of publication'));
    // biblio publish place
    $plc_options[] = array('NONE', '');
    if (isset($rec_d['publish_place_id'])) {
        $plc_q = $dbs->query(sprintf('SELECT place_id, place_name FROM mst_place WHERE place_id=%d', $rec_d['publish_place_id'] ?? ''));
        while ($plc_d = $plc_q->fetch_row()) {
            $plc_options[] = array($plc_d[0], $plc_d[1]);
        }
    }
    $form->addSelectList('placeID', __('Publishing Place'), $plc_options, $rec_d['publish_place_id'] ?? '', 'class="select2" data-src="' . SWB . 'admin/AJAX_lookup_handler.php" data-src-table="new:mst_place" data-src-cols="place_id:place_name"');
    // biblio collation
    $form->addTextField('text', 'collation', __('Collation'), $rec_d['collation'] ?? '', 'class="form-control" style="width: 40%;"', __('Physical description of a publication e.g. publication length, width, page numbers, etc.'));
    // biblio series title
    $form->addTextField('textarea', 'seriesTitle', __('Series Title'), $rec_d['series_title'] ?? '', 'rows="1" class="form-control');
    // biblio classification
    $cls_options[] = array('NONE', '');
    if (isset($rec_d['classification'])) {
        $cls_options[] = array($rec_d['classification'], $rec_d['classification']);
    }
    $form->addSelectList('class', __('Classification'), $cls_options, $rec_d['classification'] ?? '', 'class="select2" data-src="' . SWB . 'admin/AJAX_lookup_handler.php" data-src-table="new:mst_topic" data-src-cols="classification:classification:topic"');
    // biblio call_number + 4-Layer helper toolbar
    $str_call  = '<div class="form-inline">';
    $str_call .= simbio_form_element::textField('text', 'callNumber', $rec_d['call_number'] ?? '', 'class="form-control mr-2" style="width: 40%;" title="' . __('Sets of ID that put in the book spine.') . '"');
    $str_call .= '<button type="button" id="btnAutoCallNumber" class="s-btn btn btn-info mr-1">' . __('Auto Klasifikasi & Call Number') . '</button>';
    $str_call .= '<button type="button" id="btnOpenEddcModal" class="s-btn btn btn-default">' . __('Cari Bagan e-DDC...') . '</button>';
    $str_call .= '</div>';
    $str_call .= '<div class="mt-2 d-flex flex-wrap align-items-center" style="gap:6px;">';
    $str_call .= '<button type="button" id="btnPasteDdcClipboard" class="btn btn-sm btn-outline-dark" title="Ambil angka DDC dari clipboard lalu rakit Call Number otomatis">Tempel DDC Clipboard</button>';
    $str_call .= '<button type="button" id="btnOpenPerpusnasKdt" class="btn btn-sm btn-outline-secondary" title="Salin ISBN/Judul dan buka OPAC Perpusnas di browser untuk cek KDT buku lokal">Cek KDT Perpusnas &#8599;</button>';
    $str_call .= '<button type="button" id="btnOpenIddcAi" class="btn btn-sm btn-outline-secondary" title="Salin Judul &amp; Subjek lalu buka asisten iDDC di browser">Tanya iDDC AI &#8599;</button>';
    $str_call .= '</div>';
    $str_call .= '<div id="autoCallNumberStatus" class="small text-muted mt-1">' . __('Sets of ID that put in the book spine.') . '</div>';
    $str_call .= '<div id="autoEddcSuggestions" class="mt-2 d-flex flex-wrap align-items-center" style="gap:6px;"></div>';
    $form->addAnything(__('Call Number'), $str_call);
    // biblio topics
    // $str_input = '<div class="'.$visibility.'"><a class="notAJAX button" href="javascript: openHTMLpop(\''.MWB.'bibliography/pop_topic.php?biblioID='.$rec_d['biblio_id'].'\', 500, 200, \''.__('Subjects/Topics').'\')">'.__('Add Subject(s)').'</a></div>';
    $str_input = '<div class="' . $visibility . ' s-margin__bottom-1"><a class="s-btn btn btn-default notAJAX openPopUp" href="' . MWB . 'bibliography/pop_topic.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '" title="' . __('Subjects/Topics') . '">' . __('Add Subject(s)') . '</a></div>';
    $str_input .= '<iframe name="topicIframe" id="topicIframe" class="form-control auto-resize-iframe" style="width: 100%; height: 100px; min-height: 80px; max-height: 300px;" src="' . MWB . 'bibliography/iframe_topic.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '&block=1"></iframe>';
    $form->addAnything(__('Subject(s)'), $str_input);
    // biblio language
    // get language data related to this record from database
    $lang_q = $dbs->query("SELECT language_id, language_name FROM mst_language");
    $lang_options = array();
    while ($lang_d = $lang_q->fetch_row()) {
        $lang_options[] = array($lang_d[0], $lang_d[1]);
    }
    $form->addSelectList('languageID', __('Language'), $lang_options, $rec_d['language_id'] ?? '', 'class="select2"', __('Language use by publication.'));
    // biblio note
    $form->addTextField('textarea', 'notes', __('Abstract/Notes'), $rec_d['notes'] ?? '', 'class="form-control" style="width: 100%;" rows="3"', __('Insert here any abstract or notes from the publication.'));
    // biblio cover image
    $str_input = '<div class="row">';
    $str_input .= '<div class="col-2">';
    $str_input .= '<div id="imageFilename" class="s-margin__bottom-1">';
    $upper_dir = '';
    if ($in_pop_up) {
        $upper_dir = '../../';
    }
    $imageDisk = Storage::images();
    if (isset($rec_d['image']) && $imageDisk->isExists('docs/' . $rec_d['image'])) {
        $url = $upper_dir . '../lib/minigalnano/createthumb.php?filename=images/docs/'.urlencode($rec_d['image'] ?? '');
        $str_input .= '<a href="' . $url . '&width=220" class="openPopUp notAJAX" title="' . __('Click to enlarge preview') . '">';
        $str_input .= '<img src="' . $url .'&width=130" class="img-fluid rounded" alt="Image cover">';
        $str_input .= '</a>';
        $str_input .= '<a href="' . MWB . 'bibliography/index.php" postdata="removeImage=true&bimg=' . $itemID . '&img=' . ($rec_d['image'] ?? '') . '" loadcontainer="imageFilename" class="s-margin__bottom-1 mt-1 s-btn btn btn-danger btn-block makeHidden removeImage">' . __('Remove Image') . '</a>';
    } else {
        $str_input .= '<img src="' . $upper_dir . '../lib/minigalnano/createthumb.php?filename=images/default/image.png&width=130" class="img-fluid rounded" alt="Image cover">';
    }
    $str_input .= '</div>';
    $str_input .= '</div>';
    $str_input .= '<div class="custom-file col-7">';
    $str_input .= simbio_form_element::textField('file', 'image', '', 'class="custom-file-input" id="customFile"  accept="'.implode(',', $sysconf['allowed_images']).'"');
    $str_input .= '<label class="custom-file-label" for="customFile">' . __('Choose file') . '</label>';
    $str_input .= '<div style="padding: 10px;margin-left: -25px;">';
    $str_input .= '<div>' . __('Or download from url') . '</div>';
    $str_input .= '<div class="form-inline">
                  <input type="text" id="getUrl" class="form-control" style="width:190px" placeholder="Paste url address here">
                  <div class="input-group-append">
                  <button class="btn btn-default" type="button" id="getImage">' . __('Download') . ' <i class="fa fa-spin fa-cog hidden" id="imgLoader"></i></button>
                  <button class="btn btn-default openPopUp notAJAX ml-2" type="button" id="showEngine" onclick="toggle_search($(\'#title\').val());">' . __('Trying search in DuckduckGo') . '</button>
                  </div>
                  </div>';
    $str_input .= '</div>';
    $str_input .= '</div>';
    $str_input .= ' <div class="mt-2 ml-2">Maximum ' . $sysconf['max_image_upload'] . ' KB</div>';
    $str_input .= '</div>';
    $str_input .= '<textarea id="base64picstring" name="base64picstring" style="display: none;"></textarea>';
    $str_input .= '</div></div></div>';

    //for scanner
    if ($sysconf['scanner'] !== false) {
        $str_input .= '<p>' . __('or scan a cover') . '</p>';
        // $str_input .= '<textarea id="base64picstring" name="base64picstring" style="display: none;"></textarea>';

        if ($sysconf['scanner'] == 'html5') {
            $str_input .= '<input type="button" value="' . __('Show scan dialog') . '" class="button btn btn-default openPopUp" onclick="toggle_dialog();" />';
            $str_input .= '<input type="button" value="' . __('Reset') . '" class="button btn btn-danger openPopUp ml-1" onclick="scan_reset();" />';
            $str_input .= '<div id="scan_overlay" style="display: none; position: absolute; left: 0; top: 0; width: 100%; height: 100%; z-index: 1000; background: rgba(192, 194, 201, 0.5);">';
            $str_input .= '<div id="scan_dialog" title="' . __('Scan a cover') . '">';
            $str_input .= '<div id="scan_options_std" style="margin: 5px;"><label>' . __('Format:') . ' <select id="scan_type" onchange="scan_type();">';
            $str_input .= '<option value="png">PNG</option><option value="jpg">JPEG</option></select></label> ';
            $str_input .= '<input type="button" id="btn_getscan" class="button btn" onclick="scan()" value="' . __('Scan') . '" />';
            $str_input .= '<i style="margin-left: 10px; cursor: pointer; cursor: hand;" title="' . __('Click to show or hide options') . '" onclick="toggle_options()" class="fa fa-gear fa-2x"></i></div>';
            $str_input .= '<div id="scan_options" class="makeHidden s-margin__bottom-1" style="margin: 5px;">';
            $str_input .= '<p style="padding: 3px 0;"><label>' . __('History index:') . ' <input type="text" id="scan_history" value="1" style="width: 60px;" /></label> <input type="button" id="btn_getrecall" class="button btn" onclick="scan_recall" value="' . __('Recall') . '" /></p>';
            $str_input .= '<p style="padding: 3px 0;"><label>' . __('Host:') . ' <input type="text" id="scan_host" value="localhost" /></label> | <label>Port: <input type="text" id="scan_port" patter="\d*" maxlength="6" size="6" style="width: 60px;" value="8811" /></label> <input type="button" id="btn_getmachine" class="button btn" onclick="scan_init()" value="' . __('Get machine') . '" /></p>';
            $str_input .= '<p style="padding: 3px 0;"><label>' . __('Scanner:') . ' <select id="scan_machine" readonly><option>' . __('Default') . '</option></select></label></p>';
            $str_input .= '<p style="padding: 3px 0;">' . __('Resolution') . ', <label>' . __('Horizontal:') . ' <input type="text" id="scan_res_x" value="300" pattern="\d*" maxlength="3" size="3" style="width: 60px;" />dpi</label> - <label>' . __('Vertical:') . ' <input type="text" id="scan_res_y" value="300" pattern="\d*" maxlength="3" size="3" style="width: 60px;" />dpi</label></p>';
            $str_input .= '<p style="padding: 3px 0;">' . __('Capture') . ', <label>' . __('Width:') . ' <input type="text" id="scan_capture_w" value="2550" pattern="\d*" maxlength="4" size="4" style="width: 60px;" />px</label> - <label>' . __('Height:') . ' <input type="text" id="scan_capture_h" value="3507" pattern="\d*" maxlength="4" size="4" style="width: 60px;" />px</label></p>';
            $str_input .= '<p>' . __('Result') . ', <label>' . __('Max Width:') . ' <input type="text" id="scan_max_w" value="360" pattern="\d*" maxlength="3" size="3" style="width: 60px;" />px</label> - <label>' . __('Max Height:') . ' <input type="text" id="scan_max_h" value="480" pattern="\d*" maxlength="3" size="3" style="width: 60px;" />px</label></p></div>';
            $str_input .= '<div id="scan_container" style="margin: 5px;"><div style="height: 550px; width: 390px; overflow: auto; float: left;"><p>' . __('Scan result') . '</p><img id="my_imgdata" style="margin: auto;" /></div>';
            $str_input .= '<div style="padding-left: 10px; height: 550; width: 400px; overflow: auto; float: left;"><p>' . __('Preview') . ' <input type="button" class="button btn" value="' . __('Rotate Left') . '" onclick="scan_rotate(\'left\')" /> <input type="button" class="button btn" value="' . __('Rotate Right') . '" onclick="scan_rotate(\'right\')" /></p><canvas id="my_selected" style="border: 1px solid #CCC; margin: auto;"></canvas></div></div></div></div>';
        }
    }

    $form->addAnything(__('Image'), $str_input);

    // biblio file attachment
    // $str_input = '<div class="'.$visibility.'"><a class="notAJAX button" href="javascript: openHTMLpop(\''.MWB.'bibliography/pop_attach.php?biblioID='.$rec_d['biblio_id'].'\', 600, 300, \''.__('File Attachments').'\')">'.__('Add Attachment').'</a></div>';
    $str_input = '<div class="' . $visibility . ' s-margin__bottom-1"><a class="s-btn btn btn-default notAJAX openPopUp" href="' . MWB . 'bibliography/pop_attach.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '" width="780" height="500" title="' . __('File Attachments') . '">' . __('Add Attachment') . '</a></div>';
    $str_input .= '<iframe name="attachIframe" id="attachIframe" class="form-control auto-resize-iframe" style="width: 100%; height: 100px; min-height: 80px; max-height: 250px;" src="' . MWB . 'bibliography/iframe_attach.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '&block=1"></iframe>';
    $form->addAnything(__('File Attachment'), $str_input);

    // biblio relation
    $str_input = '<div class="' . $visibility . ' s-margin__bottom-1"><a class="s-btn btn btn-default notAJAX openPopUp" href="' . MWB . 'bibliography/pop_biblio_rel.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '" title="' . __('Biblio Relation') . '">' . __('Add Relation') . '</a></div>';
    $str_input .= '<iframe name="biblioIframe" id="biblioIframe" class="form-control auto-resize-iframe" style="width: 100%; height: 100px; min-height: 80px; max-height: 300px;" src="' . MWB . 'bibliography/iframe_biblio_rel.php?biblioID=' . ($rec_d['biblio_id'] ?? '') . '&block=1"></iframe>';
    $form->addAnything(__('Related Biblio Data'), $str_input);

    /**
     * Custom fields
     */
    $form->loadCustomField('biblio', 'biblio_id', $itemID);
    
    // get advance custom field based on plugin
    $js = '';
    Plugins::getInstance()->execute(Plugins::BIBLIOGRAPHY_CUSTOM_FIELD_FORM, ['form' => $form, 'js' => &$js, 'data' => $rec_cust_d ?? []]);

    // biblio hide from opac
    $hide_options[] = array('0', __('Show'));
    $hide_options[] = array('1', __('Hide'));
    $form->addHidden('opacHideOrigin', $rec_d['opac_hide']??0);
    $form->addRadio('opacHide', __('Hide in OPAC'), $hide_options, isset($rec_d['opac_hide']) && $rec_d['opac_hide'] ? '1' : '0');
    // biblio promote to front page
    $promote_options[] = array('0', __('Don\'t Promote'));
    $promote_options[] = array('1', __('Promote'));
    $form->addRadio('promote', __('Promote To Homepage'), $promote_options, isset($rec_d['promoted']) && $rec_d['promoted'] ? '1' : '0');
    // biblio labels
    $arr_labels = !empty($rec_d['labels']) ? unserialize($rec_d['labels']) : array();
    if ($arr_labels) {
        foreach ($arr_labels as $label) {
            $arr_labels[$label[0]] = $label[1];
        }
    }
    $str_input = '';
    // get label data from database
    // Modified by Eddy Subratha
    $label_q = $dbs->query("SELECT * FROM mst_label LIMIT 20");
    while ($label_d = $label_q->fetch_assoc()) {
        $checked = isset($arr_labels[$label_d['label_name']]) ? ' checked' : '';
        $url = isset($arr_labels[$label_d['label_name']]) ? $arr_labels[$label_d['label_name']] : '';
        $str_input .= '
      <div class="input-group s-labels__group noAutoFocus">
        <div class="input-group-prepend">
          <span class="input-group-text" style="width:150px">
            <input type="checkbox" name="labels[]" value="' . $label_d['label_name'] . '"' . $checked . ' aria-label="Labels">&nbsp;' . $label_d['label_desc'] . '
          </span>
          <span class="input-group-text s-labels__icon">
            <img src="../lib/minigalnano/createthumb.php?filename=' . IMG . '/labels/' . urlencode($label_d['label_image']) . '&amp;width=24" class="' . $label_d['label_name'] . '" id="' . $label_d['label_name'] . '" alt="' . $label_d['label_name'] . '"/>
          </span>
        </div>
        <input type="text" value="' . $url . '" placeholder="Enter a website link/URL to make this label clickable" title="Enter a website link/URL to make this label clickable" name="label_urls[' . $label_d['label_name'] . ']" id="label_urls[' . $label_d['label_name'] . ']" class="form-control" aria-label="Url for current label" style="border-left:none;">
        </div>';
    }
    $form->addAnything('Label', $str_input);
    // $form->addCheckBox('labels', 'Label', $label_options, explode(' ', $rec_d['labels']));

    // edit mode messagge
    if ($form->edit_mode) {
        echo '<div class="s-alert infoBox">'
            . __('You are going to edit biblio data') . ' : <b>' . $rec_d['title'] . '</b>  <br />' . __('Last Updated') . '&nbsp;' . date('d F Y h:i:s', strtotime($rec_d['last_update'])); //mfc
        if (isset($rec_d['image'])) {
            if (file_exists(IMGBS . 'docs/' . $rec_d['image'])) {
                $upper_dir = '';
                if ($in_pop_up) {
                    $upper_dir = '../../';
                }
                // Modified by Eddy Subratha
                // We removed image near the upload form
                // echo '<div id="biblioImage" class="s-biblio__cover"><img src="'.$upper_dir.'../lib/minigalnano/createthumb.php?`filename`=../../images/docs/'.urlencode($rec_d['image']).'&width=53" /></div>';
            }
        }
        echo '</div>' . "\n";
    }
    // print out the form object
    echo $form->printOut();
    ?>
    <div id="eddcBrowserModal" role="dialog" aria-modal="true" aria-labelledby="eddcModalTitle"
         style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.58); z-index:10550; overflow-y:auto; padding:24px 12px;">
        <div class="card shadow-lg mx-auto" style="max-width:860px; border-radius:8px; overflow:hidden;">
            <div class="card-header d-flex justify-content-between align-items-center bg-info text-white py-2 px-3">
                <strong id="eddcModalTitle" class="mb-0" style="font-size:15px;">Bagan Klasifikasi e-DDC 1.000+ Kelas &amp; Memori Katalog</strong>
                <button type="button" id="btnCloseEddcModal" class="btn btn-sm btn-light" aria-label="Tutup">&times; Tutup</button>
            </div>
            <div class="card-body p-3">
                <div id="eddcModalQuickWrap" class="mb-3" style="display:none;">
                    <div class="small font-weight-bold text-secondary mb-1">Rekomendasi Cepat untuk Buku Ini (Klik langsung tanpa mengetik):</div>
                    <div id="eddcModalQuickRecs" class="d-flex flex-wrap align-items-center" style="gap:6px;"></div>
                </div>
                <div class="form-inline mb-2">
                    <input type="text" id="eddcSearchInput" class="form-control flex-grow-1 mr-2"
                           placeholder="Cari nomor DDC (mis. 297, 005.1) atau kata topik (mis. hukum pidana, python, fikih)..." />
                    <button type="button" id="btnClearEddcSearch" class="btn btn-default btn-sm">Reset</button>
                </div>
                <div id="eddcClassTabs" class="d-flex flex-wrap mb-2" style="gap:4px;">
                    <button type="button" class="btn btn-sm btn-info eddc-tab-btn" data-main="all">Semua</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="000">000 Komputer</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="100">100 Filsafat</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="200">200 Agama</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="300">300 Sosial</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="400">400 Bahasa</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="500">500 Sains</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="600">600 Terapan</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="700">700 Seni</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="800">800 Sastra</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary eddc-tab-btn" data-main="900">900 Sejarah</button>
                    <button type="button" class="btn btn-sm btn-outline-primary eddc-tab-btn" data-main="custom">Memori &amp; Subject Saya</button>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-between small text-muted mb-2" style="gap:6px;">
                    <span>Buku lokal sangat spesifik belum ketemu?</span>
                    <div class="d-flex flex-wrap" style="gap:6px;">
                        <button type="button" class="btn btn-xs btn-sm btn-outline-secondary eddc-shortcut-perpusnas">Cek KDT Perpusnas &#8599;</button>
                        <button type="button" class="btn btn-xs btn-sm btn-outline-secondary eddc-shortcut-iddc">Tanya iDDC AI &#8599;</button>
                    </div>
                </div>
                <div style="max-height:340px; overflow-y:auto; border:1px solid #dee2e6; border-radius:4px;">
                    <table class="table table-sm table-hover mb-0" id="eddcResultsTable">
                        <thead class="thead-light">
                            <tr>
                                <th style="width:110px;">Kode DDC</th>
                                <th>Klasifikasi (Indonesia / Inggris)</th>
                                <th style="width:125px;">Sumber</th>
                                <th style="width:165px;">Pratinjau &amp; Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="eddcResultsBody">
                            <tr><td colspan="4" class="text-center text-muted py-3">Memuat daftar e-DDC...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <script type="text/javascript">
        $(document).ready(function () {
            var isAutoSettingClass = false;
            var eddcActiveMain = 'all';
            var eddcSearchTimer = null;

            // popup pattern
            $('#class').change(function () {
                if (!isAutoSettingClass) {
                    $('#class').data('auto-classified', false);
                }
                $('#callNumber').val(($(this).val() || '').replace('NEW:', ''));
            });

            function collectIframeColumnValues(iframeSelector, isAuthor) {
                var items = [];
                try {
                    var doc = $(iframeSelector).contents();
                    doc.find('table tr').each(function () {
                        var cols = $(this).find('td');
                        if (cols.length >= 2) {
                            var mainVal = $.trim(cols.eq(1).text());
                            if (!mainVal) return;
                            if (isAuthor) {
                                var typeRaw = $.trim(cols.eq(3).text()).toLowerCase();
                                var authType = (/org|badan|korp|^o$/i.test(typeRaw)) ? 'o' : (/conf|konf|^c$/i.test(typeRaw) ? 'c' : 'p');
                                items.push({ name: mainVal, type: authType });
                            } else {
                                items.push(mainVal);
                            }
                        }
                    });
                } catch (e) {}
                return items;
            }

            function collectFormClassifyPayload() {
                return {
                    biblioID: parseInt($('input[name="updateRecordID"]').val() || '0', 10) || 0,
                    title: $.trim($('#title').val() || ''),
                    sor: $.trim($('#sor').val() || ''),
                    isbn: $.trim($('#isbn_issn').val() || ''),
                    notes: $.trim($('#notes').val() || ''),
                    authors: collectIframeColumnValues('#authorIframe', true),
                    topics: collectIframeColumnValues('#topicIframe', false)
                };
            }

            function applyClassAndCallNumber(ddc, callNumber, statusText, isAutoMode, activeCode) {
                if (ddc) {
                    var $cls = $('#class');
                    if ($cls.find('option').filter(function () { return $(this).val() === ddc; }).length === 0) {
                        $cls.append(new Option(ddc, ddc, true, true));
                    }
                    isAutoSettingClass = true;
                    $cls.val(ddc).trigger('chosen:updated').trigger('liszt:updated').trigger('change');
                    isAutoSettingClass = false;
                    $cls.data('auto-classified', Boolean(isAutoMode));
                }

                if (callNumber) {
                    $('#callNumber').val(callNumber);
                }

                var $status = $('#autoCallNumberStatus');
                $status.empty().removeClass('text-danger text-muted').addClass(ddc ? 'text-success' : 'text-danger');
                $status.append($('<span>').text((ddc ? '✓ ' + ddc + ' — ' : '') + (statusText || 'Selesai')));

                if (activeCode) {
                    $('#autoEddcSuggestions button[data-ddc]').each(function () {
                        var $b = $(this);
                        var isMatch = $b.attr('data-ddc') === activeCode;
                        $b.toggleClass('btn-success', isMatch).toggleClass('btn-outline-secondary', !isMatch);
                    });
                }
            }

            function renderInlineSuggestionPills(suggestions, activeDdc, aiEnabled, activeSource) {
                var $wrap = $('#autoEddcSuggestions');
                $wrap.empty();
                if ((!suggestions || !suggestions.length) && !aiEnabled) return;

                if (suggestions && suggestions.length) {
                    $wrap.append($('<span class="small text-muted mr-1">').text('Rekomendasi cepat (klik ganti):'));
                    $.each(suggestions, function (_, sug) {
                        var isActive = activeDdc && sug.ddc === activeDdc;
                        var $pill = $('<button type="button" class="btn btn-sm">')
                            .attr('data-ddc', sug.ddc)
                            .addClass(isActive ? 'btn-success' : 'btn-outline-secondary')
                            .text((isActive ? '✓ ' : '') + sug.ddc + ' • ' + (sug.label || sug.ddc))
                            .attr('title', 'Klik untuk langsung memakai ' + sug.call_number);
                        $pill.on('click', function () {
                            applyClassAndCallNumber(
                                sug.ddc,
                                sug.call_number,
                                sug.source_label || ('Dipilih dari rekomendasi (' + sug.label + ')'),
                                true,
                                sug.ddc
                            );
                            renderInlineSuggestionPills(suggestions, sug.ddc, aiEnabled, sug.source || '');
                        });
                        $wrap.append($pill);
                    });
                }

                if (aiEnabled && (!activeSource || activeSource.indexOf('byok_ai_') !== 0)) {
                    var $aiBtn = $('<button type="button" class="btn btn-sm btn-outline-info">')
                        .text('Tanya AI ✨')
                        .attr('title', 'Minta pendapat kedua dari API Key AI gratis Anda (Gemini / Groq)');
                    $aiBtn.on('click', function () {
                        runAutoClassifyCallNumber(true, '', true);
                    });
                    $wrap.append($aiBtn);
                }
            }

            function copyTextToClipboard(text, onDone) {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        if (onDone) onDone(true);
                    }).catch(function () {
                        if (onDone) onDone(false);
                    });
                } else {
                    var $tmp = $('<textarea>').val(text).css({ position: 'fixed', left: '-9999px' }).appendTo('body');
                    $tmp[0].select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) {}
                    $tmp.remove();
                    if (onDone) onDone(ok);
                }
            }

            function setSelectOptionIfEmpty(selector, opt) {
                if (!opt || !opt.value) return;
                var $el = $(selector);
                var cur = $.trim($el.val() || '');
                if (cur !== '' && cur !== 'NONE' && cur !== '0') return;
                if ($el.find('option').filter(function () { return $(this).val() === String(opt.value); }).length === 0) {
                    $el.append(new Option(opt.label || opt.value, opt.value, true, true));
                }
                $el.val(String(opt.value)).trigger('change').trigger('chosen:updated').trigger('liszt:updated');
            }

            function runIsbnQuickLookup() {
                var $btn = $('#btnFetchIsbnMeta');
                var $status = $('#isbnLookupStatus');
                var isbnVal = $.trim($('#isbn_issn').val() || '');
                var digits = isbnVal.replace(/[^0-9Xx]/g, '');
                if (digits.length !== 10 && digits.length !== 13) {
                    $status.removeClass('text-success text-muted').addClass('text-danger')
                        .text('Masukkan ISBN 10 atau 13 digit yang valid terlebih dahulu.');
                    $('#isbn_issn').focus();
                    return;
                }

                var basePayload = collectFormClassifyPayload();
                var origText = $btn.text();
                $btn.prop('disabled', true).text('Mencari ISBN...');
                $status.removeClass('text-danger text-success').addClass('text-muted')
                    .text('Mengambil metadata & DDC gratis dari Open Library + Library of Congress SRU...');

                $.ajax({
                    url: '<?php echo MWB ?>bibliography/ajax_isbn_lookup.php',
                    method: 'POST',
                    contentType: 'application/json; charset=utf-8',
                    dataType: 'json',
                    data: JSON.stringify({
                        isbn: digits,
                        biblioID: basePayload.biblioID,
                        applyRelations: true,
                        currentTitle: basePayload.title,
                        currentSor: basePayload.sor,
                        currentNotes: basePayload.notes,
                        currentAuthors: basePayload.authors,
                        currentTopics: basePayload.topics
                    })
                }).done(function (res) {
                    if (!res || !res.ok) {
                        $status.removeClass('text-muted text-success').addClass('text-danger')
                            .text((res && res.message) ? res.message : 'Gagal menarik metadata ISBN.');
                        return;
                    }

                    if (!res.found || !res.metadata) {
                        $status.removeClass('text-muted text-success').addClass('text-danger')
                            .text('ISBN tidak ditemukan di Open Library / Library of Congress (umum untuk buku lokal). Gunakan tombol "Cek KDT Perpusnas ↗" di baris Call Number.');
                        return;
                    }

                    var m = res.metadata;
                    var filled = [];
                    if (!$.trim($('#title').val() || '') && m.title) { $('#title').val(m.title); filled.push('Judul'); }
                    if (!$.trim($('#sor').val() || '') && m.sor) { $('#sor').val(m.sor); filled.push('SOR'); }
                    if (!$.trim($('#year').val() || '') && m.publish_year) { $('#year').val(m.publish_year); filled.push('Tahun'); }
                    if (!$.trim($('#collation').val() || '') && m.collation) { $('#collation').val(m.collation); filled.push('Kolasi'); }
                    if (!$.trim($('#notes').val() || '') && m.notes) { $('#notes').val(m.notes); filled.push('Abstrak'); }
                    if (!$.trim($('#getUrl').val() || '') && m.cover_url) { $('#getUrl').val(m.cover_url); filled.push('URL Sampul'); }

                    if (res.publisher_option) {
                        var prevPub = $.trim($('#publisherID').val() || '');
                        setSelectOptionIfEmpty('#publisherID', res.publisher_option);
                        if (prevPub === '' || prevPub === 'NONE') filled.push('Penerbit');
                    }
                    if (res.place_option) {
                        var prevPlc = $.trim($('#placeID').val() || '');
                        setSelectOptionIfEmpty('#placeID', res.place_option);
                        if (prevPlc === '' || prevPlc === 'NONE') filled.push('Kota');
                    }

                    var qs = basePayload.biblioID > 0 ? ('?biblioID=' + basePayload.biblioID + '&block=1') : '?block=1';
                    if (res.authors_updated) {
                        $('#authorIframe').attr('src', '<?php echo MWB ?>bibliography/iframe_author.php' + qs);
                        filled.push('Pengarang');
                    }
                    if (res.topics_updated) {
                        $('#topicIframe').attr('src', '<?php echo MWB ?>bibliography/iframe_topic.php' + qs);
                        filled.push('Subjek');
                    }

                    var srcNames = (m.sources_used && m.sources_used.length) ? m.sources_used.join(' + ') : 'Online';
                    $status.removeClass('text-danger text-muted').addClass('text-success')
                        .text('✓ Data ditemukan dari ' + srcNames + (filled.length ? ' — terisi: ' + filled.join(', ') + '.' : ' (kolom teks sudah terisi manual).'));

                    if (res.classify) {
                        applyClassAndCallNumber(
                            res.classify.classification,
                            res.classify.call_number,
                            res.classify.source_label || 'Klasifikasi & Call Number otomatis selesai',
                            res.classify.source !== 'manual_class',
                            res.classify.classification
                        );
                        renderInlineSuggestionPills(
                            res.classify.suggestions || [],
                            res.classify.classification,
                            Boolean(res.classify.ai_enabled),
                            res.classify.source || ''
                        );
                    }
                }).fail(function (xhr) {
                    $status.removeClass('text-muted text-success').addClass('text-danger')
                        .text('Gagal menghubungi lookup ISBN (' + (xhr.status || 'network') + ').');
                }).always(function () {
                    $btn.prop('disabled', false).text(origText);
                });
            }

            function runPasteDdcFromClipboard() {
                var applyPastedText = function (rawText) {
                    var str = $.trim(rawText || '');
                    var match = str.match(/\b(\d{3}(?:\.\d+(?:\/\d+)*)?)\b/);
                    if (!match) {
                        str = window.prompt('Tempel atau ketik nomor DDC dari browser (contoh: 297.4 atau 005.133):', '') || '';
                        match = $.trim(str).match(/(\d{3}(?:\.\d+(?:\/\d+)*)?)/);
                    }
                    if (!match) return;
                    var cleanDdc = match[1].replace(/\//g, '');
                    var $cls = $('#class');
                    if ($cls.find('option').filter(function () { return $(this).val() === cleanDdc; }).length === 0) {
                        $cls.append(new Option(cleanDdc, cleanDdc, true, true));
                    }
                    isAutoSettingClass = true;
                    $cls.val(cleanDdc).trigger('chosen:updated').trigger('liszt:updated').trigger('change');
                    isAutoSettingClass = false;
                    $cls.data('auto-classified', false);

                    var basePayload = collectFormClassifyPayload();
                    $.ajax({
                        url: '<?php echo MWB ?>bibliography/ajax_auto_classify.php',
                        method: 'POST',
                        contentType: 'application/json; charset=utf-8',
                        dataType: 'json',
                        data: JSON.stringify($.extend({}, basePayload, {
                            currentClass: cleanDdc,
                            respectManualClass: true,
                            skipOnline: true,
                            manualLabel: 'Tempel dari Clipboard'
                        }))
                    }).done(function (res) {
                        if (res && res.ok) {
                            applyClassAndCallNumber(res.classification, res.call_number, res.source_label, false, res.classification);
                            renderInlineSuggestionPills(res.suggestions || [], res.classification, Boolean(res.ai_enabled), res.source || '');
                        }
                    });
                };

                if (navigator.clipboard && navigator.clipboard.readText) {
                    navigator.clipboard.readText().then(applyPastedText).catch(function () {
                        applyPastedText('');
                    });
                } else {
                    applyPastedText('');
                }
            }

            function openPerpusnasShortcut() {
                var isbn = $.trim($('#isbn_issn').val() || '').replace(/[^0-9Xx]/g, '');
                var title = $.trim($('#title').val() || '');
                var clipText = isbn || title;
                if (clipText) {
                    copyTextToClipboard(clipText, function () {
                        $('#autoCallNumberStatus').removeClass('text-danger text-success').addClass('text-muted')
                            .text('Disalin "' + clipText + '" — tekan Ctrl+V di pencarian OPAC Perpusnas, lalu klik "Tempel DDC Clipboard" setelah menyalin nomor klasifikasi.');
                    });
                }
                window.open('https://opac.perpusnas.go.id/', '_blank', 'noopener');
            }

            function openIddcShortcut() {
                var base = collectFormClassifyPayload();
                var parts = [];
                if (base.title) parts.push('Judul: ' + base.title);
                if (base.topics && base.topics.length) parts.push('Subjek: ' + base.topics.join(', '));
                if (base.sor) parts.push('Pengarang: ' + base.sor);
                var clipText = parts.join(' | ');
                if (clipText) {
                    copyTextToClipboard(clipText, function () {
                        $('#autoCallNumberStatus').removeClass('text-danger text-success').addClass('text-muted')
                            .text('Judul & subjek sudah disalin — tempel (Ctrl+V) di halaman iDDC, lalu klik "Tempel DDC Clipboard" setelah mendapat kode DDC.');
                    });
                }
                window.open('https://pustakawan.org/iddc.php', '_blank', 'noopener');
            }

            function runAutoClassifyCallNumber(forceClassify, manualLabel, forceAi) {
                var $btn = $('#btnAutoCallNumber');
                var $status = $('#autoCallNumberStatus');
                var basePayload = collectFormClassifyPayload();
                if (!basePayload.title) {
                    $status.removeClass('text-success text-muted').addClass('text-danger')
                        .text('Isi kolom Judul (Title) terlebih dahulu sebelum membuat Call Number otomatis.');
                    $('#title').focus();
                    return;
                }

                var curClass = $.trim($('#class').val() || '');
                if (curClass === 'NONE') curClass = '';
                var wasAuto = Boolean($('#class').data('auto-classified'));
                var respectManual = !forceClassify && curClass !== '' && !wasAuto;

                var origText = $btn.text();
                $btn.prop('disabled', true).text(forceAi ? 'Menanya AI...' : 'Memproses...');
                $status.removeClass('text-danger text-success').addClass('text-muted')
                    .text(forceAi ? 'Meminta rekomendasi AI (Gemini / Groq)...' : 'Memeriksa klasifikasi (memori lokal / ISBN / bagan e-DDC)...');

                var payload = $.extend({}, basePayload, {
                    currentClass: curClass,
                    respectManualClass: respectManual && !forceAi,
                    manualLabel: manualLabel || '',
                    forceAi: Boolean(forceAi)
                });

                $.ajax({
                    url: '<?php echo MWB ?>bibliography/ajax_auto_classify.php',
                    method: 'POST',
                    contentType: 'application/json; charset=utf-8',
                    dataType: 'json',
                    data: JSON.stringify(payload)
                }).done(function (res) {
                    if (!res || !res.ok) {
                        $status.removeClass('text-muted text-success').addClass('text-danger')
                            .text((res && res.message) ? res.message : 'Gagal membuat klasifikasi otomatis.');
                        return;
                    }

                    applyClassAndCallNumber(
                        res.classification,
                        res.call_number,
                        res.source_label || 'Selesai',
                        res.source !== 'manual_class',
                        res.classification
                    );

                    if (res.source === 'manual_class') {
                        var $relink = $('<a href="#" class="ml-2 text-primary font-weight-bold">[Deteksi Ulang Klasifikasi]</a>');
                        $relink.on('click', function (ev) {
                            ev.preventDefault();
                            runAutoClassifyCallNumber(true);
                        });
                        $status.append($relink);
                    }

                    renderInlineSuggestionPills(res.suggestions || [], res.classification, Boolean(res.ai_enabled), res.source || '');
                }).fail(function (xhr) {
                    $status.removeClass('text-muted text-success').addClass('text-danger')
                        .text('Gagal menghubungi layanan klasifikasi (' + (xhr.status || 'network') + ').');
                }).always(function () {
                    $btn.prop('disabled', false).text(origText);
                });
            }

            function selectEddcItem(item) {
                var code = item.ddc || '';
                var cn = item.call_number || code;
                var labelText = item.label_id || item.label_en || code;
                applyClassAndCallNumber(
                    code,
                    cn,
                    'Dipilih dari e-DDC (' + labelText + ')',
                    false,
                    code
                );
                var $relink = $('<a href="#" class="ml-2 text-primary font-weight-bold">[Deteksi Ulang Klasifikasi]</a>');
                $relink.on('click', function (ev) {
                    ev.preventDefault();
                    runAutoClassifyCallNumber(true);
                });
                $('#autoCallNumberStatus').append($relink);
                closeEddcModal();
            }

            function renderEddcModalData(res) {
                var $quickWrap = $('#eddcModalQuickWrap');
                var $quick = $('#eddcModalQuickRecs');
                $quick.empty();
                var recs = (res && res.recommendations) ? res.recommendations : [];
                if (recs.length > 0) {
                    $quickWrap.show();
                    $.each(recs, function (_, rec) {
                        var $qBtn = $('<button type="button" class="btn btn-sm btn-outline-primary">')
                            .text(rec.ddc + ' • ' + rec.label_id + ' → ' + (rec.call_number || rec.ddc));
                        $qBtn.on('click', function () {
                            selectEddcItem(rec);
                        });
                        $quick.append($qBtn);
                    });
                } else {
                    $quickWrap.hide();
                }

                var $tbody = $('#eddcResultsBody');
                $tbody.empty();
                var rows = (res && res.results) ? res.results : [];
                if (!rows.length) {
                    $tbody.append('<tr><td colspan="4" class="text-center text-muted py-3">Tidak ada kode DDC yang cocok dengan pencarian.</td></tr>');
                    return;
                }

                $.each(rows, function (_, row) {
                    var $tr = $('<tr style="cursor:pointer;">');
                    $tr.append($('<td class="font-weight-bold text-info">').text(row.ddc));

                    var $labelCell = $('<td>');
                    $labelCell.append($('<div class="font-weight-bold">').text(row.label_id || ''));
                    if (row.label_en) {
                        $labelCell.append($('<div class="small text-muted">').text(row.label_en));
                    }
                    $tr.append($labelCell);

                    var badgeCls = row.source === 'custom' ? 'badge-primary' : 'badge-secondary';
                    $tr.append($('<td>').append($('<span class="badge ' + badgeCls + '">').text(row.source_badge || 'e-DDC')));

                    var $actBtn = $('<button type="button" class="btn btn-sm btn-primary eddc-pick-btn">')
                        .text('Pakai ' + row.ddc);
                    $actBtn.on('click', function (ev) {
                        ev.stopPropagation();
                        selectEddcItem(row);
                    });
                    var $actCell = $('<td>').append($actBtn);
                    if (row.call_number && row.call_number !== row.ddc) {
                        $actCell.append($('<div class="small text-muted mt-1">').text(row.call_number));
                    }
                    $tr.append($actCell);

                    $tr.on('click', function () {
                        selectEddcItem(row);
                    });
                    $tbody.append($tr);
                });
            }

            function loadEddcSearch() {
                var basePayload = collectFormClassifyPayload();
                var reqData = $.extend({}, basePayload, {
                    q: $.trim($('#eddcSearchInput').val() || ''),
                    mainClass: eddcActiveMain
                });

                $('#eddcResultsBody').html('<tr><td colspan="4" class="text-center text-muted py-3">Mencari bagan e-DDC...</td></tr>');
                $.ajax({
                    url: '<?php echo MWB ?>bibliography/ajax_eddc_search.php',
                    method: 'POST',
                    contentType: 'application/json; charset=utf-8',
                    dataType: 'json',
                    data: JSON.stringify(reqData)
                }).done(function (res) {
                    if (!res || !res.ok) {
                        $('#eddcResultsBody').html('<tr><td colspan="4" class="text-center text-danger py-3">Gagal memuat bagan e-DDC.</td></tr>');
                        return;
                    }
                    renderEddcModalData(res);
                }).fail(function () {
                    $('#eddcResultsBody').html('<tr><td colspan="4" class="text-center text-danger py-3">Gagal menghubungi endpoint e-DDC.</td></tr>');
                });
            }

            function openEddcModal() {
                $('#eddcBrowserModal').fadeIn(120);
                loadEddcSearch();
                setTimeout(function () {
                    $('#eddcSearchInput').trigger('focus');
                }, 140);
            }

            function closeEddcModal() {
                $('#eddcBrowserModal').fadeOut(100);
            }

            $(document).off('.eddcAuto')
                .on('click.eddcAuto', '#btnFetchIsbnMeta', function () {
                    runIsbnQuickLookup();
                })
                .on('keydown.eddcAuto', '#isbn_issn', function (ev) {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        runIsbnQuickLookup();
                    }
                })
                .on('click.eddcAuto', '#btnPasteDdcClipboard', function () {
                    runPasteDdcFromClipboard();
                })
                .on('click.eddcAuto', '#btnOpenPerpusnasKdt, .eddc-shortcut-perpusnas', function () {
                    openPerpusnasShortcut();
                })
                .on('click.eddcAuto', '#btnOpenIddcAi, .eddc-shortcut-iddc', function () {
                    openIddcShortcut();
                })
                .on('click.eddcAuto', '#btnAutoCallNumber', function () {
                    runAutoClassifyCallNumber(false);
                })
                .on('click.eddcAuto', '#btnOpenEddcModal', function () {
                    openEddcModal();
                })
                .on('click.eddcAuto', '#btnCloseEddcModal', function () {
                    closeEddcModal();
                })
                .on('click.eddcAuto', '#eddcBrowserModal', function (ev) {
                    if (ev.target === this) closeEddcModal();
                })
                .on('keydown.eddcAuto', function (ev) {
                    if (ev.key === 'Escape' && $('#eddcBrowserModal').is(':visible')) {
                        closeEddcModal();
                    }
                })
                .on('click.eddcAuto', '.eddc-tab-btn', function () {
                    eddcActiveMain = $(this).attr('data-main') || 'all';
                    $('#eddcClassTabs .eddc-tab-btn').each(function () {
                        var $t = $(this);
                        var isCustom = $t.attr('data-main') === 'custom';
                        var active = $t.attr('data-main') === eddcActiveMain;
                        $t.removeClass('btn-info btn-primary btn-outline-secondary btn-outline-primary');
                        if (active) {
                            $t.addClass(isCustom ? 'btn-primary' : 'btn-info');
                        } else {
                            $t.addClass(isCustom ? 'btn-outline-primary' : 'btn-outline-secondary');
                        }
                    });
                    loadEddcSearch();
                })
                .on('input.eddcAuto', '#eddcSearchInput', function () {
                    clearTimeout(eddcSearchTimer);
                    eddcSearchTimer = setTimeout(loadEddcSearch, 200);
                })
                .on('click.eddcAuto', '#btnClearEddcSearch', function () {
                    $('#eddcSearchInput').val('');
                    eddcActiveMain = 'all';
                    $('#eddcClassTabs .eddc-tab-btn[data-main="all"]').trigger('click');
                });

            $('.removeImage').click(function (e) {
                if (confirm('Are you sure you want to permanently remove this image?')) {
                    return true;
                } else {
                    return false;
                }
            });

            $(document).on('change', '.custom-file-input', function () {
                // $('#imageFilename img').attr('src',document.getElementById("image").files[0].name);
                var input = document.querySelector("#image");
                var fReader = new FileReader();
                fReader.readAsDataURL(input.files[0]);
                fReader.onloadend = function (event) {
                    var img = document.querySelector("#imageFilename img");
                    img.src = event.target.result;
                }
                let fileName = $(this).val().replace(/\\/g, '/').replace(/.*\//, '');
                $(this).parent('.custom-file').find('.custom-file-label').text(fileName);
            });

            $('#getImage').click(function () {
                $.post("<?php echo MWB ?>bibliography/scrape_image.php", {imageURL: $('#getUrl').val()})
                    .done(function (data) {
                        if (data.status == 'VALID') {
                            $('#base64picstring').val(data.image);
                            $('#imageFilename img').attr('src', data.message);
                        } else {
                            $('#base64picstring, #getUrl').val('');
                            parent.toastr.error("<?php echo __('Current url is not valid or your internet is down.') ?>", "Bibliography Image", {
                                "closeButton": true,
                                "debug": false,
                                "newestOnTop": false,
                                "progressBar": false,
                                "positionClass": "toast-top-right",
                                "preventDuplicates": false,
                                "onclick": null,
                                "showDuration": 300,
                                "hideDuration": 1000,
                                "timeOut": 5000,
                                "extendedTimeOut": 1000,
                                "showEasing": "swing",
                                "hideEasing": "linear",
                                "showMethod": "fadeIn",
                                "hideMethod": "fadeOut"
                            })
                        }
                    });
            });

            <?php
            if (isset($js) && !empty($js))
            {
                echo $js;
            }
            ?>
        });
    </script>
    <?php
} else {
    # CHECK ACCESS
    if ($_SESSION['uid'] != 1) {
        if (!utility::haveAccess('bibliography.bibliography-list')) {
            die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
        }
    }

    # ADV LOG SYSTEM - STIIL EXPERIMENTAL
    $log = new AlLibrarian('1151', array("username" => $_SESSION['uname'], "uid" => $_SESSION['uid'], "realname" => $_SESSION['realname']));

    require SIMBIO . 'simbio_UTILS/simbio_tokenizecql.inc.php';
    require MDLBS . 'bibliography/biblio_utils.inc.php';
    require LIB . 'biblio_list_model.inc.php';

    // number of records to show in list
    $biblio_result_num = ($sysconf['biblio_result_num'] > 100) ? 100 : $sysconf['biblio_result_num'];

    // create datagrid
    $datagrid = new simbio_datagrid();

    // index choice (fallback to DefaultEngine table `biblio` when `search_biblio` is still empty, matching OPAC behavior)
    $search_engine = Engine::active();
    $use_index_table = false;
    if ($search_engine != DefaultEngine::class) {
        $chk_idx = $dbs->query('SELECT 1 FROM search_biblio LIMIT 1');
        if ($chk_idx && $chk_idx->num_rows > 0) {
            $use_index_table = true;
        }
    }
    $GLOBALS['slims_biblio_use_index_table'] = $use_index_table;
    if ($use_index_table) {
        if ($search_engine == SphinxSearchEngine::class) {
            require LIB . 'sphinx/sphinxapi.php';
            require LIB . 'biblio_list_sphinx.inc.php';
        } else {
            require LIB . 'biblio_list_index.inc.php';
        }

        // table spec
        $table_spec = 'search_biblio AS `index` LEFT JOIN item ON `index`.biblio_id=item.biblio_id';
        $str_criteria = 'index.biblio_id IS NOT NULL';
        if ($can_read AND $can_write) {
            $datagrid->setSQLColumn('index.biblio_id', 'index.title AS \'' . __('Title') . '\'', 'index.labels', 'index.image',
                'index.author',
                'index.edition AS \'' . __('Edition') . '\'',
                'index.isbn_issn AS \'' . __('ISBN/ISSN') . '\'',
                'IF(COUNT(item.item_id)>0, COUNT(item.item_id), \'<strong style="color: #f00;">' . __('None') . '</strong>\') AS \'' . __('Copies') . '\'',
                'index.last_update AS \'' . __('Last Update') . '\'');
            $datagrid->modifyColumnContent(1, 'callback{showTitleAuthors}');
        } else {
            $datagrid->setSQLColumn('index.title AS \'' . __('Title') . '\'', 'index.author', 'index.labels', 'index.image',
                'index.isbn_issn AS \'' . __('ISBN/ISSN') . '\'',
                'IF(COUNT(item.item_id)>0, COUNT(item.item_id), \'<strong style="color: #f00;">' . __('None') . '</strong>\') AS \'' . __('Copies') . '\'',
                'index.last_update AS \'' . __('Last Update') . '\'');
            $datagrid->modifyColumnContent(1, 'callback{showTitleAuthors}');
        }
        $datagrid->invisible_fields = array(1, 2, 3);
        $datagrid->setSQLorder('index.last_update DESC');

        // set group by
        $datagrid->sql_group_by = 'index.biblio_id';

    } else {
        require LIB . 'biblio_list.inc.php';

        // table spec
        $table_spec = 'biblio LEFT JOIN item ON biblio.biblio_id=item.biblio_id';
        $str_criteria = 'biblio.biblio_id IS NOT NULL';
        if ($can_read AND $can_write) {
            $datagrid->setSQLColumn('biblio.biblio_id', 'biblio.biblio_id AS bid',
                'biblio.title AS \'' . __('Title') . '\'',
                'biblio.isbn_issn AS \'' . __('ISBN/ISSN') . '\'',
                'IF(COUNT(item.item_id)>0, COUNT(item.item_id), \'<strong style="color: #f00;">' . __('None') . '</strong>\') AS \'' . __('Copies') . '\'',
                'biblio.last_update AS \'' . __('Last Update') . '\'');
            $datagrid->modifyColumnContent(2, 'callback{showTitleAuthors}');
        } else {
            $datagrid->setSQLColumn('biblio.biblio_id AS bid', 'biblio.title AS \'' . __('Title') . '\'',
                'biblio.isbn_issn AS \'' . __('ISBN/ISSN') . '\'',
                'IF(COUNT(item.item_id)>0, COUNT(item.item_id), \'<strong style="color: #f00;">' . __('None') . '</strong>\') AS \'' . __('Copies') . '\'',
                'biblio.last_update AS \'' . __('Last Update') . '\'');
            // modify column value
            $datagrid->modifyColumnContent(1, 'callback{showTitleAuthors}');
        }
        $datagrid->invisible_fields = array(0);
        $datagrid->setSQLorder('biblio.last_update DESC');

        // set group by
        $datagrid->sql_group_by = 'biblio.biblio_id';
    }

    $stopwords = "@\sAnd\s|\sOr\s|\sNot\s|\sThe\s|\sDan\s|\sAtau\s|\sAn\s|\sA\s@i";

    // is there any search
    if (isset($_GET['keywords']) AND $_GET['keywords']) {
        $keywords = $dbs->escape_string(trim($_GET['keywords']));
        $keywords = preg_replace($stopwords, ' ', $keywords);
        $searchable_fields = array('title', 'author', 'subject', 'isbn', 'publisher');
        if ($_GET['field'] != '0' AND in_array($_GET['field'], $searchable_fields)) {
            $field = $_GET['field'];
            $search_str = $field . '=' . $keywords;
        } else {
            $search_str = '';
            foreach ($searchable_fields as $search_field) {
                $search_str .= $search_field . '=' . $keywords . ' OR ';
            }
            $search_str = substr_replace($search_str, '', -4);
        }
        $biblio_list = new biblio_list($dbs, $biblio_result_num);
        $criteria = $biblio_list->setSQLcriteria($search_str);
        $str_criteria .= ' AND (' . $criteria['sql_criteria'] . ')';
    }

    if (isset($_GET['opac_hide']) && $_GET['opac_hide'] != '') {
        $opac_hide = $dbs->escape_string($_GET['opac_hide']);
        $str_criteria .= ' AND opac_hide =' . $opac_hide;
    }

    if (isset($_GET['promoted']) && $_GET['promoted'] != '') {
        $promoted = $dbs->escape_string($_GET['promoted']);
        $str_criteria .= ' AND promoted =' . $promoted;
    }
    //debug
    //echo $str_criteria;

    $datagrid->setSQLcriteria($str_criteria);

    // set table and table header attributes
    $datagrid->table_attr = 'id="dataList" class="s-table table"';
    $datagrid->table_header_attr = 'class="dataListHeader" style="font-weight: bold;"';
    // set delete proccess URL
    $datagrid->chbox_form_URL = $_SERVER['PHP_SELF'];
    $datagrid->debug = true;

    // execute registered hook
    Plugins::run(Plugins::BIBLIOGRAPHY_BEFORE_DATAGRID_OUTPUT);

    // put the result into variables
    $datagrid_result = $datagrid->createDataGrid($dbs, $table_spec, $biblio_result_num, ($can_read AND $can_write));
    if (isset($_GET['keywords']) AND $_GET['keywords']) {
        $msg = str_replace('{result->num_rows}', $datagrid->num_rows, __('Found <strong>{result->num_rows}</strong> from your keywords')); //mfc
        echo '<div class="infoBox">' . $msg . ' : "' . htmlentities($_GET['keywords']) . '"<div>' . __('Query took') . ' <b>' . $datagrid->query_time . '</b> ' . __('second(s) to complete') . '</div></div>'; //mfc
    }

    echo $datagrid_result;
}
/* main content end */
