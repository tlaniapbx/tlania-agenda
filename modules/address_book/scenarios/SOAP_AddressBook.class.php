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
  | Issabel version 4.0.4                                                |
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
  $Id: SOAP_AddressBook.class.php,v 1.0 2011-03-31 11:50:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/modules/address_book/libs/core.class.php");

/*
 * Las operaciones SOAP reciben un objeto $request, mientras que core_AddressBook (usado también
 * por los recursos REST) recibe los parámetros uno por uno. PHP 8 rechaza
 * sobrescrituras con firmas incompatibles, por lo que esta clase envuelve un
 * core_AddressBook en lugar de extenderlo; las operaciones SOAP no cambian.
 */
class SOAP_AddressBook
{
    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Implementación de la libreta de direcciones
     *
     * @var core_AddressBook
     */
    private $core;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     Objeto del servidor SOAP
     */
    public function __construct($objSOAPServer)
    {
        $this->core = new core_AddressBook();
        $this->objSOAPServer = $objSOAPServer;
    }

    /**
     * Función estática que llama a la función getFP de core_AddressBook
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return core_AddressBook::getFP();
    }

    private static function _param($request, $name)
    {
        return (is_object($request) && isset($request->$name)) ? $request->$name : NULL;
    }

    private function _fault()
    {
        $eMSG = $this->core->getError();
        $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
    }

    /**
     * Función que implementa la llamada SOAP para ver la libreta de direcciones del usuario autenticado del servicio SOAP. La libreta de direcciones tiene una parte interna
     * que es una lista de extensiones disponibles, y una parte externa que reside en una base de datos SQLITE administrada por Tlania. Si
     * ocurre un error se lanza un SOAP fault
     *
     * @param mixed    $request:
     *                      addressBookType {internal, external}
     *                      offset (optional): positiveInteger
     *                      limit (optional): positiveInteger
     * @return mixed   Arreglo con la información de la lista de contactos (libreta de direcciones).
     */
    public function listAddressBook($request)
    {

        $return = $this->core->listAddressBook(self::_param($request, 'addressBookType'),
            self::_param($request, 'offset'), self::_param($request, 'limit'));
        if(!$return) $this->_fault();
        return $return;
    }

    /**
     * Función que implementa la llamada SOAP para agregar un nuevo contacto a la libreta de direcciones externa. Si ocurre un error se lanza un SOAP fault    * (excepción)
     *
     * @param mixed    $request:
     *                      phone:      número de teléfono del nuevo contacto
     *                      first_name: Nombre del contacto
     *                      last_name:  Apellido del contacto
     *                      email:      Correo del contacto
     * @return mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function addAddressBookContact($request)
    {
        $return = $this->core->addAddressBookContact(self::_param($request, 'phone'),
            self::_param($request, 'first_name'), self::_param($request, 'last_name'),
            self::_param($request, 'email'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para eliminar un contacto de la libreta de direcciones externa. Si ocurre un error se lanza un SOAP fault   * (excepción)
     * 
     * @param   mixed   $request:
     *                      id: ID del contacto a eliminar
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function delAddressBookContact($request)
    {
        $return = $this->core->delAddressBookContact(self::_param($request, 'id'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }
}
?>
