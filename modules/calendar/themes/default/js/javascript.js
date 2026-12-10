/* Mensaje traducido de arrLang_main (la ventana de contactos carga este script sin él) */
function calendarMessage(key)
{
    return (typeof arrLang_main != 'undefined' && arrLang_main[key]) || key;
}

/* Texto para el aviso de una petición REST fallida: el detalle del servidor cuando la respuesta
 * es un error JSON; si no lo es (error interno de PHP, página de error, respuesta vacía) o no
 * hubo respuesta, el código HTTP. Nunca lanza: antes, JSON.parse() fallaba con esas respuestas
 * y el diálogo se quedaba abierto sin ningún aviso (T5-07). */
function calendarAjaxErrorText(prefix, jqXHR)
{
    var detail = '';
    try {
        var r = JSON.parse(jqXHR.responseText);
        if (r && typeof r.error == 'string') detail = r.error;
        else if (r && r.error) detail = r.error.fd || r.error.fm || '';
    } catch (e) {}
    if (detail == '') {
        detail = (jqXHR && jqXHR.status)
            ? calendarMessage('MSG_SERVER_ERROR').replace('%s', jqXHR.status)
            : calendarMessage('MSG_SERVER_UNREACHABLE');
    }
    return prefix + ': ' + detail;
}

// Definir la función String.trim() en caso necesario
if (!String.prototype.trim) {
	String.prototype.trim = function() { return this.replace(/^\s+|\s+$/g, ''); }
}

// Definir la función Array.map() en caso necesario
if (!Array.prototype.map) {
	Array.prototype.map = function(fun /*, thisArg */) {
		"use strict";

		if (this === void 0 || this === null)
			throw new TypeError();

		var t = Object(this);
		var len = t.length >>> 0;
		if (typeof fun !== "function")
			throw new TypeError();

		var res = new Array(len);
		var thisArg = arguments.length >= 2 ? arguments[1] : void 0;
		for (var i = 0; i < len; i++) {
			// NOTA: la corrección absoluta exigiría usar Object.defineProperty.
			//       Pero ese método es relativamente nuevo, y la falla solo es
			//       posible si Object.prototype o Array.prototype
			//       tienen una propiedad |i| (muy improbable), por lo que se usa una alternativa
			//       menos correcta pero más portable.
			if (i in t)
				res[i] = fun.call(thisArg, t[i], i, t);
		}

		return res;
	};
}

// Definir toISOString en caso necesario
if (!Date.prototype.toISOString ) {
( function() {
	function pad(number) {
		if ( number < 10 ) {
			return '0' + number;
		}
		return number;
	}

    Date.prototype.toISOString = function() {
    	return this.getUTCFullYear() +
    		'-' + pad( this.getUTCMonth() + 1 ) +
    		'-' + pad( this.getUTCDate() ) +
    		'T' + pad( this.getUTCHours() ) +
    		':' + pad( this.getUTCMinutes() ) +
    		':' + pad( this.getUTCSeconds() ) +
    		'.' + (this.getUTCMilliseconds() / 1000).toFixed(3).slice( 2, 5 ) +
    		'Z';
    };
	}());
}

// Token de sesión (CSRF) incluido por el módulo en la página del calendario
function agendaCsrfToken()
{
    return $('input[name="agenda_csrf"]').first().val() || '';
}

$(document).ready(function() {
    /* Toda petición que cambia un evento (REST POST/DELETE al mismo
     * servidor) lleva el token en la cabecera X-CSRF-Token. */
    $.ajaxPrefilter(function(options, originalOptions, jqXHR) {
        var type = (options.type || 'GET').toUpperCase();
        if (type != 'GET' && type != 'HEAD' && !/^[a-z][a-z0-9+.-]*:\/\//i.test(options.url))
            jqXHR.setRequestHeader('X-CSRF-Token', agendaCsrfToken());
    });

	/* El DatePicker debe de inicializarse ANTES que el FullCalendar porque la
     * inicialización del FullCalendar toma todo el ancho restante disponible
     * al momento de dibujarse, y si el DatePicker se inicializa después, la
     * columna del último día de la semana se aplasta. */

    // Definición del calendario para navegar, con los nombres en el idioma de la interfaz
    // la ventana de contactos carga este script sin arrLang_main
    var fc = (typeof arrLang_main != 'undefined' && arrLang_main['FULLCALENDAR']) || {};
    $("#calendar_datepick").datepicker({
        monthNames: fc.monthNames,
        monthNamesShort: fc.monthNamesShort,
        dayNames: fc.dayNames,
        dayNamesShort: fc.dayNamesShort,
        dayNamesMin: fc.dayNamesMin,
        prevText: fc.prevText,
        nextText: fc.nextText,
        firstDay: 1,
        changeYear: true,
        changeMonth: true,
        showButtonPanel: false, //today buttom
        onChangeMonthYear: function(year, month, inst) {
            $('#calendar_main').fullCalendar('gotoDate', year, month - 1);
        },
        onSelect: function(dateText, inst){
            //// dateText mm/dd/yyyy
            //// año , mes[0,1,2,3...11], day
            var date = dateText.split("/",3);
            $('#calendar_main').fullCalendar('gotoDate', date[2], date[0] - 1, date[1]);
            $('#calendar_main').fullCalendar('changeView', 'agendaDay');
        }
    });

    // Botón de nuevo evento
    $("#calendar_newevent").on('click', function() {
        clearEventDialog();
        $('#calendar_eventdialog').dialog({
            title: arrLang_main['LBL_NEW_EVENT'],
            buttons: [
                {
                    text: arrLang_main['LBL_SAVE'],
                    'class': 'calendar-dialog-save',
                    click: function() {
                        var self = this;
                        var d = null;
                        // un error de la página no debe dejar el diálogo abierto sin aviso (T5-07)
                        try { d = saveEventDialog('/rest.php/' + getCurrentTlaniaModule() + '/CalendarEvent'); }
                        catch (e) { alert(calendarMessage('MSG_FAILED_CREATE_EVENT') + ': ' + calendarMessage('MSG_UNEXPECTED_ERROR') + ' (' + e.message + ')'); }
                        if (d != null) {
                            d.done(function() {
                                $(self).dialog('close');
                                $('#calendar_main').fullCalendar('refetchEvents');
                            })
                            .fail(function(result) {
                                alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_CREATE_EVENT'), result));
                            });
                        }
                    }
                },
                {
                    text: arrLang_main['LBL_CANCEL'],
                    click: function() { $(this).dialog('close'); }
                }
            ]
        }).dialog('open');
    });

    /* Definición del widget principal del calendario. Este script también se
     * pide desde el popup de contactos telefónicos, que no incluye fullCalendar.
     * Por lo tanto se verifica si fullCalendar está disponible. */
    if (typeof $('#calendar_main').fullCalendar != 'undefined') $('#calendar_main').fullCalendar($.extend({
        theme: true,    // Usar tema actual de jQueryUI
        editable: true, // Habilitar modificación de eventos (drag/resize)
        timeFormat: 'H:mm{ - H:mm}',
        events: '/rest.php/' + getCurrentTlaniaModule() + '/CalendarEvent?format=fullcalendar',
        header: {
            left:   'prev,next today create',
            center: 'title',
            right:  'month,agendaWeek,agendaDay'
        },
        firstDay: 1,        // Calendario usa lunes como primer día de semana
        year: $('input[name="server_year"]').val(),
        month: $('input[name="server_month"]').val(),
        /*
        loading: function(isLoading, view) {
            console.debug("fullCalendar.loading: " + (isLoading ? 'TRUE' : 'FALSE'));
            console.debug(view);
        },
        */
        eventDrop: function(event, dayDelta, minuteDelta, allDay, revertFunc,
                jsEvent, ui, view ) {
            /* El uso de toISOString() hace uso del hecho de que la función strtotime()
             * de PHP puede parsear el texto de Date.toISOString() */
            $.post(event.url, {
                startdate:  event.start.toISOString(),
                enddate:    event.end.toISOString()
            }, function(response) {
                //console.debug(response);
            }).fail(function(result) {
                revertFunc();
                alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_UPDATE_START'), result));
            });
        },
        eventResize: function( event, dayDelta, minuteDelta, revertFunc,
                jsEvent, ui, view ) {
            /* El uso de toISOString() hace uso del hecho de que la función strtotime()
             * de PHP puede parsear el texto de Date.toISOString() */
            $.post(event.url, {
                startdate:  event.start.toISOString(),
                enddate:    event.end.toISOString()
            }, function(response) {
                //console.debug(response);
            }).fail(function(result) {
                revertFunc();
                alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_UPDATE_DURATION'), result));
            });
        },
        eventClick: function(event, jsEvent, view) {
            openEventDialog(event.url);

            // Al devolver FALSE se impide que se abra en navegador el url REST
            return false;
        }
    }, fc));

    // Color del título del calendario
    $('.fc-header-title').css('color', '#E35332');

    // Preparar diálogo y widgets
    $('#calendar_eventdialog').dialog({
        autoOpen: false,
        width: 450,
        height: 500,
        modal: true,
        closeText: fc.closeText,
        // jQuery UI coloca el diálogo fuera del contenido del módulo: la clase le aplica los colores del tema (A-09)
        classes: { 'ui-dialog': 'calendar-event-dialog' }
    });
    // jQuery UI 1.12+: el aspecto de botón de alternancia para casillas es checkboxradio
    $('#CheckBoxRemi').checkboxradio({icon: false});
    $('#CheckBoxNoti').checkboxradio({icon: false});

    // Mostrar u ocultar recordatorio y correos según sea necesario
    $('#CheckBoxRemi').on('click', function() {
        if ($('#CheckBoxRemi').is(':checked')) {
            $('.remin').show();
        } else {
            $('.remin').hide();
        }
    });
    $('#CheckBoxNoti').on('click', function() {
        if ($('#CheckBoxNoti').is(':checked')) {
            $('.notif').show();
        } else {
            $('.notif').hide();
        }
    });

    // Un click en el icono de borrar correo quita la fila correspondiente
    $('#grilla').on('click', 'a.delete_email', function() {
        $($(this).parents('tr')[0]).remove();
        reindexEmailList($('#grilla tbody'));
    });

    // Cuenta de caracteres disponibles para TTS
    $(':input[name="tts"]')
        .on('change keyup', updateTTSCharCount);

    // Llamada de prueba con texto TTS
    $('#listenTTS').on('click', function() {
        var call_to = $(':input[name="call_to"]').val();
        var tts = $(':input[name="tts"]').val();
        if (tts == '') {
            alert(arrLang_main['MSG_ERROR_RECORDING']);
            return;
        }
        if (! /^\d+$/.test(call_to)) {
            alert(arrLang_main['MSG_ERROR_CALLTO']);
            return;
        }

        $.post('index.php', {
            menu:       getCurrentTlaniaModule(),
            action:     'previewtts',
            call_to:    call_to,
            tts:        tts,
            agenda_csrf: agendaCsrfToken(),
            rawmode:    'yes'
        }, function(response) {
            if (response.status == 'error') {
                alert(response.message);
            }
        });
    });

    // Se prepara autocompletado con fuente de contactos remotos en not. correo
    $("#tags")
    // no salir del campo al presionar Tab cuando se selecciona un elemento
    .on('keydown', function(event) {
        if (event.keyCode === $.ui.keyCode.TAB &&
            $(this).data( "autocomplete" ).menu.active ) {
            event.preventDefault();
        }
    })
    .autocomplete({
        minLength: 0,
        source: function(request, response) {
            var search = extractLast(request.term);

            // No se realiza búsqueda para cadenas vacías
            if (search.trim() == '') {
                response([]);
                return
            }

            // Se espera que la respuesta sea un arreglo de {label, value}
            $.get('index.php', {
                menu:       getCurrentTlaniaModule(),
                action:     'searchcontacts',
                rawmode:    'yes',
                search:     search
            }, response)
            .fail(function() {
                // En fallo, el API requiere que se llame response() siempre
                response([]);
            });
        },
        focus: function() {
            // evitar que se inserte un valor al enfocar
            return false;
        },
        select: function( event, ui ) {
            var terms = split(this.value);
            // quitar la entrada actual
            terms.pop();
            // agregar el elemento seleccionado
            terms.push( ui.item.label );
            // agregar un marcador para obtener la coma y el espacio al final
            terms.push("");
            this.value = terms.join(", ");
            return false;
        }
    });

    // Popup de búsqueda de número de teléfono
    $('#add_phone a').on('click', function() {
        var ancho = 600;
        var alto = 400;
        var winiz = (screen.width-ancho)/2;
        var winal = (screen.height-alto)/2;
        my_window = window.open(
                '?menu=' + getCurrentTlaniaModule() + '&action=phone_numbers&rawmode=yes',
                "my_window",
                "width="+ancho+",height="+alto+",top="+winal+",left="+winiz+
                    ",location=yes,status=yes,resizable=yes,scrollbars=yes,fullscreen=no,toolbar=yes");
        my_window.document.close();

    });

    // Esta clase sólo existe dentro del popup de contactos telefónicos
    $('.selected_contact_phone').on('click', function() {
        $(opener.document).find('#call_to').val($(this).text());
        window.close();
    });

    if ($('input[name="event_id"]').length > 0) {
        var event_id = $('input[name="event_id"]').val();
        if (event_id != undefined && event_id != '') openEventDialog('/rest.php/' + getCurrentTlaniaModule() + '/CalendarEvent/' + event_id);
    }
});

function openEventDialog(url)
{
    clearEventDialog();
    $.get(url, function(result) {
        fillEventDialog(result);

        $('#calendar_eventdialog').dialog({
            title: arrLang_main['LBL_EDIT_EVENT'],
            buttons: [
                {
                    text: arrLang_main['LBL_SAVE'],
                    'class': 'calendar-dialog-save',
                    click: function() {
                        var self = this;
                        var d = null;
                        // un error de la página no debe dejar el diálogo abierto sin aviso (T5-07)
                        try { d = saveEventDialog(url); }
                        catch (e) { alert(calendarMessage('MSG_FAILED_UPDATE_EVENT') + ': ' + calendarMessage('MSG_UNEXPECTED_ERROR') + ' (' + e.message + ')'); }
                        if (d != null) {
                            d.done(function() {
                                $(self).dialog('close');
                                $('#calendar_main').fullCalendar('refetchEvents');
                            })
                            .fail(function(result) {
                                alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_UPDATE_EVENT'), result));
                            });
                        }
                    }
                },
                {
                    text: arrLang_main['LBL_DELETE'],
                    click: function() {
                        var self = this;

                        if (confirm(arrLang_main['MSG_CONFIRM_DELETE_EVENT'])){
                            $.ajax({
                                type: 'DELETE',
                                url: url,
                                success: function() {
                                    $(self).dialog('close');
                                    $('#calendar_main').fullCalendar('refetchEvents');
                                }
                            })
                            .fail(function(result) {
                                alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_REMOVE_EVENT'), result));
                            });
                        }
                    }
                },
                {
                    text: arrLang_main['LBL_CANCEL'],
                    click: function() { $(this).dialog('close'); }
                }
            ]
        }).dialog('open');
    }).fail(function (result) {
        alert(calendarAjaxErrorText(calendarMessage('MSG_FAILED_FETCH_EVENT'), result));
    });
}

// Limpiar el diálogo de eventos para evento nuevo
function clearEventDialog()
{
    $(':input[name="event"]').val('');
    $(':input[name="description"]').val('');

    var today_str = formatdate(new Date);
    $(':input[name="date"]').val(today_str);
    $(':input[name="to"]').val(today_str);

    // Campos de llamada de recordatorio
    $(':input[name="ReminderTime"]').val('10');
    $(':input[name="call_to"]').val('');
    $(':input[name="tts"]').val('').trigger('change');
    $('#CheckBoxRemi').prop('checked', false).checkboxradio('refresh');
    $('.remin').hide();

    // Campos de notificaciones
    $('#CheckBoxNoti').prop('checked', false).checkboxradio('refresh');
    $('#tags').val('');
    $('.notif').hide();
    $('#grilla tbody').empty();

    // Para lista vacía de correos, no se mostrará tabla
    $('#grilla').hide();
}

// Llenar el diálogo de eventos con los datos del evento cargado
function fillEventDialog(eventdata)
{
    $(':input[name="event"]').val(eventdata.subject);
    $(':input[name="description"]').val(eventdata.description);

    /* Se tiene que usar la utilidad parseISO8601 para que el parseo de la fecha
     * funcione en IE8 (...típico) */
    $(':input[name="date"]').val(formatdate($.fullCalendar.parseISO8601(eventdata.starttime)));
    $(':input[name="to"]').val(formatdate($.fullCalendar.parseISO8601(eventdata.endtime)));

    // Campos de llamada de recordatorio
    if (eventdata.reminder_timer != null) $(':input[name="ReminderTime"]').val(eventdata.reminder_timer);
    if (eventdata.call_to != null) $(':input[name="call_to"]').val(eventdata.call_to);
    if (eventdata.recording != null) $(':input[name="tts"]').val(eventdata.recording).trigger('change');
    if (eventdata.asterisk_call) {
        $('#CheckBoxRemi').prop('checked', true).checkboxradio('refresh');
        $('.remin').show();
    }

    // Campos de notificaciones
    if (eventdata.emails_notification.length > 0) {
        $('#CheckBoxNoti').prop('checked', true).checkboxradio('refresh');
        $('.notif').show();
        $('#grilla').show();

        var module_name = getCurrentTlaniaModule();
        var grilla_tbody = $('#grilla tbody');
        var email_regexp = /^"?(.*?)"?\s*<?(\S+@\S+?)>?$/;
        for (var i = 0; i < eventdata.emails_notification.length; i++) {
            var emailrow = $(
                '<tr class="letra12">'
                    +'<td align="center"><!-- INDEX --></td>'
                    +'<td align="center"><!-- CONTACT --></td>'
                    +'<td align="center"><!-- EMAIL --></td>'
                    +'<td align="center" class="del_contact" >'+
                        '<a class="delete_email"><img align="absmiddle" src="modules/'+ module_name +'/images/delete.png"/></a>'
                    +'</td>'
                +'</tr>');
            var emailcells = emailrow.children('td');
            var email = eventdata.emails_notification[i];
            if (email.indexOf('"') == -1 && email.indexOf('<') == 0)
                email = '"" ' + email;
            var m = email_regexp.exec(email);
            if (m != null) {
                if (m[1] == '') m[1] = '-';
                $(emailcells[1]).text(m[1]);
                $(emailcells[2]).text(m[2]);
            } else {
                $(emailcells[1]).text('-');
                $(emailcells[2]).text(eventdata.emails_notification[i]);
            }
            emailrow.data('email', eventdata.emails_notification[i]);
            grilla_tbody.append(emailrow);
        }
        reindexEmailList(grilla_tbody);
    }
}

// Recalcular los índices de la lista de correos cuando se quita una fila
function reindexEmailList(grilla_tbody)
{
    grilla_tbody.children('tr').map(function(index) {
        $($(this).children('td')[0]).text(index + 1);
    });
}

// Recoger los valores del formulario para enviar vía POST
function saveEventDialog(url)
{
    var postvars = {
        startdate:      datehhmm($(':input[name="date"]').val()),
        enddate:        datehhmm($(':input[name="to"]').val()),
        subject:        $(':input[name="event"]').val(),
        description:    $(':input[name="description"]').val(),
        color:          rgb2hex($('#colorSelector .colorpicker-box').css('backgroundColor')),
        asterisk_call:  $('#CheckBoxRemi').is(':checked'),
        recording:      $(':input[name="tts"]').val(),
        call_to:        $(':input[name="call_to"]').val(),
        reminder_timer: $(':input[name="ReminderTime"]').val(),

        emails_notification: ($('#CheckBoxNoti').is(':checked'))
            ? $('#grilla tbody tr').map(function(tr) { return $(this).data('email'); }).get()
            : []
    };
    if ($('#CheckBoxNoti').is(':checked')) {
        var email_regexp = /^"?(.*?)"?\s*<?(\S+@\S+?)>?$/;
        var newemails = $('#tags').val().split(',').map(function (s) { return s.trim(); });
        for (var i = 0; i < newemails.length; i++) if (newemails[i] != '') {
            var m = email_regexp.exec(newemails[i]);
            if (m == null) {
                alert(arrLang_main['MSG_ERROR_INVALID_EMAIL']);
                return null;
            }
            postvars.emails_notification.push('"' + m[1] + '" <' + m[2] + '>');
        }
        if (postvars.emails_notification.length <= 0) {
            alert(arrLang_main['MSG_ERROR_NO_EMAILS']);
            return null;
        }
    }

    if (postvars.subject == '') {
        alert(arrLang_main['MSG_ERROR_EVENTNAME']);
        return null;
    }
    if (postvars.startdate == null || postvars.enddate == null) {
        alert(calendarMessage('MSG_ERROR_DATE_FORMAT'));
        return null;
    }
    if (postvars.startdate > postvars.enddate) {
        alert(arrLang_main['MSG_ERROR_DATE']);
        return null;
    }
    if (postvars.asterisk_call) {
        if (postvars.recording == '') {
            alert(arrLang_main['MSG_ERROR_RECORDING']);
            return null;
        }
        if (! /^\d+$/.test(postvars.call_to)) {
            alert(arrLang_main['MSG_ERROR_CALLTO']);
            return null;
        }
    }

    return $.post(url, postvars);
}

function updateTTSCharCount()
{
    var count = $('textarea[name=tts]').val().length;
    var available = 140 - count;
    if (available < 0){
        $('.counter').addClass("countExceeded");
    } else {
        $('.counter').removeClass("countExceeded");
    }
    $('.counter').text(available);
}

function rgb2hex(rgb)
{
    if (rgb.indexOf('#') == 0) return rgb;
    var m = /^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/.exec(rgb);
    if (m == null) return '';      // color ilegible (p. ej. transparente): el servidor conserva el suyo
    return '#' + ('000000' + ((parseInt(m[1]) * 256 + parseInt(m[2])) * 256 + parseInt(m[3])).toString(16)).substr(-6);
}

function datehhmm(s)
{
    var m = /^(\d+)-(\d+)-(\d+) (\d+):(\d+)$/.exec(s);
    if (m == null) return null;    // fecha ilegible: saveEventDialog() avisa
    return new Date(m[1], parseInt(m[2]) - 1, m[3], m[4], m[5]).toISOString();
}

function split(val) { return val.split(/,\s*/); }
function extractLast(term) { return split(term).pop(); }

function formatdate(d)
{
	// Date.print es provisto por jsCalendar en proceso de ser reemplazado
	if (typeof d.print != 'undefined')
		return d.print('%Y-%m-%d %H:%M');
	else
		return $.datepicker.formatDate('yy-mm-dd', d) + ' ' +
			$.datepicker.formatTime('HH:mm', {hour: d.getHours(), minute: d.getMinutes()});
}