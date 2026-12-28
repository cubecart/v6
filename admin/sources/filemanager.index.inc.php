<?php
/**
 * CubeCart v6
 * ========================================
 * CubeCart is a registered trade mark of CubeCart Limited
 * Copyright CubeCart Limited 2026. All rights reserved.
 * UK Private Limited Company No. 5323904
 * ========================================
 * Web:   https://www.cubecart.com
 * Email:  hello@cubecart.com
 * License:  GPL-3.0 https://www.gnu.org/licenses/quick-guide-gplv3.html
 */
if (!defined('CC_INI_SET')) {
    die('Access Denied');
}
Admin::getInstance()->permissions('filemanager', CC_PERM_READ, true);


if(isset($_GET['download_file']) && !empty($_GET['download_file']) && is_string($_GET['download_file'])) {
    $file = base64_decode($_GET['download_file']);
    $file = ltrim($file, DIRECTORY_SEPARATOR);
    $file = ltrim($file, '/');
    $file = CC_ROOT_DIR.'/'.$file;
    $real = realpath($file);
    // Only files the file manager looks after can be downloaded: those in the files and images/source folders
    $deliver = false;
    if($real !== false && is_file($real) && substr(basename($real), 0, 1) !== '.') {
        foreach (array(CC_ROOT_DIR.'/files', CC_ROOT_DIR.'/images/source') as $folder) {
            $folder = realpath($folder);
            if ($folder !== false && strpos($real, $folder.DIRECTORY_SEPARATOR) === 0) {
                $deliver = true;
                break;
            }
        }
    }
    if($deliver) {
        deliverFile($real);
    }
}

if (isset($_POST['cancel'])) {
    httpredir(currentPage(array('fm-edit')));
}
if (isset($_POST['filter-update']) && isset($_POST['filter']['subdir'])) {
    httpredir(currentPage(null, array('subdir' => urlencode($_POST['filter']['subdir']))));
}

$select_button = false;
if (isset($_GET['mode'])) {
    switch (strtolower($_GET['mode'])) {
    case 'fckfile':
        $GLOBALS['main']->hideNavigation(true);
        $select_button = true;
    case 'digital':
        $mode = FileManager::FM_FILETYPE_DL;
        break;
    case 'fck':
        $GLOBALS['main']->hideNavigation(true);
        $select_button = true;
        // no break
    default:
        $mode = FileManager::FM_FILETYPE_IMG;
    }
} else {
    $mode = FileManager::FM_FILETYPE_IMG;
}


$subdir = (isset($_GET['subdir'])) ? urldecode($_GET['subdir']) : '';

$fm  = new FileManager($mode, $subdir);

if (isset($_GET['rebuild']) && Admin::getInstance()->permissions('filemanager', CC_PERM_EDIT)) {
    if ($fm->buildDatabase()) {
        $GLOBALS['main']->successMessage($lang['filemanager']['notify_list_update']);
    } else {
        $GLOBALS['main']->errorMessage($lang['filemanager']['error_list_update']);
    }
    httpredir(currentPage(array('rebuild')));
}

if(isset($_FILES['file0']) && $_FILES['file0']['size']==0) {
    unset($_FILES);
}

// Replace existing file (preserve file_id so product/category references survive).
if (isset($_FILES['replacement']) && !empty($_POST['file_id']) && is_numeric($_POST['file_id']) && Admin::getInstance()->permissions('filemanager', CC_PERM_EDIT)) {
    if ($_FILES['replacement']['size'] > 0) {
        if ($fm->replaceFile((int)$_POST['file_id'], $_FILES['replacement'])) {
            $GLOBALS['main']->successMessage($lang['filemanager']['notify_file_replaced'] ?? 'File replaced.');
        } else {
            $GLOBALS['main']->errorMessage($lang['filemanager']['error_file_replace'] ?? 'Could not replace file (extension must match).');
        }
        httpredir(currentPage(null, array('fm-edit' => (int)$_POST['file_id'])));
    }
    unset($_FILES['replacement']);
}

if ((!empty($_FILES)) && Admin::getInstance()->permissions('filemanager', CC_PERM_EDIT)) {
    $upload_result = $fm->upload();
    // XHR uploads (Dropzone on the product image-picker tab) need the new
    // file_ids back so the picker can auto-select them. The flash-message +
    // redirect path is still used for non-AJAX form posts.
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') === 0;
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        if ($upload_result) {
            echo json_encode(array(
                'success'  => true,
                'file_ids' => is_array($upload_result)
                    ? array_values(array_map('intval', $upload_result))
                    : array(),
            ));
        } else {
            http_response_code(400);
            echo json_encode(array('success' => false));
        }
        exit;
    }
    if ($upload_result) {
        if (count($_FILES)>1) {
            $GLOBALS['main']->successMessage($lang['filemanager']['notify_files_upload']);
        } elseif ( (isset($_FILES['file0']) && $_FILES['file0']['size']>0) || (isset($_FILES['file']) && $_FILES['file']['size']>0) ) {
            $GLOBALS['main']->successMessage($lang['filemanager']['notify_file_upload']);
        }
    } else {
        $GLOBALS['main']->errorMessage($lang['filemanager']['error_file_upload']);
    }
    httpredir(currentPage());
}

// Bulk move — runs before bulk delete so the same checkbox set can drive either action via submit-button name.
if (isset($_POST['bulk_move']) && !empty($_POST['multi_delete']) && !empty($_POST['move_to_folder']) && Admin::getInstance()->permissions('filemanager', CC_PERM_EDIT)) {
    $moved = 0;
    foreach ((array)$_POST['multi_delete'] as $item) {
        if (is_numeric($item) && $fm->moveFile((int)$item, (string)$_POST['move_to_folder'])) {
            $moved++;
        }
    }
    if ($moved > 0) {
        $GLOBALS['main']->successMessage(sprintf($lang['filemanager']['notify_files_moved'] ?? '%d file(s) moved.', $moved));
    } else {
        $GLOBALS['main']->errorMessage($lang['filemanager']['error_file_moved']);
    }
    httpredir(currentPage());
}

if ((isset($_GET['delete']) || isset($_POST['multi_delete'])) && Admin::getInstance()->permissions('filemanager', CC_PERM_DELETE)) {
    if(isset($_GET['delete'])) {
        $items = array($_GET['delete']);
    } else {
        $items = $_POST['multi_delete'];
    }
    $plural = count($items) > 1 ? 's' : '';
    foreach($items as $item) {
        if ($fm->delete($item)) {
            $GLOBALS['main']->successMessage($lang['filemanager']['notify_file'.$plural.'_delete']);
        } else {
            $GLOBALS['main']->errorMessage($lang['filemanager']['error_file'.$plural.'_delete']);
        }
    }
    httpredir(currentPage(array('delete')));
}

$post_max_size = ini_get('post_max_size');
$upload_max_filesize = ini_get('upload_max_filesize');

if ($post_max_size !== $upload_max_filesize) {
    $GLOBALS['smarty']->assign('UPLOAD_LIMIT_DESC', sprintf($lang['filemanager']['max_upload_diff'], $post_max_size, $upload_max_filesize));
} else {
    $GLOBALS['smarty']->assign('UPLOAD_LIMIT_DESC', sprintf($lang['filemanager']['max_upload_same'], $upload_max_filesize));
}
if(isset($_GET['source'])) {
    $GLOBALS['smarty']->assign('SOURCE', $_GET['source']);
}
if (isset($_GET['fm-edit']) && is_numeric($_GET['fm-edit'])) {
    $page_content = $fm->editor($_GET['fm-edit']);
} else {
    $GLOBALS['main']->addTabControl($lang['filemanager']['tab_files'], 'filemanager', null, null, false, '_self', null, "location.hash='filemanager'; location.reload();");
    $GLOBALS['main']->addTabControl($lang['filemanager']['file_upload'], 'upload');
    $GLOBALS['main']->addTabControl($lang['filemanager']['folder_create'], 'folder');
    $GLOBALS['main']->addTabControl($lang['filemanager']['tab_rebuild'], false, currentPage(null, array('rebuild' => 'true')));
    $page_content = $fm->admin($select_button);
}
