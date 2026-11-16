<?php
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
 * The SOAP operations take one $request object, while core_AddressBook (also
 * used by the REST resources) takes the parameters one by one. PHP 8 refuses
 * overrides with incompatible signatures, so this class wraps a
 * core_AddressBook instead of extending it; the SOAP operations are unchanged.
 */
class SOAP_AddressBook
{
    /**
     * SOAP Server Object
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Address book implementation
     *
     * @var core_AddressBook
     */
    private $core;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     SOAP Server Object
     */
    public function __construct($objSOAPServer)
    {
        $this->core = new core_AddressBook();
        $this->objSOAPServer = $objSOAPServer;
    }

    /**
     * Static function that calls to the function getFP of core_AddressBook
     *
     * @return  array     Array with the definition of the function points.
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
     * Function that implements the SOAP call to see the address book of User Logon SOAP service. The address book has an internal part
     * that is a list of available extensions, and an external part that resides in SQLITE database managed by Issabel. If an
     * error exists a SOAP fault is thrown
     *
     * @param mixed    $request:
     *                      addressBookType {internal, external}
     *                      offset (optional): positiveInteger
     *                      limit (optional): positiveInteger
     * @return mixed   Array with the information of the contact list (address book).
     */
    public function listAddressBook($request)
    {

        $return = $this->core->listAddressBook(self::_param($request, 'addressBookType'),
            self::_param($request, 'offset'), self::_param($request, 'limit'));
        if(!$return) $this->_fault();
        return $return;
    }

    /**
     * Function that implements the SOAP call to add a new contact to the external address book. If an error exists a SOAP fault is    * thrown
     *
     * @param mixed    $request:
     *                      phone:      phone number of new contact
     *                      first_name: First Name of the contact
     *                      last_name:  Last Name of the contact
     *                      email:      Email of the contact
     * @return mixed   Array with boolean data, true if was successful or false if an error exists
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
     * Function that implements the SOAP call to remove a contact from the external address book. If an error exists a SOAP fault is   * thrown
     * 
     * @param   mixed   $request:
     *                      id: ID of the contact to remove
     * @return  mixed   Array with boolean data, true if was successful or false if an error exists
     */
    public function delAddressBookContact($request)
    {
        $return = $this->core->delAddressBookContact(self::_param($request, 'id'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }
}
?>
