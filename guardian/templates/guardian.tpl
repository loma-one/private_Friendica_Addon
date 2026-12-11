<div id="admin-users" class="adminpage generic-page-wrapper">
    <div class="panel-heading">
        <h1><i class="ri-shield-line"></i> {{$title}} <span class="badge">{{$count}}</span></h1>
    </div>

    {{if $wave_alert}}
    <div class="alert alert-danger" style="margin: 10px 15px;">
        <i class="ri-alarm-warning-line"></i> <strong>{{$wave_alert}}</strong>
    </div>
    {{/if}}

    <div style="margin: 0 15px 15px 15px;">
        <div class="row">
            <div class="col-xs-6">
                <form method="get" action="{{$sort_url}}" class="form-inline">
                    <div class="input-group">
                        <span class="input-group-addon"><i class="ri-filter-line"></i> Ansicht</span>
                        <select name="view" class="form-control input-sm" onchange="this.form.submit()">
                            <option value="48h" {{if $view_mode == '48h'}}selected{{/if}}>Letzte 48 Stunden</option>
                            <option value="spam" {{if $view_mode == 'spam'}}selected{{/if}}>Spam-Verdacht</option>
                            <option value="pending" {{if $view_mode == 'pending'}}selected{{/if}}>Nur ausstehende</option>
                            <option value="inactive" {{if $view_mode == 'inactive'}}selected{{/if}}>Inaktiv (nie angemeldet)</option>
                            <option value="all" {{if $view_mode == 'all'}}selected{{/if}}>Alle Accounts</option>
                        </select>
                    </div>
                    <input type="hidden" name="search" value="{{$search_val}}">
                </form>
            </div>
            <div class="col-xs-6 text-right">
                <div class="input-group" style="width: 250px; display: inline-table;">
                    <span class="input-group-addon"><i class="ri-search-line"></i></span>
                    <input type="text" id="guardian-live-search" class="form-control input-sm" placeholder="Suche (Name, IP, AS, E-Mail)..." autocomplete="off">
                </div>
            </div>
        </div>
    </div>

    <form method="post" action="{{$base_url}}/guardian" id="guardian-form">
    <div class="table-responsive" style="padding: 0 15px;">
        <table class="table table-striped table-hover" id="guardian-table">
            <thead>
                <tr class="active">
                    <th width="1%"></th>
                    <th>
                        <a href="{{$sort_url}}?sort=display_name&order={{$next_order}}&view={{$view_mode}}&search={{$search_val}}">
                            Benutzer {{if $sort_by == 'display_name'}}<i class="ri-arrow-{{if $next_order == 'asc'}}down{{else}}up{{/if}}-s-line"></i>{{/if}}
                        </a>
                    </th>
                    <th>Status</th>
                    <th style="white-space: nowrap;">
                        <a href="{{$sort_url}}?sort=register_date&order={{$next_order}}&view={{$view_mode}}&search={{$search_val}}">
                            Registriert {{if $sort_by == 'register_date'}}<i class="ri-arrow-{{if $next_order == 'asc'}}down{{else}}up{{/if}}-s-line"></i>{{/if}}
                        </a>
                    </th>
                    <th>
                        <a href="{{$sort_url}}?sort=spam_score&order={{$next_order}}&view={{$view_mode}}&search={{$search_val}}">
                            Score {{if $sort_by == 'spam_score'}}<i class="ri-arrow-{{if $next_order == 'asc'}}down{{else}}up{{/if}}-s-line"></i>{{/if}}
                        </a>
                    </th>
                    <th class="text-left">Details / Grund</th>
                </tr>
            </thead>
            <tbody>
            {{foreach $users as $u}}
                <tr id="row-{{$u.uid}}" class="{{if $u.spam_score >= 100}}danger{{elseif $u.spam_score >= 30}}warning{{/if}}">
                    <td class="text-center" style="vertical-align: middle;">
                        <input type="checkbox" class="audit-check" name="guardian_uids[]" value="{{$u.uid}}" data-uid="{{$u.uid}}">
                    </td>
                    <td>
                        <strong>
                            <a href="{{$base_url}}/profile/{{$u.nickname}}" target="_blank">{{$u.display_name}}</a>
                        </strong><br>
                        <small><a href="{{$base_url}}/profile/{{$u.nickname}}/profile" target="_blank">@{{$u.nickname}}</a></small><br>
                        <small>{{$u.email}}</small><br>
                        <small class="text-muted"><i class="ri-global-line"></i> IP: <strong>{{$u.register_ip}}</strong></small><br>
                        <small class="text-muted"><i class="ri-building-line"></i> AS: <strong>{{$u.register_asn}}</strong></small>
                    </td>
                    <td style="vertical-align: middle;"><span class="label label-{{$u.status_class}}">{{$u.status_text}}</span></td>
                    <td style="vertical-align: middle; white-space: nowrap;"><small>{{$u.register_date}}</small></td>
                    <td style="vertical-align: middle;"><span class="badge">{{$u.spam_score}}</span></td>
                    <td style="max-width: 200px; text-align: left;">
                        {{foreach $u.spam_reasons as $reason}}<span class="label label-default" style="font-weight:normal; margin-right:2px; display: inline-block; margin-bottom: 2px;">{{$reason}}</span>{{/foreach}}
                    </td>
                </tr>
            {{/foreach}}
            </tbody>
        </table>
    </div>

    <div style="margin: 0 15px 15px 15px;" class="form-inline">
        <button type="submit" name="guardian_action" value="block" class="btn btn-sm btn-warning">
            <i class="ri-forbid-line"></i> Sperren
        </button>
        <button type="submit" name="guardian_action" value="unblock" class="btn btn-sm btn-success">
            <i class="ri-check-line"></i> Entsperren
        </button>
        <span style="margin-left: 25px;">
            <input type="text" name="guardian_confirm" class="form-control input-sm" placeholder="LOESCHEN" style="width: 100px;" autocomplete="off">
            <button type="submit" name="guardian_action" value="delete" class="btn btn-sm btn-danger"
                onclick="return confirm('Markierte Accounts unwiderruflich löschen?');">
                <i class="ri-delete-bin-line"></i> Löschen
            </button>
        </span>
    </div>
    </form>

    <div class="panel-footer text-center">{{$pager nofilter}}</div>
    <div style="margin: 20px 15px;">{{$hilfe nofilter}}</div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.audit-check').forEach(function(box) {
            const uid = box.getAttribute('data-uid');
            if (localStorage.getItem('guardian_checked_' + uid) === 'true') {
                box.checked = true;
                document.getElementById('row-' + uid).classList.add('row-checked');
            }
            box.addEventListener('change', function() {
                document.getElementById('row-' + uid).classList.toggle('row-checked', box.checked);
                localStorage.setItem('guardian_checked_' + uid, box.checked);
            });
        });

        // Live-Suche: blendet nur visuell aus, Checkboxen im DOM bleiben unberuehrt
        const searchInput = document.getElementById('guardian-live-search');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value.toLowerCase().trim();
                const rows = document.querySelectorAll('#guardian-table tbody tr');

                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = (query === '' || text.includes(query)) ? '' : 'none';
                });
            });
        }
    });
</script>

<style>
    .row-checked { opacity: 0.4; filter: grayscale(1); background-color: #eee !important; }
    .row-checked strong { text-decoration: line-through; }
    .table > tbody > tr > td { text-align: left; vertical-align: middle; }

    .table td .label {
        white-space: normal !important;
        display: inline-block;
        max-width: 100%;
        word-break: break-word;
        margin-bottom: 4px;
        line-height: 1.4;
        text-align: left;
    }
</style>
