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
Admin::getInstance()->permissions('products', CC_PERM_READ, true);


if (!empty($_POST) && Admin::getInstance()->permissions('products', CC_PERM_EDIT)) {
    $changes = false;
    ## edit option group
    if (isset($_POST['edit_group']) && is_array($_POST['edit_group'])) {
        $updated = false;
        foreach ($_POST['edit_group'] as $key => $value) {
            // 0 no, 1 yes, 2 yes and the customer must choose (#4796)
            if (is_array($value) && isset($value['option_required'])) {
                $value['option_required'] = max(0, min(Catalogue::OPTION_REQUIRED_CHOOSE, (int)$value['option_required']));
            }
            if ($GLOBALS['db']->update('CubeCart_option_group', $value, array('option_id' => (int)$key))) {
                $updated = true;
                $changes = true;
            }
        }
        if ($updated) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_update']);
        }
    }

    ## edit attributes
    if (isset($_POST['edit_attribute']) && is_array($_POST['edit_attribute'])) {
        $updated = false;
        foreach ($_POST['edit_attribute'] as $key => $value) {
            if ($GLOBALS['db']->update('CubeCart_option_value', $value, array('value_id' => (int)$key))) {
                $updated = true;
                $changes = true;
            }
        }
        if ($updated) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_attrib_update']);
        }
    }

    ## Add options to a set
    if (!empty($_POST['set_id']) && !empty($_POST['add_to_set'])) {
        $set_id = (int)$_POST['set_id'];
        $added = false;
        $new_members = array();
        foreach ($_POST['add_to_set'] as $value) {
            if ($value[0] == 'g') {
                $value = substr($value, 1);
                list($option, $value) = explode('-', $value);
            } else {
                $option = $value;
                $value  = 0;
            }
            $record = array('set_id' => $set_id, 'option_id' => (int)$option, 'value_id' => (int)$value);
            if (isset($record) && !$GLOBALS['db']->select('CubeCart_options_set_member', array('set_member_id'), $record)) {
                if ($set_member_id = $GLOBALS['db']->insert('CubeCart_options_set_member', $record)) {
                    $added = true;
                    $changes = true;
                    $new_members[] = array('set_member_id' => (int)$set_member_id, 'option_id' => (int)$option, 'value_id' => (int)$value);
                }
            }
        }
        // Create option_assign records for products that already have this set (#2864)
        if (!empty($new_members) && ($set_products = $GLOBALS['db']->select('CubeCart_options_set_product', array('product_id'), array('set_id' => $set_id))) !== false) {
            foreach ($set_products as $sp) {
                foreach ($new_members as $member) {
                    $assign_check = array('product' => (int)$sp['product_id'], 'option_id' => $member['option_id'], 'value_id' => $member['value_id']);
                    if (!$GLOBALS['db']->select('CubeCart_option_assign', array('assign_id'), $assign_check)) {
                        $GLOBALS['db']->insert('CubeCart_option_assign', array_merge($assign_check, array(
                            'set_member_id' => $member['set_member_id'],
                            'set_enabled'   => 1,
                            'option_price'  => '0.00',
                            'option_weight' => '0.00',
                        )));
                    }
                }
            }
        }
        if ($added) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_attrib_added']);
        }
    }
    ## Remove options from a set
    if (isset($_POST['member_delete']) && Admin::getInstance()->permissions('products', CC_PERM_DELETE)) {
        $deleted = false;
        foreach ($_POST['member_delete'] as $set_member_id) {
            if ($GLOBALS['db']->delete('CubeCart_options_set_member', array('set_member_id' => (int)$set_member_id))) {
                $deleted = true;
                $changes = true;
            }
        }
        if ($deleted) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_attrib_delete']);
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_group_attrib_delete']);
        }
    }

    ## Group
    if (isset($_POST['add-group']) && !empty($_POST['add-group']['option_name'])) {
        if (isset($_POST['add-group']['option_required'])) {
            $_POST['add-group']['option_required'] = max(0, min(Catalogue::OPTION_REQUIRED_CHOOSE, (int)$_POST['add-group']['option_required']));
        }
        if ($GLOBALS['db']->insert('CubeCart_option_group', $_POST['add-group'])) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_create']);
            $changes = true;
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_group_create']);
        }
    }
    ## Value
    if (isset($_POST['add_attr'])) {
        $attributes_added = false;
        foreach ($_POST['add_attr'] as $option_id => $values) {
            $max = $GLOBALS['db']->select('CubeCart_option_value', array('MAX' => 'priority'), array('option_id' => (int)$option_id));
            $priority = ($max) ? (int)$max[0]['MAX_priority'] + 1 : 1;
            foreach ($values as $offset => $data) {
                $record = array(
                    'value_name' => $data['attr_name'],
                    'option_id'  => $option_id,
                    'priority'  => $priority,
                );
                if ($GLOBALS['db']->insert('CubeCart_option_value', $record)) {
                    $priority++;
                    $changes = true;
                    $attributes_added = true;
                }
            }
            if ($attributes_added) {
                $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_attrib_create']);
            } else {
                $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_attrib_create']);
            }
        }
    }
    ## Create Set
    if (isset($_POST['set_create']) && !empty($_POST['set_create']['set_name'])) {
        if ($new_set_id = $GLOBALS['db']->insert('CubeCart_options_set', $_POST['set_create'])) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_set_create']);
            $changes = true;
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_set_create']);
        }
    }
    // Reordering (#4736): each list that was dragged posts its new order as one
    // comma-separated field of IDs, so a save no longer posts a field for every group
    // and value. Lists that weren't reordered post nothing and aren't rewritten.
    if (isset($_POST['group_order']) && is_string($_POST['group_order']) && $_POST['group_order'] !== '') {
        $ids = array_values(array_filter(array_map('intval', explode(',', $_POST['group_order']))));
        foreach ($ids as $offset => $id) {
            $GLOBALS['db']->update('CubeCart_option_group', array('priority' => $offset + 1), array('option_id' => $id));
        }
        if (!empty($ids)) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_update']);
            $changes = true;
        }
    }
    if (isset($_POST['attr_order']) && is_array($_POST['attr_order'])) {
        $reordered = false;
        foreach ($_POST['attr_order'] as $option_id => $list) {
            if (!is_string($list) || $list === '') {
                continue;
            }
            $ids = array_values(array_filter(array_map('intval', explode(',', $list))));
            foreach ($ids as $offset => $id) {
                $GLOBALS['db']->update('CubeCart_option_value', array('priority' => $offset + 1), array('value_id' => $id, 'option_id' => (int)$option_id));
                $reordered = true;
            }
        }
        if ($reordered) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_attrib_update']);
            $changes = true;
        }
    }
    // The old one-field-per-row arrays are still accepted, for code that posts them.
    $priority_target = array(
        'group_priority' => array('CubeCart_option_group', 'option_id'),
        'attr_priority'  => array('CubeCart_option_value', 'value_id'),
    );

    foreach ($priority_target as $name => $table) {
        if (isset($_POST[$name]) && is_array($_POST[$name])) {
            $update = array();

            foreach ($_POST[$name] as $key => $id) {
                $update[$id]['priority'] = $key+1;
            }

            foreach ($update as $id => $array) {
                $GLOBALS['db']->update($table[0], $array, array($table[1] => $id), true);
            }
        }
    }
    if (!$changes) {
        $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_no_change']);
    }
    // Reopen the group that was showing on the Attributes tab, and the set that was
    // showing on the Option Sets tab (or the one just created), instead of the first.
    $keep = array();
    if (isset($_POST['add-value']['option_id']) && (int)$_POST['add-value']['option_id'] > 0) {
        $keep['option_group'] = (int)$_POST['add-value']['option_id'];
    }
    if (!empty($new_set_id)) {
        $keep['option_set'] = (int)$new_set_id;
    } elseif (!empty($_POST['set_id']) && (int)$_POST['set_id'] > 0) {
        $keep['option_set'] = (int)$_POST['set_id'];
    }
    httpredir(currentPage(null, $keep));
}

## Delete group/value/set
if (isset($_GET['delete']) && is_numeric($_GET['id']) && Admin::getInstance()->permissions('products', CC_PERM_DELETE)) {
    switch (strtolower($_GET['delete'])) {
    case 'group':
        ## remove dependancies
        $GLOBALS['db']->delete('CubeCart_options_set_member', array('option_id' => $_GET['id']));
        $GLOBALS['db']->delete('CubeCart_option_assign', array('option_id' => $_GET['id']));
        $GLOBALS['db']->delete('CubeCart_option_value', array('option_id' => $_GET['id']));

        ## remove itself
        if ($GLOBALS['db']->delete('CubeCart_option_group', array('option_id' => $_GET['id']))) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_delete']);
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_group_delete']);
        }
        $anchor = 'groups';
        break;
    case 'attribute':
        ## remove dependancies
        $GLOBALS['db']->delete('CubeCart_options_set_member', array('value_id' => $_GET['id']));
        $GLOBALS['db']->delete('CubeCart_option_assign', array('value_id' => $_GET['id']));
        ## remove itself
        if ($GLOBALS['db']->delete('CubeCart_option_value', array('value_id' => $_GET['id']))) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_attrib_delete']);
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_attrib_delete']);
        }
        $anchor = 'attributes';
        break;
    case 'set':
        if (($members = $GLOBALS['db']->select('CubeCart_options_set_member', array('set_member_id'), array('set_id' => $_GET['id']))) !== false) {
            foreach ($members as $member) {
                $member_list[] = $member['set_member_id'];
            }
            $GLOBALS['db']->update('CubeCart_option_assign', array('set_member_id' => 0), array('set_member_id' => $member_list));
        }
        ## remove dependancies
        $GLOBALS['db']->delete('CubeCart_options_set_member', array('set_id' => $_GET['id']));
        $GLOBALS['db']->delete('CubeCart_options_set_product', array('set_id' => $_GET['id']));
        ## remove itself
        if ($GLOBALS['db']->delete('CubeCart_options_set', array('set_id' => $_GET['id']))) {
            $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_set_delete']);
        } else {
            $GLOBALS['main']->errorMessage($lang['catalogue']['error_option_set_delete']);
        }

        $anchor = 'sets';
    }
    httpredir(currentPage(array('delete', 'id')), $anchor);
}

## Update groups/values/sets
if (isset($_POST['group']) && Admin::getInstance()->permissions('products', CC_PERM_EDIT)) {
    $updated = false;
    foreach ($_POST['group'] as $id => $data) {
        if (is_array($data) && is_numeric($id)) {
            if ($GLOBALS['db']->update('CubeCart_option_group', $data, array('option_id' => $id))) {
                $updated = true;
            }
        }
    }
    if ($updated) {
        $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_group_update']);
    }
    httpredir(currentPage(), 'groups');
}
if (isset($_POST['value']) && Admin::getInstance()->permissions('products', CC_PERM_EDIT)) {
    foreach ($_POST['value'] as $id => $data) {
        # if (!empty($name) && is_numeric($id)) {
        #  $GLOBALS['db']->update('CubeCart_option_group', array('option_name' => $name), array('option_id' => $id));
        # }
    }
    $GLOBALS['main']->successMessage($lang['catalogue']['notify_option_attrib_update']);
    httpredir(currentPage(), 'attributes');
}


##########################################################

$GLOBALS['main']->addTabControl($lang['catalogue']['title_option_groups'], 'groups');
$GLOBALS['main']->addTabControl($lang['catalogue']['title_option_attributes'], 'attributes');
$GLOBALS['main']->addTabControl($lang['catalogue']['title_option_sets'], 'sets');
$GLOBALS['gui']->addBreadcrumb($lang['catalogue']['title_product_options'], currentPage());

## Get all categories (top)
$sort_group = array('priority' => 'ASC', 'option_type' => 'ASC', 'option_name' => 'ASC');
if (($categories = $GLOBALS['db']->select('CubeCart_option_group', false, false, $sort_group)) !== false) {
    foreach ($categories as $option) {
        $optionArray[$option['option_id']] = array(
            'id'   => $option['option_id'],
            'name'   => htmlentities($option['option_name'], ENT_COMPAT, 'UTF-8'),
            'type'   => $option['option_type'],
            'description' => empty($option['option_description']) ? '-' : $option['option_description'],
            'required'  => (int)$option['option_required'],
            'priority'  => (int)$option['priority'],
        );
    }
    ## Get all values (middle)
    $values = $GLOBALS['db']->select('CubeCart_option_value', false, false, 'IF(priority>0, priority, value_id) ASC');
    if ($values) {
        foreach ($values as $value) {
            if (isset($optionArray[$value['option_id']])) {
                $optionArray[$value['option_id']]['options'][$value['value_id']] = $value['value_name'];
                $optionArray[$value['option_id']]['values_priority'][$value['value_id']] = $value['priority'];
            //natcasesort($optionArray[$value['option_id']]['options']);
            } else {
                ## Kill the orphans!
                $GLOBALS['db']->delete('CubeCart_option_value', array('value_id' => $value['value_id']));
            }
        }
    }
}

$optionTypes = $GLOBALS['catalogue']->getDefaultOptions();

foreach ($GLOBALS['hooks']->load('admin.products.options.types') as $hook) {
    include $hook;
}

$GLOBALS['smarty']->assign('OPTION_TYPES', $optionTypes);
if (isset($_GET['option_group'])) {
    $GLOBALS['smarty']->assign('SELECTED_GROUP', (int)$_GET['option_group']);
}
if (isset($_GET['option_set'])) {
    $GLOBALS['smarty']->assign('SELECTED_SET', (int)$_GET['option_set']);
}
$GLOBALS['smarty']->assign('OPTION_TYPE_JSON', json_encode($optionTypes));

$selectableTypes = $GLOBALS['catalogue']->getSelectableTypes();

if (isset($optionArray) && !empty($optionArray)) {
    foreach ($optionArray as $option_id => $option) {
        $option['type_name']  = $optionTypes[$option['type']];
        $option['selectable'] = in_array($option['type'], $selectableTypes);
        $option['delete'] = currentPage(null, array('delete' => 'group', 'id' => $option_id, 'token' => SESSION_TOKEN));
        $groups_list[]  = $option;
        $smarty_data['option_name'][$option_id] = $optionArray[$option_id]['name'];
    }
    $GLOBALS['smarty']->assign('OPTION_NAME', $smarty_data['option_name']);
    $GLOBALS['smarty']->assign('GROUPS', $groups_list);
}

if (($optionsets = $GLOBALS['db']->select('CubeCart_options_set')) !== false) {
    foreach ($optionsets as $set) {
        $set_data[$set['set_id']] = $set;
        $set_sort = array('set_member_id' => 'ASC'); // array('group_id' => 'ASC')
        if (($set_values = $GLOBALS['db']->select('CubeCart_options_set_member', false, array('set_id' => $set['set_id']), $set_sort)) !== false) {
            foreach ($set_values as $set_value) {
                $set_value = array_merge($set_value, array('display' => ($set_value['value_id'] > 0) ? $optionArray[$set_value['option_id']]['options'][$set_value['value_id']] : $optionArray[$set_value['option_id']]['name']));
                $set_data[$set['set_id']]['members'][$set_value['option_id']][$set_value['value_id']] = $set_value;
                $set_data[$set['set_id']]['members'][$set_value['option_id']]['priority'] = $optionArray[$set_value['option_id']]['priority'];
                $set_data[$set['set_id']]['members'][$set_value['option_id']][$set_value['value_id']]['priority'] = $optionArray[$set_value['option_id']]['values_priority'][$set_value['value_id']];
            }
        } else {
            $set_data[$set['set_id']]['members'] = array();
        }
    }
    foreach ($set_data as $set_id => $set) {
        uasort($set['members'], 'cmpmc');

        foreach ($set['members'] as $oid => $array) {
            uasort($array, 'cmpmc');

            if (is_array($array)) {
                $set['members'][$oid] = $array;
            }

            unset($set['members'][$oid]['priority']);
        }
        $set['delete'] = currentPage(null, array('delete' => 'set', 'id' => (int)$set['set_id'], 'token' => SESSION_TOKEN));
        // Members under their option group's name, in the same order as the Option Groups
        // and Option Attributes tabs. 'members' above is kept for code that reads it.
        $set['groups'] = array();
        if (!isset($value_names)) {
            $value_names = array();
            foreach ((is_array($values ?? null) ? $values : array()) as $value) {
                $value_names[$value['value_id']] = $value['value_name'];
            }
        }
        if (!empty($set['members']) && isset($optionArray)) {
            foreach ($optionArray as $option_id => $group) {
                if (empty($set['members'][$option_id])) {
                    continue;
                }
                $in_set = $set['members'][$option_id];
                $entry = array('option_id' => $option_id, 'name' => $group['name'], 'members' => array(), 'whole_group' => false);
                if (isset($in_set[0])) {
                    // The whole group, for types without values (text and so on)
                    $entry['whole_group'] = true;
                    $entry['members'][] = $in_set[0];
                }
                $placed = array();
                if (!empty($group['options'])) {
                    foreach ($group['options'] as $value_id => $value_name) {
                        if (isset($in_set[$value_id])) {
                            $entry['members'][] = $in_set[$value_id];
                            $placed[$value_id] = true;
                        }
                    }
                }
                // A member whose value belongs to another group (old data) still shows, so it can be removed
                foreach ($in_set as $value_id => $member) {
                    if ($value_id > 0 && !isset($placed[$value_id]) && is_array($member)) {
                        $member['display'] = isset($value_names[$value_id]) ? $value_names[$value_id] : '#'.$value_id;
                        $entry['members'][] = $member;
                    }
                }
                $set['groups'][] = $entry;
            }
        }
        $smarty_data['list_sets'][$set_id] = $set;
    }
    $GLOBALS['smarty']->assign('SETS', $smarty_data['list_sets']);
}
foreach ($GLOBALS['hooks']->load('admin.product.options') as $hook) {
    include $hook;
}
$page_content = $GLOBALS['smarty']->fetch('templates/products.options.php');
