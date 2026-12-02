$(document).ready(function(){

    $('.table_data tr').on('mouseover', function() {
        if(!($(this).attr("class")))
            $(this).children(':last-child').children(':first-child').children(':last-child').children(':first-child').attr("style", "visibility: visible;");

    });

    $('.table_data tr').on('mouseout', function(){
        if(!($(this).attr("class")))
            var dd = $(this).children(':last-child').children(':first-child').children(':last-child').children(':first-child').attr("style", "visibility: hidden;");
    });

    // Los enlaces de llamada y transferencia llevan el contacto en atributos data
    $(document).on('click', 'a.agenda-call', function(e) {
        e.preventDefault();
        callContact($(this).attr('data-id'), $(this).attr('data-type'));
    });
    $(document).on('click', 'a.agenda-transfer', function(e) {
        e.preventDefault();
        transferCall($(this).attr('data-id'), $(this).attr('data-type'));
    });
});

// Token de sesión (CSRF) incluido en la página por el módulo
function agendaCsrfToken()
{
    return $('input[name="agenda_csrf"]').first().val() || '';
}

function addressBookAction(action, idContact, typeContact)
{
    var arrAction = new Array();
    arrAction["menu"]="address_book";
    arrAction["action"]=action;
    arrAction["rawmode"]="yes";
    arrAction["idContact"]=String(idContact);
    arrAction["typeContact"]=String(typeContact);
    arrAction["agenda_csrf"]=agendaCsrfToken();

    request("index.php", arrAction, false,
        function(arrData,statusResponse,error){
            if(error != ''){
                alert(error);
            }
        }
    );
}

function callContact(idContact,typeContact){
    addressBookAction("call2phone", idContact, typeContact);
}

function transferCall(idContact,typeContact){
    addressBookAction("transfer_call", idContact, typeContact);
}
