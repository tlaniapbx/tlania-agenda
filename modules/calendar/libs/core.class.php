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
  | (GPL) Version 2 (the 'License'); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an 'AS IS'  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
*/

define('ROOT', $_SERVER["DOCUMENT_ROOT"]);
ini_set('include_path', ini_get('include_path').':'.$_SERVER["DOCUMENT_ROOT"]);

require_once("libs/misc.lib.php");
require_once("configs/default.conf.php");
require_once("libs/paloSantoACL.class.php");
require_once("libs/paloSantoDB.class.php");
require_once("modules/calendar/configs/default.conf.php");

$arrConf = array_merge($arrConf,$arrConfModule);

require_once("modules/{$arrConf['module_name']}/libs/paloSantoCalendar.class.php");
require_once(dirname(__FILE__, 3).'/address_book/libs/agendaSecurity.lib.php');

$arrConf = array_merge($arrConf,$arrConfModule);

class core_Calendar
{
    /**
     * Mensaje de descripción del error
     *
     * @var array
     */
    private $errMsg;

    /**
     * Arreglo que contiene un objeto paloDB; la clave es el DSN de una base de datos específica
     *
     * @var array
     */
    private $_dbCache;

    /**
     * ID de usuario ACL del usuario autenticado
     *
     * @var integer
     */
    private $_id_user;

    /**
     * Objeto paloACL
     *
     * @var object
     */
    private $_pACL;

    /**
     * Constructor
     *
     */
    function __construct()
    {
        global $arrConf;

        $this->_dbCache = array();
        $this->_id_user = NULL;
        $this->errMsg   = NULL;
        $this->_pACL    = NULL;

        load_language(ROOT.'/');
        load_language_module($arrConf['module_name'], ROOT.'/');
    }

    /**
     * Función estática que crea un arreglo con todos los puntos funcionales con
     * los parámetros IN y OUT
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return array(
            'listCalendarEvents'    =>    array(
                'params_IN'        =>    array(
                    'startdate'       => array('type' => 'date',     'required' => true),
                    'enddate'         => array('type' => 'date',     'required' => true)
                ),
                'params_OUT'    =>    array(
                    'events'         => array('type' => 'array',   'required' => true, 'minOccurs'=>'0', 'maxOccurs'=>'unbounded',
                        'params' => array(
                            'id'                     => array('type' => 'positiveInteger',  'required' => true),
                            'startdate'              => array('type' => 'date',             'required' => true),
                            'enddate'                => array('type' => 'date',             'required' => true),
                            'starttime'              => array('type' => 'dateTime',         'required' => true),
                            'endtime'                => array('type' => 'dateTime',         'required' => true),
                            'subject'                => array('type' => 'string',           'required' => true),
                            'description'            => array('type' => 'string',           'required' => true),
                            'asterisk_call'          => array('type' => 'boolean',          'required' => true),
                            'recording'              => array('type' => 'string',           'required' => false),
                            'call_to'                => array('type' => 'string',           'required' => false),
                            'reminder_timer'         => array('type' => 'positiveInteger',  'required' => false),
                            'color'                  => array('type' => 'string',           'required' => true),
                            'emails_notification'    => array('type' => 'string',           'required' => true, 'minOccurs'=>'0', 'maxOccurs'=>'unbounded')
                        )
                    )
                ),
            ),
            'addCalendarEvent'    =>    array(
                'params_IN'        =>    array(
                    'startdate'                =>    array('required' => TRUE, 'type' => 'dateTime',),
                    'enddate'                =>    array('required' => TRUE, 'type' => 'dateTime',),
                    'subject'                =>    array('required' => TRUE, 'type' => 'string',),
                    'description'            =>    array('required' => TRUE, 'type' => 'string',),
                    'asterisk_call'            =>    array('required' => TRUE, 'type' => 'boolean',),
                    'recording'                =>    array('required' =>    FALSE,'type' => 'string',),
                    'call_to'                =>    array('required' => FALSE,'type' =>    'string',),
                    'reminder_timer'        =>    array('required' => FALSE,'type' => 'positiveInteger',),
                    'color'                    =>    array('required' => FALSE,'type' => 'string',),
                    'emails_notification'    =>    array('required' => TRUE, 'type' => 'string', 'minOccurs' => '0', 'maxOccurs' => 'unbounded', 
                    ),
                ),
                'params_OUT'    =>    array(
                    'return'    =>    array('required' => TRUE, 'type' =>    'boolean',),
                ),
            ),
            'editCalendarEvent'  =>  array(
                'params_IN'     =>  array(
                    'id'                    =>  array('required' => TRUE, 'type' => 'positiveInteger',),
                    'startdate'             =>  array('required' => FALSE, 'type' => 'dateTime',),
                    'enddate'               =>  array('required' => FALSE, 'type' => 'dateTime',),
                    'subject'               =>  array('required' => FALSE, 'type' => 'string',),
                    'description'           =>  array('required' => FALSE, 'type' => 'string',),
                    'asterisk_call'         =>  array('required' => FALSE, 'type' => 'boolean',),
                    'recording'             =>  array('required' => FALSE,'type' => 'string',),
                    'call_to'               =>  array('required' => FALSE,'type' => 'string',),
                    'reminder_timer'        =>  array('required' => FALSE,'type' => 'positiveInteger',),
                    'color'                 =>  array('required' => FALSE,'type' => 'string',),
                    'emails_notification'   =>  array('required' => FALSE, 'type' => 'string', 'minOccurs' => '0', 'maxOccurs' => 'unbounded', 
                    ),
                ),
                'params_OUT'    =>  array(
                    'return'    =>  array('required' => TRUE, 'type' => 'boolean',),
                ),
            ),
            'delCalendarEvent'    =>    array(
                'params_IN'        =>    array(
                    'id'        =>    array('required' => TRUE, 'type' =>    'positiveInteger',),
                ),
                'params_OUT'    =>    array(
                    'return'    =>    array('required' => TRUE, 'type' => 'boolean',),
                ),
            ),
        );
    }
    
    /**
     * Función que crea, si no existe en el atributo dbCache, un nuevo objeto paloDB para el DSN indicado
     *
     * @param   string   $sDSN   DSN de una base de datos específica
     * @return  object   objeto paloDB para la base de datos indicada
     */
    private function & _getDB($sDSN)
    {
        if (!isset($this->_dbCache[$sDSN])) {
            $this->_dbCache[$sDSN] = new paloDB($sDSN);
        }
        return $this->_dbCache[$sDSN];
    }

    /**
     * Función que crea, si no existe en el atributo _pACL, un nuevo objeto paloACL
     *
     * @return  object   objeto paloACL
     */
    private function & _getACL()
    {
        global $arrConf;

        if (is_null($this->_pACL)) {
            $pDB_acl = $this->_getDB($arrConf['tlania_dsn']['acl']);
            $this->_pACL = new paloACL($pDB_acl);
        }
        return $this->_pACL;
    }

    private function _getCalendar()
    {
        global $arrConf;

        $pCalendar = new paloSantoCalendar(
            $this->_getDB($arrConf['dsn_conn_database']),
            $this->_leerIdUser(), 
            ROOT.'/modules/'.$arrConf['module_name'].'/themes/default',
            $arrConf['dir_outgoing']);
        // Las llamadas de recordatorio van solo a extensiones internas (sin fraude telefónico)
        $pCalendar->reminderValidator = array($this, 'isInternalExtension');
        return $pCalendar;
    }

    /**
     * TRUE cuando $ext es una extensión de la PBX (tabla devices). Los recordatorios
     * pueden llamar a la extensión del dueño del evento o a otra extensión interna,
     * nunca a un número externo.
     */
    public function isInternalExtension($ext)
    {
        $dsn = generarDSNSistema('asteriskuser', 'asterisk', ROOT.'/');
        if (is_null($dsn)) return FALSE;
        $pDB = $this->_getDB($dsn);
        if ($pDB->connStatus) return FALSE;
        return agendaIsInternalExtension($pDB, (string)$ext);
    }

    /**
     * Función que lee el ID del usuario autenticado, que se asume está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  integer   ID de usuario ACL del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no existe
     */
    private function _leerIdUser()
    {
        if (!is_null($this->_id_user)) return $this->_id_user;

        $pACL = $this->_getACL();        
        $id_user = $pACL->getIdUser($_SERVER['PHP_AUTH_USER']);
        if ($id_user == FALSE) {
            $this->errMsg["fc"] = 'INTERNAL';
            $this->errMsg["fm"] = 'User-ID not found';
            $this->errMsg["fd"] = 'Could not find User-ID in ACL for user '.$_SERVER['PHP_AUTH_USER'];
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        $this->_id_user = $id_user;
        return $id_user;    
    }

    /**
     * Función que verifica si el parámetro puede interpretarse como una fecha, y devuelve el valor canónico de la fecha
     * con el formato yyyy-mm-dd en hora local.
     *
     * @param   string   $sDateString   cadena de fecha a interpretar como fecha
     * @return  date     fecha interpretada, o NULL si $sDateString no puede interpretarse
     */
    private function _checkDateFormat($sDateString)
    {
        $sTimestamp = strtotime($sDateString);
        if ($sTimestamp === FALSE) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Unrecognized date format, expected yyyy-mm-dd';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        return date('Y-m-d', $sTimestamp);
    }

    /**
     * Función que verifica si el parámetro puede interpretarse como una fecha, y devuelve el valor canónico de la fecha
     * con el formato yyyy-mm-dd hh:mm:ss en hora local.
     *
     * @param   string   $sDateString   cadena de fecha a interpretar como fecha y hora
     * @return  date     fecha interpretada, o NULL si $sDateString no puede interpretarse
     */
    private function _checkDateTimeFormat($sDateString)
    {
        $sTimestamp = strtotime($sDateString);
        if ($sTimestamp === FALSE) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Unrecognized date format, expected yyyy-mm-dd hh:mm:ss';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        return date('Y-m-d H:i:s', $sTimestamp);
    }

    /**
     * Función que verifica si el usuario autenticado está autorizado para el módulo indicado.
     *
     * @param   string   $sModuleName   nombre del módulo para el que se verifica la autorización del usuario
     * @return  boolean    true si el usuario está autorizado, o false si no
     */ 
    private function _checkUserAuthorized($sModuleName)
    {
        $pACL = $this->_getACL();        
        $id_user = $this->_leerIdUser();
        if (!$pACL->isUserAuthorizedById($id_user, "access", $sModuleName)) { 
            $this->errMsg["fc"] = 'UNAUTHORIZED';
            $this->errMsg["fm"] = 'Not authorized for this module: '.$sModuleName;
            $this->errMsg["fd"] = 'Your user login is not authorized for this functionality. Please contact your system administrator.';
            $this->errMsg["cn"] = get_class($this);
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Función que obtiene la extensión del usuario autenticado, que se asume está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  string   extensión del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no tiene una extensión     *                   asignada
     */
    private function _leerExtension()
    {
        // Identificar el usuario para averiguar el número telefónico origen
        $id_user = $this->_leerIdUser();

        $pACL = $this->_getACL();        
        $user = $pACL->getUsers($id_user);
        if ($user == FALSE) {
            $this->errMsg["fc"] = 'ACL';
            $this->errMsg["fm"] = 'ACL lookup failed';
            $this->errMsg["fd"] = 'Unable to read information from ACL - '.$pACL->errMsg;
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }
        
        // Verificar si tiene una extensión
        $extension = $user[0][3];
        if ($extension == "") {
            $this->errMsg["fc"] = 'EXTENSION';
            $this->errMsg["fm"] = 'Extension lookup failed';
            $this->errMsg["fd"] = 'No extension has been set for user '.$_SERVER['PHP_AUTH_USER'];
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }

        return $extension;        
    }

    /**
     * Punto funcional que devuelve los eventos del calendario del usuario autenticado
     *
     * @param   date    $startdate         Fecha de inicio del evento
     * @param   date    $enddate           Fecha de fin del evento
     * @return  array   Arreglo de contactos con la siguiente información:
     *                      id (positiveInteger) ID del evento en la base de datos
     *                      startdate (date) Fecha de inicio del evento
     *                      enddate (date) Fecha de fin del evento
     *                      starttime (datetime) Fecha y hora de inicio
     *                      endtime (datetime) hora final
     *                      subject (string) Asunto del evento
     *                      description (string) Descripción larga del evento
     *                      asterisk_call (bool) TRUE si se debe generar una llamada de recordatorio
     *                      Recording (string, optional) Nombre de la grabación usada para llamar.
     *                      call_to (string, optional) Extensión a la que se llama para el recordatorio
     *                      reminder_timer (string, optional) minutos antes de los cuales se hará la llamada de recordatorio
     *                      emails_notification (array (string)) Cero o más correos serán notificados con un mensaje al crear el
     *                                                            evento.
     *                   o false si ocurre un error
     */
    function listCalendarEvents($startdate = NULL, $enddate = NULL,
        $id_event = NULL, $bRawObjects = FALSE)
    {
        if (!$this->_checkUserAuthorized('calendar')) return false;

        // Validación de fechas
        $sFechaInicio = $sFechaFinal = NULL;
        if (is_null($id_event)) {
            if (isset($startdate)) {
                $sFechaInicio = $this->_checkDateFormat($startdate);
                if (is_null($sFechaInicio)) return false;
            }
            if (isset($enddate)) {
                $sFechaFinal  = $this->_checkDateFormat($enddate);
                if (is_null($sFechaFinal)) return false;
            }
            if (!is_null($sFechaInicio) && !is_null($sFechaFinal)) {
                if ($sFechaFinal < $sFechaInicio) {
                    $t = $sFechaFinal; $sFechaFinal = $sFechaInicio; $sFechaInicio = $t;
                }
            }
        }

        try {
            $pCalendar = $this->_getCalendar();
    
            // Elegir manera de leer en base a presencia de $id_event
            if (is_null($id_event)) {
                $r = $pCalendar->leerEventosActivosIntervalo($sFechaInicio, $sFechaFinal);
            } else {
                $r = $pCalendar->leerEvento($id_event);
                $r = is_null($r) ? array() : array($r);
            }

            if ($bRawObjects) return $r;
            
            $events = array();
            foreach ($r as $event) {
                $events[] = array(
                    'id'            =>  $event->id,
    
                    // Las siguientes 4 son fechas
                    'startdate'     =>  $event->date_start,
                    'enddate'       =>  $event->date_end,
                    'starttime'     =>  $event->datetime_start,
                    'endtime'       =>  $event->datetime_end,
    
                    'subject'       =>  $event->title,
                    'description'   =>  $event->description,
                    'asterisk_call' =>  (!is_null($event->reminder_callnum)),
                    
                    // Los siguientes 3 campos dependen de asterisk_call
                    'recording'     =>  (!is_null($event->reminder_callnum)) ? $event->reminder_tts : NULL,
                    'call_to'       =>  (!is_null($event->reminder_callnum)) ? $event->reminder_callnum : NULL,
                    'reminder_timer' => (!is_null($event->reminder_callnum)) ? $event->reminder_minutes : NULL,
                    
                    'emails_notification' => $event->notify_emails,
                    'color'         =>  $event->event_color,
                );
            }
            return array('events' => $events);
        } catch (InvalidCalendarPropertyException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Server configuration error';
                $this->errMsg["fd"] = 'Configuration error - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (FailedEventReadException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to read data from calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        }
    }

    /**
     * Punto funcional que agrega un nuevo evento al calendario del usuario autenticado
     *
     * @param   date      $startdate                 Fecha y hora de inicio del evento
     * @param   date      $enddate                   Fecha y hora de fin del evento
     * @param   string    $subject                   Asunto del evento
     * @param   string    $description               Descripción larga del evento
     * @param   boolean   $asterisk_call             TRUE si se debe generar una llamada de recordatorio
     * @param   string    $recording                 (Opcional)  Nombre de la grabación usada para llamar
     * @param   string    $call_to                   (Opcional) Extensión a la que se llama para el recordatorio
     * @param   string    $reminder_timer            (Opcional) Minutos antes de los cuales se hará la llamada de recordatorio
     * @param   array     $emails_notification       Cero o más correos serán notificados con un mensaje al crear el evento.
     * @param   string    $color                     (Opcional) Color del evento
     * 
     * @return  boolean   True si el evento se creó correctamente, o false si ocurre un error
     */
    function addCalendarEvent($startdate, $enddate, $subject, $description,
        $asterisk_call, $recording, $call_to, $reminder_timer,
        $color, $emails_notification, $getIdInserted = FALSE)
    {
        if (!$this->_checkUserAuthorized('calendar')) return false;

        // Validación de instantes de inicio y final
        $sFechaInicio = $this->_checkDateTimeFormat(isset($startdate) ? $startdate : NULL);
        $sFechaFinal  = $this->_checkDateTimeFormat(isset($enddate) ? $enddate : NULL);
        if (is_null($sFechaInicio) || is_null($sFechaFinal)) return false;
        if ($sFechaFinal < $sFechaInicio) {
            $t = $sFechaFinal; $sFechaFinal = $sFechaInicio; $sFechaInicio = $t;
        }

        // Verificar presencia de asunto y descripción
        if (!isset($subject) || trim($subject) == '') {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid subject';
            $this->errMsg["fd"] = 'Subject must be specified and nonempty';
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        if (!isset($description) || trim($description) == '') {
            $description = '';
        }

        // Validaciones dependientes de asterisk_call
        if (!isset($asterisk_call) || 
            ($asterisk_call !== TRUE && $asterisk_call !== FALSE)) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid reminder flag';
            $this->errMsg["fd"] = 'Reminder flag must be specified and be a boolean';
            $this->errMsg["cn"] = get_class($this);
            return false;
        }

        if (!isset($emails_notification)) $emails_notification = array();
        if (!is_array($emails_notification)) $emails_notification = array($emails_notification);

        try {
            $pCalendar = $this->_getCalendar();
            $event = $pCalendar->nuevoEvento();
            
            $event->title = trim($subject);
            $event->description = trim($description);
            $event->event_type = EVENTO_UNICO;
            $event->datetime_start = $sFechaInicio;
            $event->datetime_end = $sFechaFinal;
            if (!is_null($color)&& trim($color) != '') $event->event_color = $color;
            $event->notify_emails = $emails_notification;
            if ($asterisk_call) {
                $event->asignarRecordatorio(
                    (is_null($call_to) || trim($call_to) == '') ? $this->_leerExtension() : trim($call_to),
                    $recording,
                    $reminder_timer);
            } else {
                $event->quitarRecordatorio();
            }
            
            $event->guardarEvento();
            return $getIdInserted ? $event->id : TRUE;
        } catch (InvalidCalendarPropertyException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Invalid property';
                $this->errMsg["fd"] = 'Unable to set property - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (InvalidCalendarReminderException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Invalid reminder';
                $this->errMsg["fd"] = _tr('Unable to set reminder').' - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (FailedEventUpdateException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to create event in calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($pCalendar);
            }
            return false;
        }
    }

    function editCalendarEvent($id, $startdate = NULL, $enddate = NULL, 
        $subject = NULL, $description = NULL, $asterisk_call = NULL, 
        $recording = NULL, $call_to = NULL, $reminder_timer = NULL,
        $color = NULL, $emails_notification = NULL)
    {
        if (!$this->_checkUserAuthorized('calendar')) return false;

        // Verificar presencia de ID del evento
        if (!isset($id) || !preg_match('/^\d+$/D', (string)$id)) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid ID';
            $this->errMsg["fd"] = 'Event ID must be nonnegative integer';
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $id = (int)$id;

        try {
            $pCalendar = $this->_getCalendar();
            $event = $pCalendar->leerEvento($id);
            if (is_null($event)) {
                $this->errMsg["fc"] = 'CALENDAR';
                $this->errMsg["fm"] = 'Event lookup failed';
                $this->errMsg["fd"] = 'No event was found for user '.$_SERVER['PHP_AUTH_USER'];
                $this->errMsg["cn"] = get_class($pCalendar);
                return false;
            }
            
            // Validación de instantes de inicio y final
            $sFechaInicio = NULL; $sFechaFinal = NULL;
            if (!is_null($startdate)) {
                $sFechaInicio = $this->_checkDateTimeFormat($startdate);
                if (is_null($sFechaInicio)) return false;
                $event->datetime_start = $sFechaInicio;
            }
            if (!is_null($enddate)) {
                $sFechaFinal = $this->_checkDateTimeFormat($enddate);
                if (is_null($sFechaFinal)) return false;
                $event->datetime_end = $sFechaFinal;
            }
            if ($event->timestamp_end < $event->timestamp_start) {
                $t = $event->timestamp_end;
                $event->timestamp_end = $event->timestamp_start;
                $event->timestamp_start = $t;
            }

            if (!is_null($subject)) $event->title = trim($subject);
            if (!is_null($description)) $event->description = trim($description);
            if (!is_null($color)&& trim($color) != '') $event->event_color = $color;
            if (!is_null($emails_notification)) $event->notify_emails = $emails_notification;
            if (!is_null($asterisk_call)) {
                if ($asterisk_call) {
                    if (is_null($call_to)) $call_to = $event->reminder_callnum;
                    if (is_null($recording)) $recording = $event->reminder_tts;
                    if (is_null($reminder_timer)) $reminder_timer = $event->reminder_minutes;
                    $event->asignarRecordatorio(
                        (is_null($call_to) || trim($call_to) == '') ? $this->_leerExtension() : trim($call_to),
                        $recording,
                        $reminder_timer);
                } else {
                    $event->quitarRecordatorio();
                }
            }
            
            $event->guardarEvento();
            return TRUE;
        } catch (FailedEventReadException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to read data from calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (InvalidCalendarPropertyException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Invalid property';
                $this->errMsg["fd"] = 'Unable to set property - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (InvalidCalendarReminderException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Invalid reminder';
                $this->errMsg["fd"] = _tr('Unable to set reminder').' - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (FailedEventUpdateException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to update event in calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($pCalendar);
            }
            return false;
        }
    }

    /**
     * Punto funcional que elimina un evento existente del calendario del usuario autenticado
     *
     * @param   integer      $id        ID del evento a eliminar
     * @return  boolean      True si el evento se eliminó correctamente, o false si ocurre un error
     */
    function delCalendarEvent($id)
    {
        if (!$this->_checkUserAuthorized('calendar')) return false;

        // Verificar presencia de ID del evento
        if (!isset($id) || !preg_match('/^\d+$/D', (string)$id)) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid ID';
            $this->errMsg["fd"] = 'Event ID must be nonnegative integer';
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $id = (int)$id;

        try {
            $pCalendar = $this->_getCalendar();
            $event = $pCalendar->leerEvento($id);
            if (is_null($event)) {
                $this->errMsg["fc"] = 'CALENDAR';
                $this->errMsg["fm"] = 'Event lookup failed';
                $this->errMsg["fd"] = 'No event was found for user '.$_SERVER['PHP_AUTH_USER'];
                $this->errMsg["cn"] = get_class($pCalendar);
                return false;
            }
            
            $event->borrarEvento();
            return TRUE;
        } catch (FailedEventReadException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to read data from calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($this);
            }
            return false;
        } catch (FailedEventUpdateException $e) {
            if (is_null($this->errMsg)) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to delete event in calendar - '.$e->getMessage();
                $this->errMsg["cn"] = get_class($pCalendar);
            }
            return false;
        }
    }

    /**
     * 
     * Función que devuelve el mensaje de error
     *
     * @return  string   Mensaje de error si hubo un error.
     */
    public function getError()
    {
        return $this->errMsg;
    }
}
?>