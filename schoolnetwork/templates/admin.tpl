{{* Statusanzeige oben *}}
<div class="well well-sm">
    <h4>{{$status_title}}</h4>
    <ul class="list-group">
        <li class="list-group-item">
            <span class="badge {{if $mode_closed}}badge-success{{else}}badge-danger{{/if}}">{{$mode_label}}</span>
            {{$mode_text}}
        </li>
        <li class="list-group-item">
            <span class="badge {{if $federation_closed}}badge-success{{else}}badge-danger{{/if}}">{{$federation_label}}</span>
            {{$federation_text}}
        </li>
        <li class="list-group-item">
            <span class="badge {{if $federation_sites_closed}}badge-success{{else}}badge-danger{{/if}}">{{$federation_sites_label}}</span>
            {{$federation_sites_text}}
        </li>
        <li class="list-group-item">
            <span class="badge {{if $registration_closed}}badge-success{{else}}badge-danger{{/if}}">{{$registration_label}}</span>
            {{$registration_text}}
        </li>
    </ul>
</div>

<form action="admin/addons/schoolnetwork" method="post">
    <input type="hidden" name="form_security_token" value="{{$form_security_token}}">

    {{include file="field_checkbox.tpl" field=$enable_closed}}
    {{include file="field_checkbox.tpl" field=$force_cron_guard}}
    {{include file="field_checkbox.tpl" field=$notify_admin}}

    {{include file="field_input.tpl" field=$allowed_email}}
    {{include file="field_input.tpl" field=$max_registered_users}}

    <div class="settings-submit-wrapper">
        <button type="submit" name="page_site" class="settings-submit btn btn-primary"
            value="save">{{$submit}}</button>
        <button type="submit" name="page_site" class="settings-submit btn btn-default"
            value="apply_preset">{{$apply_preset}}</button>
    </div>
</form>
