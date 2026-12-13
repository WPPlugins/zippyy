<?php
/**
 * Exit if accessed directly.
 *
 * @package Zippyy
 * @author Koushik Mondal <koushik@godash.ai>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$zippyy_sett=get_option('zippyy_weight_enabled');
        $zippyy_checked='';
        $zippyy_ck='';
        if($zippyy_sett=='yes'){
          $zippyy_checked='active';
          $zippyy_ck="checked";
        }else{
          $zippyy_checked='';
          $zippyy_ck="";
        }
        ?>
<div class="zippyy-settings">
<div id="wc_zippyy_banner_slotfills">
        <h2>Zippyy Plugins</h2>
      </div>
        <table id="dimw" class="tablenp widefat">
          <thead>
            <tr>
              <th class="name">Title</th>
              <th class="status">Enabled</th>
              <th class="description">Description</th> 
            </tr>
          </thead>
          <tbody class="ui-sortable">
            <tr> 
              <td>
                <h4 class="text-blue" style="margin:0px;">Push weight & Dimension</h4>
              </td>
              <td>
              <div class="toggle-btn  <?php echo esc_attr( $zippyy_checked ); ?>">
								   <input type="checkbox" name="zippyy_weight_toggle" class="cb-value"  value="" onclick="zippyy_active_weight()" <?php echo esc_attr( $zippyy_ck ); ?>/>
								   <span class="round-btn"></span>
							 </div>
              </td>
              <td width="40%">
                <p>Switch 'ON' to sends product weight and dimensions to Zippyy– just toggle the button to make it happen!</p>
              </td>
            </tr>
            <tr>
              <td>
                <h4 class="text-blue" style="margin:0px;">Webhook secret key</h4>
              </td>
              <td colspan="2">
                <input type="password" id="zippyy-webhook-secret" autocomplete="new-password" style="min-width:320px;"
                       placeholder="<?php echo get_option( 'zippyy_webhook_secret' ) ? esc_attr__( 'Saved - enter a new value to replace', 'zippyy' ) : esc_attr__( 'Paste the Webhook secret key from your Zippyy panel', 'zippyy' ); ?>" />
                <button type="button" class="button" onclick="zippyy_save_webhook_secret()">Save</button>
                <span id="zippyy-webhook-msg" style="margin-left:8px;"></span>
                <p class="description">Must match the Webhook secret key entered for this store in your Zippyy panel. Orders are sent to Zippyy automatically; no WooCommerce webhook needs to be created.</p>
              </td>
            </tr>
          </tbody>
        </table>
</div>