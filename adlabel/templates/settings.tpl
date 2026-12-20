<input type="hidden" name="adlabel-form" value="1">
<p>{{$description}}</p>
{{include file="field_checkbox.tpl" field=$enabled}}

<div style="margin-top: 15px; padding: 10px; border: 1px dashed #ccc;">
    <p><strong>Preview of the label:</strong><br>
    {{$preview}}</p>

    {{include file="field_input.tpl" field=$prefix}}
    {{include file="field_input.tpl" field=$advertiser}}
    {{include file="field_input.tpl" field=$link_field}}
</div>

<!-- The save button is inserted by the core/theme (Bootstrap 3). -->
<div class="settings-submit-wrapper">
</div>
