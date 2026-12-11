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
  | Issabel version 4.0                                                  |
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
  $Id: index.php, Wed 16 Apr 2025 05:27:03 PM EDT, nicolas@issabel.com
*/

function _moduleContent(&$smarty, $module_name)
{
    //incluir el framework de tlania
    include_once "libs/paloSantoGrid.class.php";
    include_once "libs/paloSantoValidar.class.php";
    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/misc.lib.php";
    include_once "libs/paloSantoForm.class.php";
    include_once "libs/paloSantoACL.class.php";
    include_once "libs/paloSantoJSON.class.php";

    //incluir los archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoAdressBook.class.php";
    include_once "modules/$module_name/libs/agendaSecurity.lib.php";

    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    $smarty->assign('MODULE_NAME', $module_name);

    //ruta de la carpeta de plantillas personalizadas
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    // AMI se alcanza mediante agendaAmiConnect() (127.0.0.1, admin, obtenerClaveAMIAdmin())
    $dsn_agi_manager = NULL;

    //solo para obtener los devices (extensiones) creadas.
    $dsnAsterisk = generarDSNSistema('asteriskuser', 'asterisk');
    $pDB   = new paloDB($arrConf['dsn_conn_database']); // address_book
    $pDB_2 = new paloDB($arrConf['dsn_conn_database2']); // acl

    $action = getAction();

    // Toda acción de escritura o de llamada debe incluir el token de sesión (CSRF)
    $csrfError = addressBookCsrfGuard($action);
    if (!is_null($csrfError)) {
        if (in_array($action, array('call2phone', 'transfer_call'))) {
            $jsonObject = new PaloSantoJSON();
            $jsonObject->set_error($csrfError);
            return $jsonObject->createJSON();
        }
        $smarty->assign("mb_title", _tr("ERROR"));
        $smarty->assign("mb_message", $csrfError);
        $action = 'report';
    }

    $content = "";
    switch($action)
    {
        case "new":
            $content = new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "cancel":
            header("Location: ?menu=$module_name");
            break;
        case "commit":
            $content = save_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk, true);
            break;
        case "edit":
            $content = view_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "show":
            $content = view_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "save":
            if(isset($_POST['address_book_options']) && $_POST['address_book_options']=="address_from_csv")
                $content = save_csv($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            else
                $content = save_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "delete":
            $content = deleteContact($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "call2phone":
            $content = call2phone($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case "transfer_call":
            $content = transferCALL($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case 'download_csv':
            $content = download_address_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case 'getImage':
            $content = getImageContact($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
        case 'microsip':
            $pACL = new paloACL($pDB_2);
            // se imprime directamente (con o sin rawmode), como antes
            header("Content-type: application/json; charset=utf-8");
            echo addressBookMicrosip($pDB, $dsnAsterisk, $pACL->getIdUser($_SESSION["tlania_user"]));
            $content = '';
            break;
        default:
            $content = report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            break;
    }

    return $content;
}

/* Mensaje de error cuando $action modifica datos o realiza una llamada sin un
 * token de sesión válido; NULL en caso contrario. */
function addressBookCsrfGuard($action)
{
    if (!in_array($action, array('save', 'commit', 'delete', 'call2phone', 'transfer_call'))) return NULL;
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] != 'POST' || !agendaCsrfRequestValid())
        return _tr('Invalid or expired form, please reload the page and try again');
    return NULL;
}

function save_csv($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    //valido el tipo de archivo
    if (!isset($_FILES['userfile']['name']) || !is_string($_FILES['userfile']['name'])
        || !preg_match('/\.csv$/iD', $_FILES['userfile']['name'])) {
        $smarty->assign("mb_title", _tr("Validation Error"));
        $smarty->assign("mb_message", _tr("Invalid file extension.- It must be csv"));
    }else {
        if(is_uploaded_file($_FILES['userfile']['tmp_name'])) {
            //Funcion para cargar las extensiones
            load_address_book_from_csv($smarty, $_FILES['userfile']['tmp_name'], $pDB, $pDB_2, $dsn_agi_manager);
        }else {
            $smarty->assign("mb_title", _tr("Error"));
            $smarty->assign("mb_message", _tr("Possible file upload attack. Filename") ." :". htmlspecialchars($_FILES['userfile']['name'], ENT_QUOTES, 'UTF-8'));
        }
    }
    $content = new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
    return $content;
}

function load_address_book_from_csv($smarty, $ruta_archivo, $pDB, $pDB_2, $dsn_agi_manager = NULL)
{
    $Messages = "";
    $arrayColumnas = array();
    $pACL         = new paloACL($pDB_2);
    $id_user      = $pACL->getIdUser($_SESSION["tlania_user"]);

    $result = isValidCSV($ruta_archivo, $arrayColumnas);
    if($result !== true){
        $smarty->assign("mb_title",_tr("Error"));
        $smarty->assign("mb_message", $result);
        return;
    }

    $hArchivo = fopen($ruta_archivo, 'rt');
    $cont = 0;
    $pAdressBook = new paloAdressBook($pDB);

    if ($hArchivo) {
        //Linea 1 header ignorada
        $tupla = fgetcsv($hArchivo, 4096, ",", '"', "");
        $isAdminGroup = $pACL->isUserAdministratorGroup($_SESSION["tlania_user"]);
        $col = function ($tupla, $i, $default = '') use ($arrayColumnas) {
            return (isset($arrayColumnas[$i]) && isset($tupla[$arrayColumnas[$i]]))
                ? $tupla[$arrayColumnas[$i]] : $default;
        };
        //Desde linea 2 son datos
        while ($tupla = fgetcsv($hArchivo, 4096, ",", '"', ""))
        {
            if(is_array($tupla) && count($tupla)>=3)
            {
                $namedb       = $col($tupla, 0);
                $last_namedb  = $col($tupla, 1);
                $telefonodb   = $col($tupla, 2);
                $cellphonedb  = $col($tupla, 3);
                $homephonedb  = $col($tupla, 4);
                $fax1db       = $col($tupla, 5);
                $fax2db       = $col($tupla, 6);
                $emaildb      = $col($tupla, 7);
                $provincedb   = $col($tupla, 8);
                $citydb       = $col($tupla, 9);
                $addressdb    = $col($tupla, 10);
                $companydb    = $col($tupla, 11);
                $company_codb = $col($tupla, 12);
                $contact_pdb  = $col($tupla, 13);
                $notesdb      = $col($tupla, 14);
                $statusdb     = $col($tupla, 15, "isPrivate");
                $directory    = "external";
                $iduserdb     = $id_user;

                // los usuarios no administradores solo pueden subir registros privados
                if(!$isAdminGroup || !in_array($statusdb, array('isPrivate', 'isPublic'))) {
                    $statusdb = "isPrivate";
                }

                $data = array($namedb, $last_namedb, $telefonodb, $cellphonedb, $homephonedb, $fax1db, $fax2db, $emaildb,
                    $provincedb, $citydb, $iduserdb, $addressdb, $companydb, $company_codb, $contact_pdb, $notesdb, $statusdb, $directory);

                //Paso 1: verificar que no exista un usuario con los mismos datos
                $result = $pAdressBook->existContact($namedb, $last_namedb, $telefonodb);
                if(!$result)
                    $Messages .= _tr("ERROR").":" . htmlspecialchars($pAdressBook->errMsg, ENT_QUOTES, 'UTF-8') . "  <br />";
                else if($result['total']>0)
                    $Messages .= _tr("ERROR").": "._tr("Contact Data already exists").": ".
                        htmlspecialchars("{$data[0]} {$data[1]} [{$data[2]}]", ENT_QUOTES, 'UTF-8')."<br />";
                else{
                    //Paso 2: creando en la contact data
                    if(!$pAdressBook->addContactCsv($data))
                        $Messages .= _tr("ERROR") . htmlspecialchars($pDB->errMsg, ENT_QUOTES, 'UTF-8') . "<br />";

                    setASTDBcidname($dsn_agi_manager,array('name'=>$namedb,'last_name'=>$last_namedb,'telefono'=>$telefonodb,'status'=>$statusdb));
                    $cont++;
                }
            }
        }

        $Messages .= _tr("Total contacts created").": $cont<br />";
        $smarty->assign("mb_message", $Messages);
        fclose($hArchivo);
    }

    unlink($ruta_archivo);
}

function isValidCSV($sFilePath, &$arrayColumnas){
    $hArchivo = fopen($sFilePath, 'rt');
    $cont = 0;
    $ColName = -1;

    //Paso 1: Obtener Cabeceras (Minimas las cabeceras: Display Name, User Extension, Secret)
    if ($hArchivo) {
        $tupla = fgetcsv($hArchivo, 4096, ",", '"', "");
        if(is_array($tupla) && count($tupla)>=3)
        {
            for($i=0; $i<count($tupla); $i++)
            {
                if($tupla[$i] == 'Name')
                    $arrayColumnas[0] = $i;
                else if($tupla[$i] == 'Last Name')
                    $arrayColumnas[1] = $i;
                else if($tupla[$i] == 'Phone Number' || $tupla[$i] == "Work's Phone Number")
                    $arrayColumnas[2] = $i;
                else if($tupla[$i] == 'Cell Phone Number (SMS)')
                    $arrayColumnas[3] = $i;
                else if($tupla[$i] == 'Home Phone Number')
                    $arrayColumnas[4] = $i;
                else if($tupla[$i] == 'FAX Number 1')
                    $arrayColumnas[5] = $i;
                else if($tupla[$i] == 'FAX Number 2')
                    $arrayColumnas[6] = $i;
                else if($tupla[$i] == 'Email')
                    $arrayColumnas[7] = $i;
                else if($tupla[$i] == 'Province')
                    $arrayColumnas[8] = $i;
                else if($tupla[$i] == 'City')
                    $arrayColumnas[9] = $i;
                else if($tupla[$i] == 'Address')
                    $arrayColumnas[10] = $i;
                else if($tupla[$i] == 'Company')
                    $arrayColumnas[11] = $i;
                else if($tupla[$i] == 'Contact person in your Company')
                    $arrayColumnas[12] = $i;
                else if($tupla[$i] == "Contact person's current position")
                    $arrayColumnas[13] = $i;
                else if($tupla[$i] == 'Notes')
                    $arrayColumnas[14] = $i;
                else if($tupla[$i] == 'Status')
                    $arrayColumnas[15] = $i;
            }
            if(isset($arrayColumnas[0]) && isset($arrayColumnas[1]) && isset($arrayColumnas[2]))
            {
                //Paso 2: Obtener Datos (Validacion que esten llenos los mismos de las cabeceras)
                $count = 2;
                while ($tupla = fgetcsv($hArchivo, 4096, ",", '"', ""))
                {
                    if(is_array($tupla) && count($tupla)>=3)
                    {
                            $Name           = isset($tupla[$arrayColumnas[0]]) ? $tupla[$arrayColumnas[0]] : '';
                            if($Name == '')
                                return _tr("Can't exist a Name empty. Line").": $count. - ". _tr("Please read the lines in the footer");

                            $LastName       = isset($tupla[$arrayColumnas[1]]) ? $tupla[$arrayColumnas[1]] : '';
                            if($LastName == '')
                                return _tr("Can't exist a Last Name empty. Line").": $count. - ". _tr("Please read the lines in the footer");

                            $PhoneNumber    = isset($tupla[$arrayColumnas[2]]) ? $tupla[$arrayColumnas[2]] : '';
                            if($PhoneNumber == '')
                                return _tr("Can't exist a Phone Number/Work's Phone Number empty. Line").": $count. - ". _tr("Please read the lines in the footer");
                            if (!preg_match('/^[\*#]*[[:digit:]]*$/D', $PhoneNumber)) {
                            	return _tr("Invalid phone number/Work's phone number . Line").": $count. - ". _tr("Please read the lines in the footer");
                            }
                    }
                    $count++;
                }
                return true;
            }else return _tr("Verify the header") ." - ". _tr("At minimum there must be the columns").": \"Name\", \"Last Name\", \"Work's Phone Number\"";
        }else return _tr("Verify the header") ." - ". _tr("Incomplete Columns");
    }else return _tr("The file is incorrect or empty");
}

function new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $arrFormadress_book = createFieldForm('external');
    $oForm = new paloForm($smarty,$arrFormadress_book);

    $smarty->assign("Show", 1);
    $smarty->assign("ShowImg",0);
    $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
    $smarty->assign("SAVE", _tr("Save"));
    $smarty->assign("TYPE", "external");
    $smarty->assign("CANCEL", _tr("Cancel"));
    $smarty->assign("title", _tr("Address Book"));
    $smarty->assign("icon", "modules/$module_name/images/address_book.png");

    $smarty->assign("new_contact", _tr("New Contact"));
    $smarty->assign("address_from_csv", _tr("Address Book from CSV"));
    $smarty->assign("private_contact", _tr("Private Contact"));
    $smarty->assign("public_contact", _tr("Public Contact"));

    if(isset($_POST['address_book_options']) && $_POST['address_book_options']=='address_from_csv')
        $smarty->assign("check_csv", "checked");
    else $smarty->assign("check_new_contact", "checked");


    // Privado por omisión; tras un error de validación se conserva la opción enviada (AG-2)
    $isPublic = (isset($_POST['address_book_status']) && $_POST['address_book_status'] == 'isPublic');
    $smarty->assign("check_isPrivate", $isPublic ? "" : "checked");
    $smarty->assign("check_isPublic", $isPublic ? "checked" : "");

    $smarty->assign("SAVE", _tr("Save"));
    $smarty->assign("CANCEL", _tr("Cancel"));
    $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
    $smarty->assign("label_file", _tr("File"));
    $smarty->assign("DOWNLOAD", _tr("Download Address Book"));
    $smarty->assign("HeaderFile", _tr("Header File Address Book"));
    $smarty->assign("AboutContacts", _tr("About Address Book"));


    //$padress_book = new paloAdressBook($pDB);

    $htmlForm = $oForm->fetchForm("$local_templates_dir/new_adress_book.tpl", _tr("Address Book"), $_POST);

    $contenidoModulo = "<form  method='POST' enctype='multipart/form-data' style='margin-bottom:0;' action='?menu=$module_name'>".agendaCsrfInput().$htmlForm."</form>";

    return $contenidoModulo;
}



/*
******** Funciones del modulo
*/
function report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $padress_book = new paloAdressBook($pDB);
    $pACL         = new paloACL($pDB_2);
    $user	  = $_SESSION["tlania_user"];
    $id_user      = $pACL->getIdUser($user);
    $extension	  = $pACL->getUserExtension($user);
    if(is_null($extension) || $extension==""){
	if($pACL->isUserAdministratorGroup($user)){
        $smarty->assign("mb_title", _tr("Message"));
	    $smarty->assign("mb_message", "<b>"._tr("You don't have extension number associated with user")."</b>");
	}else
	    $smarty->assign("mb_message", "<b>"._tr("contact_admin")."</b>");
    }
    if(getParameter('select_directory_type') != null && getParameter('select_directory_type')=='external')
    {
        $smarty->assign("external_sel",'selected=selected');
        $directory_type = 'external';
    }
    else{
        $smarty->assign("internal_sel",'selected=selected');
        $directory_type = 'internal';
    }
    $_POST['select_directory_type'] = $directory_type;


    $arrComboElements = array(  "name"        =>_tr("Name"),
                                "telefono"    => ($directory_type=='external')?_tr("Work's Phone Number"):_tr("Extension"));

    if($directory_type=='external')
        $arrComboElements["last_name"] = _tr("Last Name");

    $arrFormElements = array(   "field" => array(   "LABEL"                  => _tr("Filter"),
                                                    "REQUIRED"               => "no",
                                                    "INPUT_TYPE"             => "SELECT",
                                                    "INPUT_EXTRA_PARAM"      => $arrComboElements,
                                                    "VALIDATION_TYPE"        => "text",
                                                    "VALIDATION_EXTRA_PARAM" => ""),

                                "pattern" => array( "LABEL"          => "",
                                                    "REQUIRED"               => "no",
                                                    "INPUT_TYPE"             => "TEXT",
                                                    "INPUT_EXTRA_PARAM"      => "",
                                                    "VALIDATION_TYPE"        => "text",
                                                    "VALIDATION_EXTRA_PARAM" => "",
                                                    "INPUT_EXTRA_PARAM"      => array('id' => 'filter_value')),
                                );

    $oFilterForm = new paloForm($smarty, $arrFormElements);
    $smarty->assign("SHOW", _tr("Show"));
    $smarty->assign("NEW_adress_book", _tr("New Contact"));
    $smarty->assign("CSV", _tr("CSV"));
    $smarty->assign("module_name", $module_name);

    $smarty->assign("Phone_Directory",_tr("Phone Directory"));
    $smarty->assign("Internal",_tr("Internal"));
    $smarty->assign("External",_tr("External"));

    $field   = NULL;
    $pattern = NULL;
    $namePattern = NULL;
    $allowSelection = array("name", "telefono", "last_name");
    if(isset($_POST['field']) and isset($_POST['pattern']) and ($_POST['pattern']!="")){
        $field      = $_POST['field'];
        if (!in_array($field, $allowSelection))
            $field = "name";
        $pattern    = "%$_POST[pattern]%";
        $namePattern = $_POST['pattern'];
        $nameField=$arrComboElements[$field];
    }

    $arrFilter = array("select_directory_type"=>$directory_type,"field"=>$field,"pattern" =>$namePattern);

    $startDate = $endDate = date("Y-m-d H:i:s");
    $oGrid  = new paloSantoGrid($smarty);

    $filterLabels = agendaFilterLabels($directory_type, $field, $arrComboElements, $namePattern);
    $oGrid->addFilterControl($filterLabels[0], $arrFilter, array("select_directory_type" => "internal"),true);
    $oGrid->addFilterControl($filterLabels[1], $arrFilter, array("field" => "name","pattern" => ""));

    $htmlFilter = $oFilterForm->fetchForm("$local_templates_dir/filter_adress_book.tpl", "", $arrFilter);

    if($directory_type=='external')
        $total = $padress_book->getAddressBook(NULL,NULL,$field,$pattern,TRUE,$id_user);
    else
        $total = $padress_book->getDeviceFreePBX($dsnAsterisk, NULL,NULL,$field,$pattern,TRUE);

    $total_datos = (is_array($total) && isset($total[0]["total"])) ? (int)$total[0]["total"] : 0;
    //Paginacion
    $limit  = 20;
    $total  = $total_datos;

    $oGrid->setLimit($limit);
    $oGrid->setTotal($total);

    $offset = $oGrid->calculateOffset();

    $inicio = ($total == 0) ? 0 : $offset + 1;

    $end    = ($offset+$limit)<=$total ? $offset+$limit : $total;

    //Fin Paginacion

    if($directory_type=='external')
        $arrResult = $padress_book->getAddressBook($limit, $offset, $field, $pattern, FALSE, $id_user);
    else
        $arrResult = $padress_book->getDeviceFreePBX_Completed($dsnAsterisk, $limit,$offset,$field,$pattern);

    $h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
    $arrData = null;
    if(is_array($arrResult) && $total>0){
        $arrMails = array();
        $typeContact = "";
        if($directory_type=='internal')
            $arrMails = $padress_book->getMailsFromVoicemail();

        $lblPublic = $h(_tr('Public Contact'));
        foreach($arrResult as $key => $adress_book){
            $idt = ($directory_type=="external")?$adress_book['id']:$adress_book['id_on_address_book_db'];
            $pic = (isset($adress_book["picture"]) && is_string($adress_book["picture"])) ? $adress_book["picture"] : '';
            $exten = pathinfo($pic, PATHINFO_EXTENSION);
            $picture = "/var/www/address_book_images/".basename("{$idt}_Thumbnail.$exten");

            // valores de esta fila escapados para HTML y codificados para URL
            $id_html  = $h($adress_book['id']);
            $id_url   = $h(rawurlencode((string)$adress_book['id']));
            $type_url = $h(rawurlencode($directory_type));
            $showLink = "?menu=$module_name&amp;action=show&amp;type=$type_url&amp;id=$id_url";
            $imgSrc   = "index.php?menu=$module_name&amp;type=$type_url&amp;action=getImage&amp;idPhoto=$id_url&amp;thumbnail=yes&amp;rawmode=yes";

            if(file_exists($picture))
                $arrTmp[1] = "<a href='$showLink'><img alt='image' style='border-radius: 50%;' border='0' src='$imgSrc'/></a>";
            else
                $arrTmp[1] = "<a href='$showLink'><img width='48' style='border-radius: 50%;' border='0' alt='image' src='/$imgSrc'/></a>";

            $arrTmp[0]  = ($directory_type=='external')?"<input type='checkbox' name='contact_$id_html'  />":'';
            $iconPublic = "<div><div style='float: left;'><a href='$showLink'><img alt='public' style='padding: 5px;' title='$lblPublic' border='0' src='modules/$module_name/images/public.png' /></a></div><div style='padding: 16px 0px 0px 5px; text-align:center;'><span style='visibility: hidden;'>".$h(_tr('Public not editable'))."</span></div></div>";
            if($directory_type=='external'){
                $email = $adress_book['email'];
                if($adress_book['status']=='isPublic'){
                    if($id_user == $adress_book['iduser']){
                        $typeContact = "<div><div style='float: left;'><a href='$showLink'><img alt='public' style='padding: 5px;' title='$lblPublic' border='0' src='modules/$module_name/images/public_edit.png' /></a></div><div style='padding: 16px 0px 0px 5px; text-align:center;'><span style='visibility: hidden;'>".$h(_tr('Public editable'))."</span></div></div>";
                        $arrTmp[0]  = "<input type='checkbox' name='contact_$id_html'  />";
                    }else{
                        $typeContact = $iconPublic;
                        $arrTmp[0]  = "";
                    }
                }else
                    $typeContact = "<div><div style='float: left;'><a href='$showLink'><img alt='private' style='padding: 5px;' title='".$h(_tr('Private Contact'))."' border='0' src='modules/$module_name/images/contact.png' /></a></div><div style='padding: 16px 0px 0px 5px; text-align:center;'><span style='visibility: hidden;'>".$h(_tr('Private'))."</span></div></div>";
            }else if(isset($arrMails[$adress_book['id']])){
                $email = $arrMails[$adress_book['id']];
                $typeContact = $iconPublic;
            }else{
                $email = '';
                $typeContact = $iconPublic;
            }

            // AGE-009: nombre y después apellido («Papelería del Centro»)
            $displayName = ($directory_type=='external')
                ? $adress_book['name']." ".$adress_book['last_name']
                : $adress_book['description'];
            $arrTmp[2]  = "<a href='$showLink'>".$h($displayName)."</a>";
            $arrTmp[3]  = $h(($directory_type=='external')?$adress_book['work_phone']:$adress_book['id']);
            $arrTmp[4]  = $h($email);
            // id y tipo viajan como atributos data, nunca dentro de JavaScript en línea
            $arrTmp[5]  = "<a href='#' class='agenda-call' data-id='$id_html' data-type='".$h($directory_type)."'><img border=0 src='/modules/$module_name/images/call.png' /></a>";
            $arrTmp[6]  = "<a href='#' class='agenda-transfer' data-id='$id_html' data-type='".$h($directory_type)."'>".$h(_tr("Transfer"))."</a>";
            $arrTmp[7]  = $typeContact;
            $arrData[]  = $arrTmp;
        }
    }
    if($directory_type=='external'){
	$name = "";
        $oGrid->deleteList(_tr("Are you sure you wish to delete the contact."),"delete",_tr("Delete"));
    }
    else {
        $name = "";
    }

    $arrGrid = array(   "title"    => _tr("Address Book"),
                        "url"      => array('menu' => $module_name, 'filter' => $pattern, 'select_directory_type' => $directory_type),
                        "icon"     => "modules/$module_name/images/address_book.png",
                        "width"    => "99%",
                        "start"    => $inicio,
                        "end"      => $end,
                        "total"    => $total,
                        "columns"  => array(0 => array("name"      => $name,
                                                    "property1" => ""),
                                            1 => array("name"      => _tr("picture"),
                                                    "property1" => ""),
                                            2 => array("name"      => _tr("Name"),
                                                    "property1" => ""),
                                            3 => array("name"      => ($directory_type=='external')?_tr("Work's Phone Number"):_tr("Extension"),
                                                    "property1" => ""),
                                            4 => array("name"      => _tr("Email"),
                                                    "property1" => ""),
                                            5 => array("name"      => _tr("Call"),
                                                    "property1" => ""),
                                            6 => array("name"      => _tr("Transfer"),
                                                    "property1" => ""),
                                            7 => array("name"      => _tr("Type Contact"),
                                                    "property1" => "")
                                        )
                    );
    $oGrid->addNew("new",_tr("New Contact"));
    // El filtro se dibuja dentro del formulario de la rejilla: el token viaja con el borrado
    $oGrid->showFilter(trim($htmlFilter).agendaCsrfInput());
    $contenidoModulo = $oGrid->fetchGrid($arrGrid, $arrData);
    return $contenidoModulo;
}

/* Búsqueda del nombre de llamadas entrantes (cidname/<número> en la base de datos de asterisk).
 * $dsn_agi_manager no se usa: AMI se alcanza mediante agendaAmiConnect(). */
/* Un contacto privado pertenece a un solo usuario: nunca establece ni borra el nombre
 * del llamante que ven todos los usuarios. */
function delASTDBcidname($dsn_agi_manager, $data) {
    if (!is_array($data) || !isset($data['telefono'])) return;
    if (isset($data['status']) && $data['status'] === 'isPrivate') return;
    paloAdressBook::delCidName((string)$data['telefono']);
}

function setASTDBcidname($dsn_agi_manager, $data) {
    if (!is_array($data) || !isset($data['telefono'])) return;
    if (isset($data['status']) && $data['status'] === 'isPrivate') return;
    paloAdressBook::setCidName((string)$data['telefono'],
        (isset($data['name']) ? $data['name'] : '').' '.(isset($data['last_name']) ? $data['last_name'] : ''));
}

/* Aviso de validación del formulario: título y etiquetas de los campos con error, separadas
 * por comas y escapadas (antes salía entre llaves literales «{…}:»). */
function agendaValidationErrorMessage($arrErrores)
{
    $campos = array();
    if (is_array($arrErrores)) {
        foreach (array_keys($arrErrores) as $k) {
            $campos[] = htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8');
        }
    }
    return "<b>"._tr('The following fields contain errors').":</b><br/>".implode(', ', $campos);
}

function createFieldForm($directory)
{
    $arrFields = array(
                "name"          => array(   "LABEL"                 => ($directory=='external')?_tr("First Name"):_tr("Name"),
                                            "REQUIRED"              => ($directory=='external')?"yes":"no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => ($directory=='external')?array("style" => "width:300px;"):array("disabled" => "disabled","readonly" => "readonly","style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "last_name"     => array(   "LABEL"                 => _tr("Last Name"),
                                            "REQUIRED"              => ($directory=='external')?"yes":"no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "work_phone"    => array(   "LABEL"                 => ($directory=='external')?_tr("Work's Phone Number"):_tr("Extension"),
                                            "REQUIRED"              => ($directory=='external')?"yes":"no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => ($directory=='external')?"":array("disabled" => "disabled","readonly" => "readonly"),
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "^[\*|#]*[[:digit:]]*$"),
                "department"    => array(   "LABEL"                 => _tr("Department"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "cell_phone"    => array(   "LABEL"                 => _tr("Cell Phone Number (SMS)"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => "",
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "^[\*|#]*[[:digit:]]*$"),
                "home_phone"    => array(   "LABEL"                 => _tr("Home Phone Number"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => "",
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "^[\*|#]*[[:digit:]]*$"),
                "fax1"          => array(   "LABEL"                 => _tr("FAX Number 1"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => "",
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "^[\*|#]*[[:digit:]]*$"),
                "fax2"          => array(   "LABEL"                 => _tr("FAX Number 2"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => "",
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "^[\*|#]*[[:digit:]]*$"),
                "email"         => array(   "LABEL"                 => _tr("Email"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => ($directory=='external')?array("style" => "width:300px;"):array("disabled" => "disabled","readonly" => "readonly","style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "([[:alnum:]]|.|_|-){1,}@([[:alnum:]]|.|_|-){1,}"),
                "im"            => array(   "LABEL"                 => _tr("Address IM (XMPP, Openfire)"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "ereg",
                                            "VALIDATION_EXTRA_PARAM"=> "([[:alnum:]]|.|_|-){1,}@([[:alnum:]]|.|_|-){1,}"),
                "picture"   => array(      "LABEL"                  => _tr("picture"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "FILE",
                                            "INPUT_EXTRA_PARAM"      => array("id" => "picture"),
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""),
                "province"    => array(     "LABEL"                 => _tr("Province"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "city"        => array(     "LABEL"                 => _tr("City"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "address"     => array(     "LABEL"                 => _tr("Address"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "company"     => array(     "LABEL"                 => _tr("Company"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "company_contact" => array( "LABEL"                 => ($directory=='external')?_tr("Contact person in your Company"):_tr("Manager"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "contact_rol" => array(     "LABEL"                 => ($directory=='external')?_tr("Contact person's current position"):_tr("Current position"),
                                            "REQUIRED"              => "no",
                                            "INPUT_TYPE"            => "TEXT",
                                            "INPUT_EXTRA_PARAM"     => array("style" => "width:300px;"),
                                            "VALIDATION_TYPE"       => "text",
                                            "VALIDATION_EXTRA_PARAM"=> ""),
                "notes"   => array(         "LABEL"                  => _tr("Notes"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "TEXTAREA",
                                            "INPUT_EXTRA_PARAM"      => array("id" => "notes"),
                                            "VALIDATION_TYPE"        => "text",
                                            "EDITABLE"               => "si",
                                            "COLS"                   => "40",
                                            "ROWS"                   => "4",
                                            "VALIDATION_EXTRA_PARAM" => ""),
                "status"   => array(        "LABEL"                  => _tr("Status"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => array("id" => "status"),
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""),
                );
    return $arrFields;
}

function save_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk, $update=FALSE)
{
    $directory = getParameter("type");
    $arrForm   = createFieldForm($directory);
    $oForm     = new paloForm($smarty, $arrForm);
    $pACL      = new paloACL($pDB_2);
    $id_user   = $pACL->getIdUser($_SESSION["tlania_user"]);
    $isAdminGroup = $pACL->isUserAdministratorGroup($_SESSION["tlania_user"]);

    if (isset($_GET['id']) && !ctype_digit($_GET['id'])) unset($_GET['id']);
    if (isset($_POST['id']) && !ctype_digit($_POST['id'])) unset($_POST['id']);

    if(!$oForm->validateForm($_POST)) {
        // Falla la validación básica del formulario
        $smarty->assign("mb_title", _tr("Validation Error"));
        $arrErrores = $oForm->arrErroresValidacion;
        $strErrorMsg = agendaValidationErrorMessage($arrErrores);

        $smarty->assign("mb_message", $strErrorMsg);

        $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
        $smarty->assign("SAVE", _tr("Save"));
        $smarty->assign("CANCEL", _tr("Cancel"));
        $smarty->assign("title", _tr("Address Book"));

        $smarty->assign("new_contact", _tr("New Contact"));
        $smarty->assign("address_from_csv", _tr("Address Book from CSV"));
        $smarty->assign("private_contact", _tr("Private Contact"));
        $smarty->assign("public_contact", _tr("Public Contact"));

        if(isset($_POST['address_book_options']) && $_POST['address_book_options']=='address_from_csv')
            $smarty->assign("check_csv", "checked");
        else $smarty->assign("check_new_contact", "checked");

        if(isset($_POST['address_book_status']) && $_POST['address_book_status']=='isPrivate')
            $smarty->assign("check_isPrivate", "checked");
        else $smarty->assign("check_isPublic", "checked");

        $smarty->assign("label_file", _tr("File"));
        $smarty->assign("DOWNLOAD", _tr("Download Address Book"));
        $smarty->assign("HeaderFile", _tr("Header File Address Book"));
        $smarty->assign("AboutContacts", _tr("About Address Book"));

        if($update)
        {
            $_POST["edit"] = 'edit';
            return view_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
        }else{
            // El mismo formulario de «Nuevo Contacto» (TYPE=external: Apellido y botones
            // Privado/Público), con lo ya escrito; antes faltaba TYPE y se perdían esas filas (AG-2)
            return new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
        }
    }else{ //NO HAY ERRORES
        $pictureUpload = isset($_FILES['picture']['name']) ? $_FILES['picture']['name'] : '';
        $file_upload = "";
        $ruta_destino = "/var/www/address_book_images";
        $idPost    = getParameter('id');
        $directory = getParameter('type');

        $data = array();
        $padress_book = new paloAdressBook($pDB);

        // Los contactos externos solo los modifica su propietario; los internos
        // (extensiones) solo los administradores
        $allowed = ($directory == 'external' || ($directory == 'internal' && $isAdminGroup));
        if ($allowed && ($update || $directory == 'internal'))
            $allowed = (bool)$padress_book->isEditablePublicContact($idPost, $id_user, $directory, $isAdminGroup, $dsnAsterisk);
        if (!$allowed) {
            $smarty->assign("mb_title", _tr("Validation Error"));
            $smarty->assign("mb_message", _tr("Not_allowed_contact"));
            return report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
        }

        $contactData = $padress_book->contactData($idPost, $id_user,$directory,$isAdminGroup,$dsnAsterisk);
        if($directory=="external")
           $idt = isset($contactData['id'])?$contactData['id']:null;
        else
           $idt = isset($contactData['id_on_address_book_db'])?$contactData['id_on_address_book_db']:null;

        $lastId = 0;
        if($update && isset($idt) && ctype_digit((string)$idt))
            $idImg = (string)$idt;
        else
            $idImg = date("YmdHis").'_'.bin2hex(random_bytes(4));   // único dentro de un mismo segundo
        //valido el tipo de archivo
        if(isset($pictureUpload) && is_string($pictureUpload) && $pictureUpload != ""){
            $errPicture = NULL;
            $tmpPicture = isset($_FILES['picture']['tmp_name']) ? $_FILES['picture']['tmp_name'] : '';
            // solo png o jpeg, decidido a partir del contenido; el nombre almacenado se genera
            $sizeImgUp = is_uploaded_file($tmpPicture) ? getimagesize($tmpPicture) : FALSE;
            $mapExt = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg');
            if (!preg_match('/\.(png|jpe?g)$/iD', $pictureUpload)) {
                $errPicture = _tr("Invalid file extension.- It must be png or jpg or jpeg");
            } elseif (!is_array($sizeImgUp) || !isset($mapExt[$sizeImgUp[2]])) {
                $errPicture = _tr("Possible file upload attack. Filename");
            } else {
                $ext = $mapExt[$sizeImgUp[2]];
                $renameFile = "$ruta_destino/$idImg.$ext";
                $file_upload = "$idImg.$ext";
                $thumbnail_path = "$ruta_destino/{$idImg}_Thumbnail.$ext";
                if (!move_uploaded_file($tmpPicture, $renameFile)) {
                    $errPicture = _tr("Error to Upload");
                } elseif (!redimensionarImagen($renameFile, $thumbnail_path, 48, 48)
                    || !redimensionarImagen($renameFile, $renameFile, 280, 200)) {
                    $errPicture = _tr("Possible file upload attack. Filename");
                }
            }
            if (!is_null($errPicture)) {
                $smarty->assign("mb_title", _tr("ERROR"));
                $smarty->assign("mb_message", $errPicture." : ".htmlspecialchars($pictureUpload, ENT_QUOTES, 'UTF-8'));
                if($update)
                    return view_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk, TRUE);
                else
                    return new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            }
        }

        $namedb = $last_namedb = $emaildb = "";
        $statusdb = "isPublic";
        $telefonodb = $idPost;
        $departmentdb = $imdb = "";

        if($directory=="external"){
            $namedb       = isset($_POST['name'])?$_POST['name']:"";
            $last_namedb  = isset($_POST['last_name'])?$_POST['last_name']:"";
            $telefonodb   = isset($_POST['work_phone'])?$_POST['work_phone']:"";
            $statusdb     = (isset($_POST['address_book_status']) && $_POST['address_book_status'] == 'isPublic') ? 'isPublic' : 'isPrivate';
            $emaildb      = isset($_POST['email'])?htmlspecialchars($_POST['email']):"";
        }
        else if($directory=="internal"){
            $departmentdb = isset($_POST['department'])?$_POST['department']:"";
            $imdb         = isset($_POST['im'])?$_POST['im']:"";
        }

        $cellphonedb  = isset($_POST['cell_phone'])?$_POST['cell_phone']:"";
        $homephonedb  = isset($_POST['home_phone'])?$_POST['home_phone']:"";
        $fax1db       = isset($_POST['fax1'])?$_POST['fax1']:"";
        $fax2db       = isset($_POST['fax2'])?$_POST['fax2']:"";
        $iduserdb     = isset($id_user)?"$id_user":"";
        $picturedb    = isset($file_upload)?"$file_upload":"";
        $provincedb   = isset($_POST['province'])?$_POST['province']:"";
        $citydb       = isset($_POST['city'])?$_POST['city']:"";
        $addressdb    = isset($_POST['address'])?$_POST['address']:"";
        $companydb    = isset($_POST['company'])?$_POST['company']:"";
        $company_contactdb  = isset($_POST['company_contact'])?$_POST['company_contact']:"";
        $contact_roldb      = isset($_POST['contact_rol'])?$_POST['contact_rol']:"";
        $directorydb  = $directory;
        $notesdb      = isset($_POST['notes'])?$_POST['notes']:"";

        $data = array($namedb, $last_namedb, $telefonodb, $cellphonedb, $homephonedb, $fax1db, $fax2db, $emaildb, $iduserdb,
            $picturedb, $provincedb, $citydb, $addressdb, $companydb, $company_contactdb, $contact_roldb, $directorydb, $notesdb, $statusdb, $departmentdb, $imdb);
        if($update && isset($contactData['id'])){ // actualizacion del contacto
            if($contactData){
                if($file_upload == ""){
                    $data[9] = $contactData['picture'];
                }

                $idt = ($directory=="external")?$contactData['id']:$contactData['id_on_address_book_db'];
                $result = $padress_book->updateContact($data,$idt);
                if(!$result){
                    $smarty->assign("mb_title", _tr("Validation Error"));
                    $smarty->assign("mb_message", _tr("Internal Error"));
                    return report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
                } else {
                    setASTDBcidname($dsn_agi_manager,array('name'=>$namedb,'last_name'=>$last_namedb,'telefono'=>$telefonodb,'status'=>$statusdb));
                }
            }else{
                $smarty->assign("mb_title", _tr("Validation Error"));
                $smarty->assign("mb_message", _tr("Internal Error"));
                return report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            }
        }else{ //// creacion de contacto
            $result = $padress_book->addContact($data);
            if(!$result){
                $smarty->assign("mb_title", _tr("Validation Error"));
                $smarty->assign("mb_message", _tr("Internal Error"));
                return new_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
            }

             setASTDBcidname($dsn_agi_manager,array('name'=>$namedb,'last_name'=>$last_namedb,'telefono'=>$telefonodb,'status'=>$statusdb));

            $lastId = $pDB->getLastInsertId();
            $idtmp  = ($directory=="external")?$lastId:$idPost;
            $contactData2 = $padress_book->contactData($idtmp, $id_user,$directory,$isAdminGroup,$dsnAsterisk);

            if($contactData2['picture']!="" && isset($contactData2['picture'])){
                $arrIm = explode(".",$contactData2['picture']);
                $renameFile = "$ruta_destino/".$lastId.".".$arrIm[count($arrIm)-1];
                $file_upload = $lastId.".".$arrIm[count($arrIm)-1];
                rename($ruta_destino."/".$contactData2['picture'], $renameFile);
                rename($ruta_destino."/".$idImg."_Thumbnail.".$arrIm[count($arrIm)-1], $ruta_destino."/".$lastId."_Thumbnail.".$arrIm[count($arrIm)-1]);
                $data[9] = $file_upload;
                $padress_book->updateContact($data,$lastId);
            }
        }

        if(!$result)
            return($pDB->errMsg);

        if(!empty($_POST['id']))
            header("Location: ?menu=$module_name&action=show&type=".rawurlencode($directory)."&id=".rawurlencode($_POST['id']));
        else
            header("Location: ?menu=$module_name");
    }
}

function deleteContact($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $padress_book = new paloAdressBook($pDB);
    $ruta_destino = "/var/www/address_book_images/";
    $pACL         = new paloACL($pDB_2);
    $id_user      = $pACL->getIdUser($_SESSION["tlania_user"]);
    $result       = "";

    foreach($_POST as $key => $values){
        if(substr($key,0,8) == "contact_")
        {
            $tmpBookID = substr($key, 8);
            if($padress_book->isEditablePublicContact($tmpBookID, $id_user, "external", false, null)){
                $contactTmp = $padress_book->contactData($tmpBookID, $id_user,"external", false, null);
                $result = $padress_book->deleteContact($tmpBookID, $id_user);
                delASTDBcidname($dsn_agi_manager,$contactTmp);
                if($contactTmp['picture']!="" && isset($contactTmp['picture'])){
                    if(is_file($ruta_destino."/".$contactTmp['picture']))
                        unlink($ruta_destino."/".$contactTmp['picture']);

                    $arrIm = explode(".",$contactTmp['picture']);
                    $typeImage = $arrIm[count($arrIm)-1];
                    if(is_file($ruta_destino."/{$tmpBookID}_Thumbnail.{$typeImage}"))
                        unlink($ruta_destino."/{$tmpBookID}_Thumbnail.{$typeImage}");
                }
            }
        }
    }
    $content = report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);

    return $content;
}

function view_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk, $update=FALSE)
{
    $directory = getParameter("type");
    $arrFormadress_book = createFieldForm($directory);
    $pACL    = new paloACL($pDB_2);
    $id_user = $pACL->getIdUser($_SESSION["tlania_user"]);
    $isAdminGroup = $pACL->isUserAdministratorGroup($_SESSION["tlania_user"]);

    $padress_book = new paloAdressBook($pDB);
    $oForm = new paloForm($smarty,$arrFormadress_book);
    $id = getParameter('id');

    if(isset($_POST["edit"]) || $update==TRUE){
        $oForm->setEditMode();
        if($padress_book->isEditablePublicContact($id, $id_user, $directory, $isAdminGroup, $dsnAsterisk)){
            $smarty->assign("Commit", 1);
            $smarty->assign("SAVE",_tr("Save"));
        }else{
            $smarty->assign("Commit", 0);
            $smarty->assign("SAVE",_tr("Save"));
        }
    }else{
        $oForm->setViewMode();
        $smarty->assign("Edit", 1);
        if($padress_book->isEditablePublicContact($id, $id_user, $directory, $isAdminGroup, $dsnAsterisk)){
            $smarty->assign("Edit", 1);
            $smarty->assign("EditW", 0);
        }else{
            $smarty->assign("Edit", 0);
            $smarty->assign("EditW", 0);
        }
    }

    $smarty->assign("EDIT", _tr("Edit"));
    $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
    $smarty->assign("CANCEL", _tr("Cancel"));
    $smarty->assign("title", _tr("Address Book"));
    $smarty->assign("FirstName",_tr("First Name"));
    $smarty->assign("LastName",_tr("Last Name"));
    $smarty->assign("PhoneNumber",_tr("Phone Number"));
    $smarty->assign("Email",_tr("Email"));
    $smarty->assign("address",_tr("Address"));
    $smarty->assign("company",_tr("Company"));
    $smarty->assign("notes",_tr("Notes"));
    $smarty->assign("picture",_tr("picture"));
    $smarty->assign("private_contact", _tr("Private Contact"));
    $smarty->assign("public_contact", _tr("Public Contact"));

    if(isset($_POST['address_book_options']) && $_POST['address_book_options']=='address_from_csv')
        $smarty->assign("check_csv", "checked");
    else $smarty->assign("check_new_contact", "checked");


    $smarty->assign("SAVE", _tr("Save"));
    $smarty->assign("CANCEL", _tr("Cancel"));
    $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
    $smarty->assign("label_file", _tr("File"));
    $smarty->assign("DOWNLOAD", _tr("Download Address Book"));
    $smarty->assign("HeaderFile", _tr("Header File Address Book"));
    $smarty->assign("AboutContacts", _tr("About Address Book"));

    $smarty->assign("style_address_options", "style='display:none'");

    $smarty->assign("idPhoto",$id);

    $contactData = $padress_book->contactData($id, $id_user, $directory, true, $dsnAsterisk);
    if($contactData){
        $smarty->assign("ID",$id);
        $smarty->assign("TYPE",$directory);
    }else{
        $smarty->assign("mb_title", _tr("Validation Error"));
        $smarty->assign("mb_message", _tr("Not_allowed_contact"));
        return report_adress_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk);
    }

    if($contactData['status']=='isPrivate')
       $smarty->assign("check_isPrivate", "checked");
    else if($contactData['status']=='isPublic')
        $smarty->assign("check_isPublic", "checked");
    else
        $smarty->assign("check_isPrivate", "checked");

    $clastname                = isset($contactData['last_name'])?$contactData['last_name']:"";
    $arrData['name']          = isset($_POST['name'])?$_POST['name']:$contactData['name'];
    $arrData['last_name']     = isset($_POST['last_name'])?$_POST['last_name']:$clastname;
    $arrData['work_phone']    = isset($_POST['work_phone'])?$_POST['work_phone']:$contactData['work_phone'];
    $arrData['cell_phone']    = isset($_POST['cell_phone'])?$_POST['cell_phone']:$contactData['cell_phone'];
    $arrData['home_phone']    = isset($_POST['home_phone'])?$_POST['home_phone']:$contactData['home_phone'];
    $arrData['fax1']          = isset($_POST['fax1'])?$_POST['fax1']:$contactData['fax1'];
    $arrData['fax2']          = isset($_POST['fax2'])?$_POST['fax2']:$contactData['fax2'];
    $arrData['email']         = isset($_POST['email'])?htmlspecialchars($_POST['email']):$contactData['email'];
    $arrData['province']      = isset($_POST['province'])?$_POST['province']:$contactData['province'];
    $arrData['city']          = isset($_POST['city'])?$_POST['city']:$contactData['city'];
    $arrData['address']       = isset($_POST['address'])?$_POST['address']:$contactData['address'];
    $arrData['company']       = isset($_POST['company'])?$_POST['company']:$contactData['company'];
    $arrData['company_contact'] = isset($_POST['company_contact'])?$_POST['company_contact']:$contactData['company_contact'];
    $arrData['contact_rol']     = isset($_POST['contact_rol'])?$_POST['contact_rol']:$contactData['contact_rol'];
    $arrData['directory']       = isset($_POST['directory'])?$_POST['directory']:$contactData['directory'];
    $arrData['notes']         = isset($_POST['notes'])?$_POST['notes']:$contactData['notes'];
    $arrData['picture']       = isset($_POST['picture'])?$_POST['picture']:$contactData['picture'];
    $arrData['status']        = isset($_POST['status'])?$_POST['status']:$contactData['status'];
    $arrData['department']    = isset($_POST['department'])?$_POST['department']:$contactData['department'];
    $arrData['im']            = isset($_POST['im'])?$_POST['im']:$contactData['im'];

    $smarty->assign("ShowImg",1);
    $htmlForm = $oForm->fetchForm("$local_templates_dir/new_adress_book.tpl",  _tr("Address Book"), $arrData);

    $contenidoModulo = "<form  method='POST' enctype='multipart/form-data' style='margin-bottom:0;' action='?menu=$module_name'>".agendaCsrfInput().$htmlForm."</form>";

    return $contenidoModulo;
}

/*
 * Número al que el usuario pidió llamar o transferir: el teléfono de trabajo de un
 * contacto externo que el usuario puede ver, o una extensión interna de la tabla devices.
 * NULL (y se establece $error) cuando no hay ninguno o no es un número marcable.
 */
function addressBookDestination($padress_book, $id_user, $typeContact, $idContact, $dsnAsterisk, &$error)
{
    $error = NULL;
    $idContact = is_string($idContact) ? $idContact : '';
    if ($typeContact == 'external') {
        $contactData = ctype_digit($idContact)
            ? $padress_book->contactData($idContact, $id_user, "external", false, null) : NULL;
        $number = is_array($contactData) && isset($contactData['telefono']) ? (string)$contactData['telefono'] : '';
    } else {
        $number = $padress_book->existsDeviceFreePBX($dsnAsterisk, $idContact) ? $idContact : '';
    }
    if (!agendaValidDialString($number)) {
        $error = _tr('Invalid phone number');
        return NULL;
    }
    return $number;
}

/* Extensión y dispositivo (marcación, descripción) del usuario autenticado, o NULL. */
function addressBookUserDevice($padress_book, $pACL, $dsnAsterisk, &$error)
{
    $error = _tr("You don't have extension number associated with user");
    $id_user = $pACL->getIdUser($_SESSION["tlania_user"]);
    if ($id_user == FALSE) return NULL;
    $user = $pACL->getUsers($id_user);
    if (!is_array($user) || count($user) < 1 || !isset($user[0][3]) || $user[0][3] == '') return NULL;
    $extension = (string)$user[0][3];
    $device = $padress_book->Obtain_Protocol_from_Ext($dsnAsterisk, $extension);
    if (!is_array($device) || !isset($device['dial'])) {
        $error = $padress_book->errMsg;
        return NULL;
    }
    $error = NULL;
    return array('id_user' => $id_user, 'extension' => $extension,
        'dial' => $device['dial'], 'description' => isset($device['description']) ? $device['description'] : '');
}

function call2phone($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $jsonObject = new PaloSantoJSON();
    $padress_book = new paloAdressBook($pDB);
    $pACL         = new paloACL($pDB_2);

    $me = addressBookUserDevice($padress_book, $pACL, $dsnAsterisk, $error);
    if (!is_null($me))
        $phone2call = addressBookDestination($padress_book, $me['id_user'], getParameter('typeContact'),
            getParameter('idContact'), $dsnAsterisk, $error);
    if (is_null($error) && !$padress_book->Call2Phone($me['extension'], $phone2call, $me['dial'], $me['description']))
        $error = _tr("The call couldn't be realized");
    if (!is_null($error)) $jsonObject->set_error($error);
    return $jsonObject->createJSON();
}


function transferCALL($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $jsonObject = new PaloSantoJSON();
    $padress_book = new paloAdressBook($pDB);
    $pACL         = new paloACL($pDB_2);

    $me = addressBookUserDevice($padress_book, $pACL, $dsnAsterisk, $error);
    if (!is_null($me))
        $phone2tranfer = addressBookDestination($padress_book, $me['id_user'], getParameter('typeContact'),
            getParameter('idContact'), $dsnAsterisk, $error);
    if (is_null($error) && !$padress_book->TransferCall($me['extension'], $phone2tranfer, $me['dial']))
        $error = _tr("The transfer couldn't be realized, maybe you don't have any conversation now.");
    if (!is_null($error)) $jsonObject->set_error($error);
    return $jsonObject->createJSON();
}
/*
******** Fin
*/



function getAction()
{
    if(getParameter("edit"))
        return "edit";
    else if(getParameter("commit"))
        return "commit";
    else if(getParameter("show"))
        return "show";
    else if(getParameter("delete"))
        return "delete";
    else if(getParameter("new"))
        return "new";
    else if(getParameter("save"))
        return "save";
    else if(getParameter("delete"))
        return "delete";
    else if(getParameter("action")=="show")
        return "show";
    else if(getParameter("action")=="download_csv")
        return "download_csv";
    else if(getParameter("action")=="call2phone")
        return "call2phone";
    else if(getParameter("action")=="transfer_call")
        return "transfer_call";
    else if(getParameter("action")=="getImage")
        return "getImage";
    else if(getParameter("action")=="microsip")
        return "microsip";
    else
        return "report";
}

/*
 * Directorio MicroSIP (JSON): los contactos externos propios y públicos del usuario,
 * más las extensiones de la PBX. Los contactos privados de otros usuarios nunca se listan.
 */
function addressBookMicrosip($pDB, $dsnAsterisk, $id_user)
{
    $return_json = array('refresh' => 0, 'items' => array());
    $item = function ($number, $name, $firstname, $lastname, $phone, $mobile, $email) {
        return array("number" => (string)$number, "name" => (string)$name, "firstname" => (string)$firstname,
            "lastname" => (string)$lastname, "phone" => (string)$phone, "mobile" => (string)$mobile,
            "email" => (string)$email, "address" => "", "city" => "", "state" => "", "zip" => "",
            "comment" => "", "presence" => 0, "starred" => 0, "info" => "");
    };

    $query = "SELECT ifnull(name,'') AS firstname, ifnull(last_name,'') AS lastname, ".
        "ifnull(telefono,'') AS number, ifnull(home_phone,'') AS phone, ifnull(cell_phone,'') AS mobile, ".
        "ifnull(email,'') AS email FROM contact ".
        "WHERE directory = 'external' AND (iduser = ? OR status = 'isPublic') ORDER BY last_name, name";
    $result = ($id_user == FALSE) ? array() : $pDB->fetchTable($query, true, array($id_user));
    if (is_array($result)) foreach ($result as $ct) {
        $return_json['items'][] = $item($ct['number'], trim($ct['firstname'].' '.$ct['lastname']),
            $ct['firstname'], $ct['lastname'], $ct['phone'], $ct['mobile'], $ct['email']);
    }

    $pDB2 = is_object($dsnAsterisk) ? $dsnAsterisk : new paloDB($dsnAsterisk);
    if (!$pDB2->connStatus) {
        $result = $pDB2->fetchTable("SELECT name, extension FROM users ORDER BY extension", true, array());
        if (is_array($result)) foreach ($result as $ct) {
            $return_json['items'][] = $item($ct['extension'], $ct['name'], $ct['name'], '', '', '', '');
        }
    }

    return json_encode($return_json);
}

function download_address_book($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    header("Cache-Control: private");
    header("Pragma: cache");
    header('Content-Type: text/csv; charset=utf-8; header=present');
    header("Content-disposition: attachment; filename=address_book.csv");
    return backup_contacts($pDB, $pDB_2);
}

function getImageContact($smarty, $module_name, $local_templates_dir, $pDB, $pDB_2, $arrConf, $dsn_agi_manager, $dsnAsterisk)
{
    $contact_id = getParameter('idPhoto');
    $thumbnail  = getParameter("thumbnail");
    $directory  = getParameter("type");

    $pACL       = new paloACL($pDB_2);
    $id_user    = $pACL->getIdUser($_SESSION["tlania_user"]);

    $ruta_destino = "/var/www/address_book_images";
    $imgDefault = $_SERVER['DOCUMENT_ROOT']."/modules/$module_name/images/Icon-user.png";
    $padress_book = new paloAdressBook($pDB);
    $contactData = $padress_book->contactData($contact_id, $id_user,$directory,true,$dsnAsterisk);
    if (!is_array($contactData)) $contactData = array();
    $idt = ($directory=="external")
        ? (isset($contactData['id']) ? $contactData['id'] : 0)
        : (isset($contactData['id_on_address_book_db']) ? $contactData['id_on_address_book_db'] : 0);

    // Las imágenes almacenadas siempre se llaman <id>.<ext> en este módulo
    $pic = (isset($contactData['picture']) && is_string($contactData['picture'])) ? basename($contactData['picture']) : '';
    $typeImage = strtolower(pathinfo($pic, PATHINFO_EXTENSION));
    $image = ($thumbnail=="yes")
        ? $ruta_destino."/".basename($idt."_Thumbnail.$typeImage")
        : $ruta_destino."/".$pic;

    header("Cache-Control: max-age=1800");
    header("Vary: Accept-Encoding");

    if($pic != '' && is_file($image)){
        if($typeImage == "png"){
            header("Content-type: image/png");
            $im = imagecreatefromPng($image);
            ImagePng($im);
        }else{
            header("Content-type: image/jpeg");
            $im = imagecreatefromJpeg($image);
            ImageJpeg($im);
        }
        return;
    }

    /* Gravatar es opcional ($arrConfModule['gravatar'] en configs/default.conf.php):
     * envía un hash del correo del contacto a un servicio externo y bloquearía
     * la página en una PBX sin acceso a Internet. */
    $image = '';
    if (!empty($arrConf['gravatar']) && isset($contactData['email']) && is_string($contactData['email'])
        && trim($contactData['email']) != '') {
        $image = curl_get_file("https://www.gravatar.com/avatar/".
            md5(strtolower(trim($contactData['email'])))."?d=404&s=200");
    }
    header("Content-type: image/png");
    echo ($image == '') ? file_get_contents($imgDefault) : $image;
}

/* Cuerpo de $url, o '' ante un error, HTTP 404 o pasados 3 segundos. */
function curl_get_file($url) {
    if (!function_exists('curl_init')) return '';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    $file = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return ($file === false || $httpCode != 200) ? '' : $file;
}

/* Fila de encabezado de la exportación CSV de la libreta de direcciones (también es el formato de importación). */
function addressBookCsvHeader()
{
    return array("Name", "Last Name", "Work's Phone Number", "Cell Phone Number (SMS)", "Home Phone Number",
        "FAX Number 1", "FAX Number 2", "Email", "Province", "City", "Address", "Company",
        "Contact person in your Company", "Contact person's current position", "Notes", "Status");
}

/* Exportación CSV de $contacts (filas de la tabla contact). */
function addressBookCsv(array $contacts)
{
    $csv = agendaCsvLine(addressBookCsvHeader());
    $cols = array('name', 'last_name', 'telefono', 'cell_phone', 'home_phone', 'fax1', 'fax2', 'email',
        'province', 'city', 'address', 'company', 'company_contact', 'contact_rol', 'notes', 'status');
    foreach ($contacts as $contact) {
        $row = array();
        foreach ($cols as $c) $row[] = isset($contact[$c]) ? $contact[$c] : '';
        $csv .= agendaCsvLine($row);
    }
    return $csv;
}

function backup_contacts($pDB, $pDB_2)
{
    $pAdressBook = new paloAdressBook($pDB);
    $pACL         = new paloACL($pDB_2);
    $id_user      = $pACL->getIdUser($_SESSION["tlania_user"]);
    $arrResult = $pAdressBook->getAddressBookByCsv(null, null, null, null, false, $id_user);

    if(!is_array($arrResult) || count($arrResult) == 0)
        return _tr("There aren't contacts").". ".$pAdressBook->errMsg;
    return addressBookCsv($arrResult);
}

function redimensionarImagen($ruta1,$ruta2,$ancho,$alto)
{

    # se obtene la dimension y tipo de imagen
    $datos=getimagesize($ruta1);

    if(!$datos)
        return false;

    $ancho_orig = $datos[0]; # Anchura de la imagen original
    $alto_orig = $datos[1];    # Altura de la imagen original
    $tipo = $datos[2];
    $img = "";
    if ($tipo==1){ # GIF
        if (function_exists("imagecreatefromgif"))
            $img = imagecreatefromgif($ruta1);
        else
            return false;
    }
    else if ($tipo==2){ # JPG
        if (function_exists("imagecreatefromjpeg"))
            $img = imagecreatefromjpeg($ruta1);
        else
            return false;
    }
    else if ($tipo==3){ # PNG
        if (function_exists("imagecreatefrompng"))
            $img = imagecreatefrompng($ruta1);
        else
            return false;
    }

    $anchoTmp = imagesx($img);
    $altoTmp = imagesy($img);
    if(($ancho > $anchoTmp || $alto > $altoTmp)){
        // Más pequeña que el destino: no se amplía, pero la copia (miniatura)
        // debe existir de todos modos para el llamante
        return ($ruta1 === $ruta2) || copy($ruta1, $ruta2);
    }

    # Se calculan las nuevas dimensiones de la imagen
    if ($ancho_orig>$alto_orig){
        $ancho_dest=$ancho;
        $alto_dest=($ancho_dest/$ancho_orig)*$alto_orig;
    }else{
        $alto_dest=$alto;
        $ancho_dest=($alto_dest/$alto_orig)*$ancho_orig;
    }

    // imagecreatetruecolor, solo estan en G.D. 2.0.1 con PHP 4.0.6+
    $img2=@imagecreatetruecolor($ancho_dest,$alto_dest) or $img2=imagecreate($ancho_dest,$alto_dest);

    // Redimensionar
    // imagecopyresampled, solo estan en G.D. 2.0.1 con PHP 4.0.6+
    @imagecopyresampled($img2,$img,0,0,0,0,$ancho_dest,$alto_dest,$ancho_orig,$alto_orig) or imagecopyresized($img2,$img,0,0,0,0,$ancho_dest,$alto_dest,$ancho_orig,$alto_orig);

    // Crear fichero nuevo, según extensión.
    if ($tipo==1) // GIF
    if (function_exists("imagegif"))
        imagegif($img2, $ruta2);
    else
        return false;

    if ($tipo==2) // JPG
    if (function_exists("imagejpeg"))
        imagejpeg($img2, $ruta2);
    else
        return false;

    if ($tipo==3)  // PNG
    if (function_exists("imagepng"))
        imagepng($img2, $ruta2);
    else
        return false;

    return true;

}
?>
