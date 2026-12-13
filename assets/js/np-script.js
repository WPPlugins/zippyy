function zippyy_active_weight(){
    if(jQuery('.zippyy-settings .toggle-btn').find('input.cb-value').is(':checked')) {
        alert('Are you sure you want to enable the product weight and dimension ?');

        zippyy_enable_weight();
    } else {
        alert('Are you sure you want to disable the product weight and dimension ?');

        zippyy_disable_weight();
    }
}
function zippyy_enable_weight(){
    var post_id = 'enable';
    jQuery.ajax({
        url : zippyy_weight_enable.ajax_url,
        type : 'post',
        data : {
            action : 'zippyy_weight_enable',
            nonce : zippyy_weight_enable.nonce,
            post_id : post_id
        },
        success : function( response ) {
            alert('The weight and dimensions have been successfully enabled');
            jQuery('.zippyy-settings .toggle-btn').addClass('active');

        }
    });
    return true;
}

function zippyy_disable_weight(){

    var post_id = 'disable';
    jQuery.ajax({
        url : zippyy_weight_disable.ajax_url,
        type : 'post',
        data : {
            action : 'zippyy_weight_disable',
            nonce : zippyy_weight_disable.nonce,
            post_id : post_id
        },
        success : function( response ) {
            alert('The weight and dimensions have been successfully disabled');
            jQuery('.zippyy-settings .toggle-btn').removeClass('active');

        }
    });
    return true;
}

function zippyy_save_webhook_secret(){
    var secret = jQuery('#zippyy-webhook-secret').val();
    var msg = jQuery('#zippyy-webhook-msg');
    if (!secret) {
        msg.text('Enter the secret first.').css('color', '#b32d2e');
        return;
    }
    jQuery.ajax({
        url : zippyy_webhook.ajax_url,
        type : 'post',
        data : {
            action : 'zippyy_save_webhook_secret',
            nonce : zippyy_webhook.nonce,
            secret : secret
        },
        success : function() {
            jQuery('#zippyy-webhook-secret').val('').attr('placeholder', 'Saved - enter a new value to replace');
            msg.text('Saved.').css('color', '#00a32a');
        },
        error : function() {
            msg.text('Could not save.').css('color', '#b32d2e');
        }
    });
}
