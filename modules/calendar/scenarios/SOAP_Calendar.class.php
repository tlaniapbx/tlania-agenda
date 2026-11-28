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
  $Id: SOAP_Calendar.class.php,v 1.0 2011-03-31 12:30:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/modules/calendar/libs/core.class.php");

/*
 * Las operaciones SOAP reciben un objeto $request, mientras que core_Calendar (usado también
 * por el recurso REST) recibe los parámetros uno por uno. PHP 8 rechaza
 * sobrescrituras con firmas incompatibles, por lo que esta clase envuelve un core_Calendar
 * en lugar de extenderlo; las operaciones SOAP no cambian.
 */
class SOAP_Calendar
{
    /**
     * Implementación del calendario
     *
     * @var core_Calendar
     */
    private $core;

    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     Objeto del servidor SOAP
     */
    public function __construct($objSOAPServer)
    {
        $this->core = new core_Calendar();
        $this->objSOAPServer = $objSOAPServer;
    }

    /**
     * Función estática que llama a la función getFP de su padre
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return core_Calendar::getFP();
    }

    /**
     * Función que implementa la llamada SOAP para ver los eventos del calendario
     * del usuario registrado, por rango de fechas. Si ocurre un error se lanza un SOAP fault
     * (excepción)
     * 
     * @param mixed request:
     *                  startdate:  (date)  Fecha de inicio del evento
     *                  enddate:    (date)  Fecha de fin del evento
     * @return  mixed   Arreglo con la información de los eventos del calendario
     */
    public function listCalendarEvents($request)
    {
        $request = $this->_fillNullParam($request);
        $return = $this->core->listCalendarEvents($request->startdate, $request->enddate);
        if(!$return){
            $eMSG = $this->core->getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return $return;
    }

    private function _fillNullParam($request)
    {
        if (!is_object($request)) $request = new stdClass();
        foreach (array('id', 'startdate', 'enddate', 'subject', 'description',
            'asterisk_call', 'recording', 'call_to', 'reminder_timer',
            'color', 'emails_notification') as $k)
            if (!isset($request->$k)) $request->$k = NULL;
        if (isset($request->emails_notification) && !is_array($request->emails_notification))
            $request->emails_notification = array($request->emails_notification);
        return $request;
    }

    /**
     * Función que implementa la llamada SOAP para agregar un nuevo evento puntual en el 
     * calendario del usuario registrado. Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  startdate:           (datetime) Fecha y hora de inicio del evento
     *                  enddate:             (datetime) Fecha y hora de fin del evento
     *                  subject:             (string)   Asunto del evento
     *                  description:         (string) Descripción larga del evento
     *                  asterisk_call:       (bool) TRUE si se debe generar una llamada de recordatorio
     *                  recording:           (string,optional) Nombre de la grabación usada para llamar. Es obligatorio si asterisk_call
     *                                                         es TRUE. El archivo debe existir en el directorio de grabaciones de la
     *                                                         extensión asociada al usuario.
     *                  call_to:             (string,optional) Extensión a la que se llama para el recordatorio. Si se omite, se asume la 
     *                                                         extensión asociada al usuario registrado. No aplica salvo que asterisk_call sea TRUE.
     *                  reminder_timer:      (string,optional) Minutos antes de los cuales se hará la llamada de recordatorio. Aplica si 
     *                                                         asterisk_call es TRUE. Por defecto se asume 0. Los valores normales ​​son 
     *                                                         10/30/60 minutos.
     *                  emails_notification: (array(string)) Cero o más correos serán notificados con un mensaje al crear el 
     *                                                        evento.
     *                  color:               (string,optional) Color del evento
     * @return mixed    Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function addCalendarEvent($request)
    {
        $request = $this->_fillNullParam($request);
        $return = $this->core->addCalendarEvent($request->startdate, $request->enddate,
            $request->subject, $request->description, $request->asterisk_call, 
            $request->recording, $request->call_to, $request->reminder_timer,
            $request->color, $request->emails_notification);
        if(!$return){
            $eMSG = $this->core->getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para actualizar un evento puntual en el 
     * calendario del usuario registrado. Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  id:                  (integer)  ID del evento a actualizar
     *                  startdate:           (datetime) Fecha y hora de inicio del evento
     *                  enddate:             (datetime) Fecha y hora de fin del evento
     *                  subject:             (string)   Asunto del evento
     *                  description:         (string) Descripción larga del evento
     *                  asterisk_call:       (bool) TRUE si se debe generar una llamada de recordatorio
     *                  recording:           (string,optional) Nombre de la grabación usada para llamar. Es obligatorio si asterisk_call
     *                                                         es TRUE. El archivo debe existir en el directorio de grabaciones de la
     *                                                         extensión asociada al usuario.
     *                  call_to:             (string,optional) Extensión a la que se llama para el recordatorio. Si se omite, se asume la 
     *                                                         extensión asociada al usuario registrado. No aplica salvo que asterisk_call sea TRUE.
     *                  reminder_timer:      (string,optional) Minutos antes de los cuales se hará la llamada de recordatorio. Aplica si 
     *                                                         asterisk_call es TRUE. Por defecto se asume 0. Los valores normales ​​son 
     *                                                         10/30/60 minutos.
     *                  emails_notification: (array(string)) Cero o más correos serán notificados con un mensaje al crear el 
     *                                                        evento.
     *                  color:               (string,optional) Color del evento
     * @return mixed    Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function editCalendarEvent($request)
    {
        $request = $this->_fillNullParam($request);
        $return = $this->core->editCalendarEvent($request->id,
            $request->startdate, $request->enddate,
            $request->subject, $request->description, $request->asterisk_call, 
            $request->recording, $request->call_to, $request->reminder_timer,
            $request->color, $request->emails_notification);
        if(!$return){
            $eMSG = $this->core->getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return array("return" => $return);
    }

    /**
     * Procedimiento que implementa la llamada SOAP para eliminar un evento existente del calendario del usuario registrado. Si
     * ocurre un error se lanza un SOAP fault
     * 
     * @param   mixed   $request:
     *                      id: ID del evento a eliminar
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function delCalendarEvent($request)
    {
        $request = $this->_fillNullParam($request);
        $return = $this->core->delCalendarEvent($request->id);
        if(!$return){
            $eMSG = $this->core->getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return array("return" => $return);
    }
}
?>