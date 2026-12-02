<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-16, last modification 2026-11-19.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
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
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: paloSantoAdressBook.class.php, Thu 20 May 2021 06:54:46 PM EDT, nicolas@issabel.com
 */

require_once dirname(__FILE__).'/agendaSecurity.lib.php';
global $arrConf;
//include_once("$arrConf[basePath]/libs/paloSantoACL.class.php");

class paloAdressBook {
    var $_DB;
    var $errMsg;

    function __construct($pDB)
    {
        // Se recibe como parámetro una conexión paloDB o un DSN
        if (is_object($pDB)) {
            $this->_DB = $pDB;
            $this->errMsg = $this->_DB->errMsg;
        } else {
            $dsn = (string)$pDB;
            $this->_DB = new paloDB($dsn);

            if (!$this->_DB->connStatus) {
                $this->errMsg = $this->_DB->errMsg;
                // debo llenar alguna variable de error
            } else {
                // debo llenar alguna variable de error
            }
        }
    }

/*
Esta función obtiene todos los registros de la tabla pero, si el parámetro $count se pasa como true, la función solo devuelve
un arreglo con el campo "total" que contiene el total de registros.
*/
    function getAddressBook($limit=NULL, $offset=NULL, $field_name=NULL, $field_pattern=NULL, $count=FALSE, $iduser=NULL)
    {
        // SIEMPRE se debe filtrar por usuario activo. Véase bug Elastix #1529.
        $sql = 'SELECT '.($count ? 'COUNT(*) AS total' : '*, telefono work_phone').' FROM contact';
        $whereFields = array('(iduser = ? OR status = ?)',"directory='external'");
        $sqlParams = array($iduser, 'isPublic');

        // Filtro por campo específico. Por omisión se filtra por id
        if (!is_null($field_name) and !is_null($field_pattern)) {
            if (!in_array($field_name, array('id','name','last_name','telefono','cell_phone','home_phone',
                'fax1','fax2','extension','email','province','city','iduser','address','company','company_contact','contact_rol','notes','status')))
                $field_name = 'id';
            $cond = "$field_name LIKE ?";
            $sqlParams[] = $field_pattern;
            if ($field_name == 'telefono') {
                $cond = "($cond OR extension LIKE ?)";
                $sqlParams[] = $field_pattern;
            }
            $whereFields[] = $cond;
        }

        if (count($whereFields) > 0) $sql .= ' WHERE '.implode(' AND ', $whereFields);
        $sql .= ' ORDER BY last_name, name';

        if (!is_null($limit)) {
            $sql .= ' LIMIT ?';
            $sqlParams[] = (int)$limit;
        }
        if (!is_null($offset) && $offset > 0) {
            $sql .= ' OFFSET ?';
            $sqlParams[] = (int)$offset;
        }

        $result = $this->_DB->fetchTable($sql, true, $sqlParams);
        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
        }
        return $result;
    }

    function getInternalContacts($arrDevices)
    {
        $arrData = array();

        if(is_array($arrDevices) && count($arrDevices) > 0){
            foreach($arrDevices as $k => $dev)
                $arrIDs[] = $dev['id'];

            $query = "SELECT * FROM contact WHERE telefono IN (".
                implode(',', array_fill(0, count($arrIDs), '?')).
                ") AND directory='internal' AND status='isPublic'";

            $result = $this->_DB->fetchTable($query, true, $arrIDs);
            if (!is_array($result)) {
                $this->errMsg = $this->_DB->errMsg;
                return $arrData;
            }

            foreach($result as $k => $contact){
                $arrData[$contact['telefono']] = $contact;
            }
        }
        return $arrData;
    }

    function getAddressBookByCsv($limit=NULL, $offset=NULL, $field_name=NULL, $field_pattern=NULL, $count=FALSE, $iduser=NULL)
    {
        return $this->getAddressBook($limit, $offset, $field_name, $field_pattern, $count, $iduser);
    }

    function contactData($id, $id_user, $directory, $isAdminGroup, $dsn)
    {
        if($id=='null') { return; }
        if($directory == "external"){
            $where = "id=? and (iduser=? or status='isPublic') and directory='external'";
            $params = array($id, $id_user);

            $query   = "SELECT *, telefono work_phone FROM contact WHERE $where";

            $result=$this->_DB->getFirstRowQuery($query, true, $params);
            if (!is_array($result) || count($result) < 1)
                return;
            else
                return $result;
        }
        else if($directory == "internal" && $isAdminGroup){
            $matriz = $this->getDeviceFreePBX_Completed($dsn,1,0,"telefono",$id,FALSE);
            if(is_array($matriz) && count($matriz)>0) {
                $result = $matriz[0];
                if(!$result['exists_on_address_book_db'])
                    unset($result['id']);

            return $result;
        } else {
                return;
        }
        }
    }

    function addContact($data)
    {
        $queryInsert = "insert into contact(name,last_name,telefono,cell_phone,home_phone,fax1,fax2,email,iduser,picture,province,city,address,company,company_contact,contact_rol,directory,notes,status,department,im) values(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $result = $this->_DB->genQuery($queryInsert, $data);
        //echo $this->_DB->errMsg;
        return $result;
    }

    function addContactCsv($data)
    {
        $queryInsert = "insert into contact(name,last_name,telefono,cell_phone,home_phone,fax1,fax2,email,province,city,iduser,address,company,company_contact,contact_rol,notes,status,directory) values(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $result = $this->_DB->genQuery($queryInsert, $data);

        return $result;
    }

    function updateContact($data,$id)
    {
        $queryUpdate = "update contact set name=?, last_name=?, telefono=?, cell_phone=?, home_phone=?, fax1=?, fax2=?, email=?, iduser=?, picture=?, province=?, city=?, address=?, company=?, company_contact=?, contact_rol=?, directory=?, notes=?, status=?, department=?, im=? where id=?";
        $data[] = $id;
        $result = $this->_DB->genQuery($queryUpdate, $data);
        //echo $this->_DB->errMsg;
        return $result;
    }

    function existContact($name, $last_name, $telefono, $directory='external')
    {
        $query =     " SELECT count(*) as total FROM contact "
                    ." WHERE name=? and last_name=?"
                    ." and telefono=? and directory=?";
    $arrParam = array($name,$last_name,$telefono,$directory);
        $result=$this->_DB->getFirstRowQuery($query, true, $arrParam);
        if(!$result)
            $this->errMsg = $this->_DB->errMsg;
        return $result;
    }

    function deleteContact($id, $id_user)
    {
        $params = array($id, $id_user);
        $query = "DELETE FROM contact WHERE id=? and iduser=?";
        // genQuery() devuelve un bool (PHP 8 avisa por un offset de TRUE)
        return ($this->_DB->genQuery($query, $params) !== FALSE);
    }

    /**
     * Click-to-call: hace sonar el dispositivo propio del usuario ($channel, de la tabla
     * devices) y, una vez contestado, marca $destino en from-internal.
     */
    function Call2Phone($origen, $destino, $channel, $description)
    {
        if (!agendaValidDialString($origen) || !agendaValidDialString($destino)) {
            $this->errMsg = _tr('Invalid phone number');
            return FALSE;
        }
        if (!agendaValidDevice($channel)) {
            $this->errMsg = _tr('Invalid device');
            return FALSE;
        }
        $astman = agendaAmiConnect();
        if (is_null($astman)) {
            $this->errMsg = _tr('Error when connecting to Asterisk Manager');
            return FALSE;
        }
        $r = $astman->send_request('Originate', $this->Originate($origen, $destino, $channel, $description));
        $astman->disconnect();
        return self::_amiSuccess($r);
    }

    /**
     * Transferencia ciega: se busca la llamada en la que está el dispositivo del usuario ($channel)
     * mediante AMI (CoreShowChannels), y el par puenteado se redirige a
     * $destino en from-internal.
     */
    function TransferCall($origen, $destino, $channel)
    {
        if (!agendaValidDialString($destino)) {
            $this->errMsg = _tr('Invalid phone number');
            return FALSE;
        }
        if (!agendaValidDevice($channel)) {
            $this->errMsg = _tr('Invalid device');
            return FALSE;
        }
        $astman = agendaAmiConnect();
        if (is_null($astman)) {
            $this->errMsg = _tr('Error when connecting to Asterisk Manager');
            return FALSE;
        }
        $peer = $this->_findBridgedPeer($astman, $channel);
        if (is_null($peer)) {
            $astman->disconnect();
            return FALSE;
        }
        $r = $astman->send_request('Redirect', array(
            'Channel'   =>  $peer,
            'Exten'     =>  $destino,
            'Context'   =>  'from-internal',
            'Priority'  =>  1,
        ));
        $astman->disconnect();
        return self::_amiSuccess($r);
    }

    private static function _amiSuccess($r)
    {
        return is_array($r) && isset($r['Response']) && strcasecmp($r['Response'], 'Success') == 0;
    }

    /* Canal puenteado con un canal activo de $device, o NULL. */
    private function _findBridgedPeer($astman, $device)
    {
        $actionid = 'agenda-'.bin2hex(random_bytes(6));
        $r = $astman->send_request('CoreShowChannels', array('ActionID' => $actionid));
        if (!self::_amiSuccess($r)) return NULL;

        $channels = array();
        for ($i = 0; $i < 10000; $i++) {
            $ev = $astman->wait_response(TRUE, TRUE);
            if (!is_array($ev) || count($ev) == 0) break;
            if (!isset($ev['Event'])) continue;
            if (isset($ev['ActionID']) && $ev['ActionID'] !== $actionid) continue;
            if (strcasecmp($ev['Event'], 'CoreShowChannelsComplete') == 0) break;
            if (strcasecmp($ev['Event'], 'CoreShowChannel') == 0 && isset($ev['Channel']))
                $channels[] = $ev;
        }

        $prefix = strtolower($device).'-';
        foreach ($channels as $own) {
            if (strpos(strtolower($own['Channel']), $prefix) !== 0) continue;
            if (!isset($own['BridgeId']) || $own['BridgeId'] === '') continue;
            foreach ($channels as $other) {
                if ($other['Channel'] !== $own['Channel'] && isset($other['BridgeId'])
                    && $other['BridgeId'] === $own['BridgeId']
                    && agendaValidChannelName($other['Channel']))
                    return $other['Channel'];
            }
        }
        return NULL;
    }

    /* Parámetros de la acción Originate de click-to-call. */
    function Originate($origen, $destino, $channel="", $description="")
    {
        $parameters = array();
        $parameters['Channel']      = $channel;
        $parameters['CallerID']     = agendaAmiText($description)." <$origen>";
        $parameters['Exten']        = $destino;
        $parameters['Context']      = "from-internal";
        $parameters['Priority']     = 1;
        $parameters['Timeout']      = 30000;
        $parameters['Async']        = 'true';

        return $parameters;
    }

    /* entrada de búsqueda cidname/<número> para llamadas entrantes (base de datos asterisk). */
    static function setCidName($telefono, $name)
    {
        if (!agendaValidDialString($telefono)) return FALSE;
        $astman = agendaAmiConnect();
        if (is_null($astman)) return FALSE;
        $r = $astman->send_request('DBPut', array(
            'Family'    =>  'cidname',
            'Key'       =>  $telefono,
            'Val'       =>  agendaAmiText($name),
        ));
        $astman->disconnect();
        return self::_amiSuccess($r);
    }

    static function delCidName($telefono)
    {
        if (!agendaValidDialString($telefono)) return FALSE;
        $astman = agendaAmiConnect();
        if (is_null($astman)) return FALSE;
        $r = $astman->send_request('DBDel', array('Family' => 'cidname', 'Key' => $telefono));
        $astman->disconnect();
        return self::_amiSuccess($r);
    }

    function Obtain_Protocol_from_Ext($dsn, $id)
    {
        $pDB = new paloDB($dsn);

        $query = "SELECT dial, description FROM devices WHERE id=?";
        $result = $pDB->getFirstRowQuery($query, TRUE, array($id));
        if($result != FALSE) {
            return $result;
        } else {
            $this->errMsg = $pDB->errMsg;
            return FALSE;
        }
    }

    function existsDeviceFreePBX($dsn, $device)
    {
        $query = "SELECT count(*) existe FROM devices WHERE id=?";

        $pDB = new paloDB($dsn);
        if($pDB->connStatus)
            return false;
        $result = $pDB->getFirstRowQuery($query,true,array($device)); //se consulta a la base asterisk

        if(is_array($result) && count($result)>0){
            if($result['existe']>0)
                return true;
            else
                return false;
        }
        return false;
    }

    function getDeviceFreePBX($dsn, $limit=NULL, $offset=NULL, $field_name=NULL, $field_pattern=NULL,$count=FALSE)
    {
        //Definición de los campos a obtener. Si el parámetro $count es true, se obtiene el resultado de la función sql count(); en caso contrario, se obtienen todos los campos de la tabla.
        $fields=($count)?"count(id) as total":"*";

        //Comienza a construir la consulta.
        $query   = "SELECT $fields FROM devices ";

        $strWhere = "";
        $arrParam = array();
        if(!is_null($field_name) and !is_null($field_pattern))
        {
            if($field_name=='name'){
                $strWhere .= " description like ? ";
                $arrParam[] = $field_pattern;
            }
            else if($field_name=='telefono'){
                $strWhere .= " id like ? ";
                $arrParam[] = $field_pattern;
            }
        }

        // Cláusula WHERE aquí
        if(!empty($strWhere)) $query .= "WHERE $strWhere ";

        //ORDER BY
        $query .= " ORDER BY  description";

        // Límite
        if(!is_null($limit)){
            $limit = (int)$limit;
            $query .= " LIMIT $limit ";
        }

        if(!is_null($offset) and $offset > 0){
            $offset = (int)$offset;
            $query .= " OFFSET $offset";
        }

        $pDB = new paloDB($dsn);
        if($pDB->connStatus) { return false; }

        $result = $pDB->fetchTable($query,true,$arrParam); //se consulta a la base asterisk

        return $result;
    }

    function getDeviceFreePBX_Completed($dsn, $limit=NULL, $offset=NULL, $field_name=NULL, $field_pattern=NULL,$count=FALSE)
    {
        $arrDevices = $this->getDeviceFreePBX($dsn,$limit,$offset,$field_name,$field_pattern,$count);

        if(!$count){
            $arrVMs     = $this->getMailsFromVoicemail();
            $arrContact = $this->getInternalContacts($arrDevices);

            if(is_array($arrDevices)){
                foreach($arrDevices as &$device){
                    $device['name']          = $device['description'];
                    $device['work_phone']    = $device['id'];
                    $device['cell_phone']    = isset($arrContact[$device['id']]['cell_phone'])?$arrContact[$device['id']]['cell_phone']:"";
                    $device['home_phone']    = isset($arrContact[$device['id']]['home_phone'])?$arrContact[$device['id']]['home_phone']:"";
                    $device['fax1']          = isset($arrContact[$device['id']]['fax1'])?$arrContact[$device['id']]['fax1']:"";
                    $device['fax2']          = isset($arrContact[$device['id']]['fax2'])?$arrContact[$device['id']]['fax2']:"";
                    $device['email']         = isset($arrVMs[$device['id']])?$arrVMs[$device['id']]:"";
                    $device['province']      = isset($arrContact[$device['id']]['province'])?$arrContact[$device['id']]['province']:"";
                    $device['city']          = isset($arrContact[$device['id']]['city'])?$arrContact[$device['id']]['city']:"";
                    $device['address']       = isset($arrContact[$device['id']]['address'])?$arrContact[$device['id']]['address']:"";
                    $device['company']       = isset($arrContact[$device['id']]['company'])?$arrContact[$device['id']]['company']:"";
                    $device['company_contact'] = isset($arrContact[$device['id']]['company_contact'])?$arrContact[$device['id']]['company_contact']:"";
                    $device['contact_rol']     = isset($arrContact[$device['id']]['contact_rol'])?$arrContact[$device['id']]['contact_rol']:"";
                    $device['directory']       = isset($arrContact[$device['id']]['directory'])?$arrContact[$device['id']]['directory']:"";
                    $device['notes']         = isset($arrContact[$device['id']]['notes'])?$arrContact[$device['id']]['notes']:"";
                    $device['picture']       = isset($arrContact[$device['id']]['picture'])?$arrContact[$device['id']]['picture']:"";
                    $device['status']        = "isPublic";
                    $device['department']    = isset($arrContact[$device['id']]['department'])?$arrContact[$device['id']]['department']:"";
                    $device['im']            = isset($arrContact[$device['id']]['im'])?$arrContact[$device['id']]['im']:"";
                    $device['directory']     = "internal";
                    $device['exists_on_address_book_db'] = isset($arrContact[$device['id']])?true:false;
                    $device['id_on_address_book_db']     = isset($arrContact[$device['id']]['id'])?$arrContact[$device['id']]['id']:false;
                }
                return $arrDevices;
            }
            else{
                return array();//CASO ERROR
            }
        }
        else{
            if(is_array($arrDevices) && count($arrDevices)>0){
                return $arrDevices[0]['total'];
            }
            else
                return array(); //CASO DE ERROR
        }
    }

    /* mailbox => correo de cada mailbox de voicemail.conf que tiene uno */
    function getMailsFromVoicemail($path = "/etc/asterisk/voicemail.conf")
    {
        $result = array();
        $lines = is_readable($path) ? file($path) : FALSE;
        if (!is_array($lines)) return $result;
        foreach($lines as $line)
        {
            if (preg_match('/^\s*([[:alnum:]]+)\s*=>\s*(.*)$/', $line, $regs)) {
                $arrVal = explode(",", $regs[2]);
                if (count($arrVal) > 2 && trim($arrVal[2]) !== '')
                    $result[$regs[1]] = trim($arrVal[2]);
            }
        }
        return $result;
    }

    function isEditablePublicContact($id, $id_user, $directory, $isAdminGroup, $dns)
    {
        //Solo se pueden editar los contactos externos por medio
        //de sus creadores o dueños.
        //Tambien se pueden editar los contactos internos pero
        //solo lo hacen usuarios del grupo administrador

        if($directory == "external"){
            $params = array($id, $id_user);
            $query   = "SELECT * FROM contact WHERE id=? and iduser=? ";

            $result=$this->_DB->getFirstRowQuery($query, true, $params);
            if (!is_array($result) || count($result) < 1)
                return false;
            return $result;
        }
        else if($directory == "internal" && $isAdminGroup){
            return $this->existsDeviceFreePBX($dns,$id);
        }
        return false;
    }

    function getLastContactInsertedId()
    {
    $query = "SELECT seq FROM sqlite_sequence WHERE name='contact'";
    $result = $this->_DB->getFirstRowQuery($query);
    if($result === FALSE){
        $this->errMsg = $this->_DB->errMsg;
            return FALSE;
    }
    return (is_array($result) && isset($result[0])) ? (int)$result[0] : 0;
    }

//Esta función redimensiona una imagen y la guarda. El parámetro $image contiene la ruta de la imagen a redireccionar, $width y $height son el ancho y alto original de la image, $new_width y $new_height son el nuevo ancho y alto, $format contiene el tipo de imagen (GIF,JPEG,PNG) y $destination es la ruta destino donde se guardará la imagen redimensionada, a esta ruta hay que agregar la extensión.
    function saveResizeImage($image,$width,$height,$new_width,$new_height,$format,$destination)
    {
    $thumb = imagecreatetruecolor($new_width,$new_height);
    switch($format){
        case 1: //GIF
            $source = imagecreatefromgif($image);
            imagecopyresized($thumb,$source,0,0,0,0,$new_width,$new_height,$width,$height);
            $destination .= ".gif";
            imagegif($thumb,$destination);
            return ".gif";
        case 2: //JPEG
            $source = imagecreatefromjpeg($image);
            imagecopyresized($thumb,$source,0,0,0,0,$new_width,$new_height,$width,$height);
            $destination .= ".jpg";
            imagejpeg($thumb,$destination);
            return ".jpg";
        case 3: //PNG
            $source = imagecreatefrompng($image);
            imagecopyresized($thumb,$source,0,0,0,0,$new_width,$new_height,$width,$height);
            $destination .= ".png";
            imagepng($thumb,$destination);
            return ".png";
        default:
            return FALSE;
    }
    }
}
?>
