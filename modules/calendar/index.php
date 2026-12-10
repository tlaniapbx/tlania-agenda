<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-16, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0.0-7                                               |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
*/
require_once 'libs/paloSantoForm.class.php';
require_once 'libs/paloSantoJSON.class.php';

function _moduleContent(&$smarty, $module_name)
{
    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/calendarutils.lib.php";
    require_once "modules/$module_name/libs/calendarlang.lib.php";

    // TODO: si la funcionalidad vía REST es suficiente, considérese quitar
    require_once "modules/$module_name/libs/paloSantoCalendar.class.php";
    require_once dirname(__FILE__, 2).'/address_book/libs/agendaSecurity.lib.php';

    load_language_module($module_name);

    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    $h = 'handleHTML_mainReport';
    if (isset($_REQUEST['action'])) {
        $h = NULL;

        if (is_null($h) && function_exists('handleJSON_'.$_REQUEST['action']))
            $h = 'handleJSON_'.$_REQUEST['action'];
        if (is_null($h))
            $h = 'handleJSON_unimplemented';
    }
    return call_user_func($h, $smarty, $module_name, $local_templates_dir);
}

function handleHTML_mainReport($smarty, $module_name, $local_templates_dir)
{
    // Verificar si esta levantado el festival
    /*
    if (!isFestivalActive()) {
        $smarty->assign('mb_title', _tr('Message'));
        $smarty->assign('mb_message', _tr('Festival is not up'));
    }
    */

    $oForm = new paloForm($smarty, array(
        "event"   => array(
            'LABEL'                  => _tr('Name'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "TEXT",
            'INPUT_EXTRA_PARAM'      => array(
                "style" => "width:274px; margin: 6px;",
                "id" => "event"
            ),
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "date"   => array(
            'LABEL'                  => _tr('Start_date'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "DATE",
            'INPUT_EXTRA_PARAM'      => array(
                "TIME" => true,
                "TIMELIB" => 'bootstrap-datetimepicker',
                'FORMAT'=> '%Y-%m-%d %H:%M',
                "style" => "width:80px"
            ),
            'VALIDATION_TYPE'        => "",
            'EDITABLE'               => "si",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "to"   => array(
            'LABEL'                  => _tr('End_date'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "DATE",
            'INPUT_EXTRA_PARAM'      => array(
                "TIME" => true,
                "TIMELIB" => 'bootstrap-datetimepicker',
                'FORMAT'=> '%Y-%m-%d %H:%M',
            ),
            'VALIDATION_TYPE'        => "",
            'EDITABLE'               => "si",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "description"   => array(
            'LABEL'                  => _tr('Description'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "TEXTAREA",
            'INPUT_EXTRA_PARAM'      => array(
                "style"=>"width: 274px; margin: 6px;"
            ),
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => "",
            "COLS"                   => "36px",
            "ROWS"                   => "4",
            'EDITABLE'               => "si",
            ),
        "call_to"   => array(
            'LABEL'                  => _tr('Call to'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "TEXT",
            'INPUT_EXTRA_PARAM'      => array(
                "style"     => "width:70px",
                "id"        =>"call_to",
                'pattern'   =>  '^\d+$',
            ),
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "tts"   => array(
            'LABEL'                  => _tr('Text to Speech'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "TEXTAREA",
            'INPUT_EXTRA_PARAM'      => array(
                "style"=>"width: 365px; height: 36px;",
                "maxlength"=>"140",
            ),
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => "",
            "COLS"                   => "48px",
            "ROWS"                   => "2",
            'EDITABLE'               => "si",
            ),
        "notification"   => array(
            'LABEL'                  => _tr('notification'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "CHECKBOX",
            'INPUT_EXTRA_PARAM'      => "",
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "reminder"   => array(
            'LABEL'                  => _tr('active_foneCall'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "CHECKBOX",
            'INPUT_EXTRA_PARAM'      => "",
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => ""
            ),
        "ReminderTime" => array(
            'LABEL'                  => _tr('ReminderTime'),
            'REQUIRED'               => "no",
            'INPUT_TYPE'             => "SELECT",
            'INPUT_EXTRA_PARAM'      => array(
                '10' => '10'._tr('lblbefore'),
                '30' => '30'._tr('lblbefore'),
                '60' => '60'._tr('lblbefore')
            ),
            'VALIDATION_TYPE'        => "text",
            'VALIDATION_EXTRA_PARAM' => "",
            'EDITABLE'               => "si",
            ),
    ));

    $smarty->assign(array(
        'module_name'               =>  $module_name,
        'CSRF_TOKEN'                =>  agendaCsrfToken(),
        'title'                     =>  _tr('Calendar'),
        'icon'                      =>  'modules/'.$module_name.'/images/agenda_calendar.png',
        'LBL_CREATE_EVENT'          =>  _tr('Create New Event'),
        'Color'                     =>  _tr('Color'),
        'add_phone'                 =>  _tr('Search in Address Book'),
        'Listen'                    =>  _tr('Listen'),
        'Listen_here'               =>  _tr('Click here to listen'),
        'Notification_Alert'        =>  _tr('Notification_Alert'),
        'notification_email'        =>  _tr('notification_email'),
        'Call_alert'                =>  _tr('Call_alert'),
        'LBL_EXPORT_CALENDAR'       =>  _tr('Export_Calendar'),
        'LBL_LINK_ICAL'             =>  _tr('Download ical calendar'),
        'LBL_CONTACT_NAME'          =>  _tr('Contact'),
        'LBL_CONTACT_EMAIL'         =>  _tr('Email'),
        'SERVER_YEAR'               =>  date('Y'),
        'SERVER_MONTH'              =>  date('m') - 1,

        // JSON dentro de <script>: <, >, & y comillas como secuencias \u
        'ARRLANG_MAIN'              =>  json_encode(array(
            'LBL_SAVE'              =>  _tr('Save'),
            'LBL_DELETE'            =>  _tr('Delete'),
            'LBL_CANCEL'            =>  _tr('Cancel'),
            'LBL_NEW_EVENT'         =>  _tr('New_Event'),
            'LBL_EDIT_EVENT'        =>  _tr('Edit Event'),
            'MSG_ERROR_EVENTNAME'   =>  _tr('error_eventName'),
            'MSG_ERROR_DATE'        =>  _tr('error_date'),
            'MSG_ERROR_RECORDING'   =>  _tr('error_recording'),
            'MSG_ERROR_CALLTO'      =>  _tr('call_to_error'),
            'MSG_ERROR_INVALID_EMAIL'=> _tr('email_no_valid'),
            'MSG_ERROR_NO_EMAILS'   =>  _tr('error_notification_emails'),
            'MSG_CONFIRM_DELETE_EVENT' => _tr('confirm_delete_event'),
            'MSG_FAILED_CREATE_EVENT'   => _tr('Failed to create new event'),
            'MSG_FAILED_UPDATE_START'   => _tr('Failed to update event start'),
            'MSG_FAILED_UPDATE_DURATION'=> _tr('Failed to update event duration'),
            'MSG_FAILED_UPDATE_EVENT'   => _tr('Failed to update event'),
            'MSG_FAILED_REMOVE_EVENT'   => _tr('Failed to remove event'),
            'MSG_FAILED_FETCH_EVENT'    => _tr('Failed to fetch event'),
            'MSG_SERVER_ERROR'          => _tr('The server returned an unexpected response (HTTP %s)'),
            'MSG_SERVER_UNREACHABLE'    => _tr('The server could not be reached'),
            'MSG_ERROR_DATE_FORMAT'     => _tr('Invalid date, expected yyyy-mm-dd hh:mm'),
            'MSG_UNEXPECTED_ERROR'      => _tr('Unexpected error in the page'),
            'FULLCALENDAR'          =>  calendar_fullcalendar_lang(),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
    ));
    $smarty->assign('EVENT_DIALOG',
        $oForm->fetchForm("$local_templates_dir/calendar_event_dialog.tpl", _tr('Calendar'), array()));
    return $smarty->fetch($local_templates_dir.'/calendar_gui.tpl');
}

function handleJSON_unimplemented($smarty, $module_name, $local_templates_dir)
{
    $json = new Services_JSON();
    Header('Content-Type: application/json');
    return $json->encode(array(
        'status'    =>  'error',
        'message'   =>  _tr('Unimplemented method'),
    ));
}

function handleJSON_display($smarty, $module_name, $local_templates_dir)
{
    /* Esta función sólo llega a invocarse desde el applet Calendar del
     * Dashboard en el módulo tlania-system. Al invocarse, se asigna
     * $_GET['id'] al id de evento que se desea que se muestre. */
    $smarty->assign('EVENT_ID', (isset($_GET['id']) && ctype_digit($_GET['id']))
        ? trim($_GET['id']) : '');
    return handleHTML_mainReport($smarty, $module_name, $local_templates_dir);
}

function handleJSON_previewtts($smarty, $module_name, $local_templates_dir)
{
    Header('Content-Type: application/json');
    $message = calendarPreviewGuard();
    if (is_null($message)) {
        $pDBAsterisk = new paloDB(generarDSNSistema('asteriskuser', 'asterisk'));
        $message = previewTTS(
            isset($_POST['call_to']) ? $_POST['call_to'] : NULL,
            isset($_POST['tts']) ? $_POST['tts'] : NULL,
            $pDBAsterisk);
    }
    $response = array('message' => $message);
    $response['status'] = is_null($response['message']) ? 'success' : 'error';
    return json_encode($response);
}

/* La llamada de prueba de TTS realiza una llamada: solo POST con el token de sesión. */
function calendarPreviewGuard()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] != 'POST')
        return _tr('Invalid request method');
    if (!agendaCsrfRequestValid())
        return _tr('Invalid or expired form, please reload the page and try again');
    return NULL;
}

function handleJSON_searchcontacts($smarty, $module_name, $local_templates_dir)
{
    $json = new Services_JSON();
    Header('Content-Type: application/json');

    return $json->encode(searchCalendarContacts(
        getParameter('search'),
        $_SESSION['tlania_user']
    ));
}

// TODO: redirigir al módulo address_book
// FIXME: el módulo graphic_report también invoca el listado de teléfonos
function handleJSON_phone_numbers($smarty, $module_name, $local_templates_dir)
{
    global $arrConf;

    require_once 'modules/address_book/libs/paloSantoAdressBook.class.php';
    load_language_module('address_book');
    $pDB     = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL    = new paloACL($pDB);
    $id_user = $pACL->getIdUser($_SESSION['tlania_user']);

    $directory_type = (isset($_POST['select_directory_type']) && $_POST['select_directory_type']=='External')
        ? 'external' : 'internal';
    $_POST['select_directory_type'] = $directory_type;

    $arrComboElements = array(
        'name'      =>  _tr('Name'),
        'telefono'  =>  _tr('Phone Number')
    );
    if ($directory_type == 'external') $arrComboElements['last_name'] = _tr('Last Name');

    $smarty->assign(array(
        'module_name'           =>  $module_name,
        $directory_type.'_sel'  =>  'selected=selected',
        'SHOW'                  =>  _tr('Show'),
        'CSV'                   =>  _tr('CSV'),
        'Phone_Directory'       =>  _tr('Phone Directory'),
        'Internal'              =>  _tr('Internal'),
        'External'              =>  _tr('External'),
    ));

    $field   = NULL;
    $pattern = NULL;
    $namePattern = NULL;

    if (isset($_POST['field']) && isset($_POST['pattern']) && ($_POST['pattern'] != "")) {
        $field = $_POST['field'];
        if (!in_array($field, array('name', 'telefono', 'last_name')))
            $field = "name";
        $pattern = '%'.$_POST['pattern'].'%';
        $namePattern = $_POST['pattern'];
        $nameField = $arrComboElements[$field];
    }

    $arrFilter = array(
        'select_directory_type' =>  $directory_type,
        'field'                 =>  $field,
        'pattern'               =>  $namePattern
    );

    $oGrid = new paloSantoGrid($smarty);
    $oGrid->pagingShow(true); // mostrar la sección de paginación.
    $filterLabels = agendaFilterLabels($directory_type, $field, $arrComboElements, $namePattern);
    $oGrid->addFilterControl(
        $filterLabels[0],
        $arrFilter,
        array("select_directory_type" => "internal"),
        true);
    $oGrid->addFilterControl(
        $filterLabels[1],
        $arrFilter,
        array("field" => "name","pattern" => ""));

    $dsnAsterisk = generarDSNSistema('asteriskuser', 'asterisk');
    $pDB2     = new paloDB($arrConf['dsn_conn_database3']);
    $padress_book = new paloAdressBook($pDB2);
    $limit = 20;
    $total = ($directory_type == 'external')
        ? $padress_book->getAddressBook(NULL, NULL, $field, $pattern, TRUE, $id_user)
        : $padress_book->getDeviceFreePBX($dsnAsterisk, NULL, NULL, $field, $pattern, TRUE);
    $oGrid->setTotal((is_array($total) && isset($total[0]['total'])) ? (int)$total[0]['total'] : 0);
    $oGrid->setLimit($limit);
    $offset = $oGrid->calculateOffset();
    $arrResult = ($directory_type == 'external')
        ? $padress_book->getAddressBook($limit, $offset, $field, $pattern, FALSE, $id_user)
        : $padress_book->getDeviceFreePBX($dsnAsterisk, $limit, $offset, $field, $pattern);

    $arrData = array();
    if (is_array($arrResult) && $total > 0) {
        $arrMails = array();

        if ($directory_type == 'internal')
            $arrMails = $padress_book->getMailsFromVoicemail();

        foreach ($arrResult as $key => $adress_book) {
            $arrTmp = ($directory_type == 'external')
                ? array(
                    "{$adress_book['last_name']} {$adress_book['name']}",
                    $adress_book['telefono'],
                    $adress_book['email'])
                : array(
                    $adress_book['description'],
                    $adress_book['id'],
                    (isset($arrMails[$adress_book['id']])) ? $arrMails[$adress_book['id']] : '');
            for($i = 0; $i < count($arrTmp); $i++)
                $arrTmp[$i] = htmlspecialchars($arrTmp[$i], ENT_QUOTES, 'UTF-8');
            $arrTmp[1] = "<a class=\"selected_contact_phone\" href='#'>{$arrTmp[1]}</a>";

            $arrData[]  = $arrTmp;
        }
    }
    $oGrid->setData($arrData);

    $oGrid->setColumns(array(_tr('Name'), _tr('Phone Number'), _tr('Email')));
    $oGrid->setTitle(_tr('Address Book'));
    $oGrid->setURL(array('menu' => $module_name, 'action' => 'phone_numbers', 'rawmode' => 'yes', 'filter' => $pattern));
    $oGrid->setIcon('images/list.png');
    $oGrid->setWidth('99%');
    $oFilterForm = new paloForm($smarty, array(
        "field" => array(
            "LABEL"                  => _tr('Filter'),
            "REQUIRED"               => "no",
            "INPUT_TYPE"             => "SELECT",
            "INPUT_EXTRA_PARAM"      => $arrComboElements,
            "VALIDATION_TYPE"        => "text",
            "VALIDATION_EXTRA_PARAM" => ""
        ),
        "pattern" => array(
            "LABEL"                 => "",
            "REQUIRED"              => "no",
            "INPUT_TYPE"            => "TEXT",
            "INPUT_EXTRA_PARAM"     => "",
            "VALIDATION_TYPE"       => "text",
            "VALIDATION_EXTRA_PARAM"=> "",
            "INPUT_EXTRA_PARAM"     => ""
        ),
    ));
    $oGrid->showFilter(trim($oFilterForm->fetchForm("$local_templates_dir/filter_adress_book.tpl", "", $arrFilter)));
    $html = $oGrid->fetchGrid();

    $smarty->assign(array(
        'CONTENT'   =>  $html,
        'THEMENAME' =>  $arrConf['mainTheme'],
        'path'      =>  '',
    ));
    return $smarty->display("$local_templates_dir/address_book_list.tpl");
}
?>
