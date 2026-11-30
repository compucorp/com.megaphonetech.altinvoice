<table class="form-layout" id="altinvoice_settings">
  <tr id="include_link_to_pay">
    <td class="label">&nbsp;</td>
    <td>
        {$form.include_link_to_pay.html}
        {$form.include_link_to_pay.label}
    </td>
  </tr>
</table>
<script type="text/javascript">
  {literal}
  CRM.$(function($) {
    var target = $('.crm-preferences-form-block-invoice_is_email_pdf, .crm-preferences-form-block-is_email_pdf').first();
    if (target.length) {
      $('#include_link_to_pay').insertAfter(target);
      $('#altinvoice_settings').remove();
    }
  });
  {/literal}
</script>
