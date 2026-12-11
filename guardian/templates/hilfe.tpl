<div class="panel-body" style="margin-top: 30px; border-top: 2px solid #eee; background-color: var(--nav-bg); padding: 20px;">
    <h1><i class="ri-shield-line"></i> Guardian Schutz-System</h1>

    <div class="row">
    <div class="col-md-6">
        <h5><i class="ri-bar-chart-line"></i> Analyse-Logik (Scoring)</h5>
        <ul class="list-group" style="margin-bottom: 0;">
            <li class="list-group-item">
                <strong><span class="badge alert-danger">+100</span> System-Blockliste:</strong>
                Exakte Übereinstimmung mit der globalen E-Mail-Sperrliste.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-danger">+80</span> DNSBL-Reputation:</strong>
                Die Registrierungs-IP ist auf bekannten Blacklists (z. B. Spamhaus, SpamCop) gelistet. Resolver-Fehlercodes (127.255.255.x) werden korrekt als "nicht gelistet" gewertet.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-danger">+70</span> IP-Cluster:</strong>
                3 oder mehr Registrierungen von derselben IP-Adresse innerhalb von 48 Stunden (2 Registrierungen: +30).
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-danger">+60</span> Spam-TLD:</strong>
                Verwendung von riskanten Endungen wie <code>.top, .xyz, .bid, .monster, .pw</code>.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-warning">+40</span> ASN-Cluster:</strong>
                3 oder mehr Registrierungen aus derselben AS-Nummer (Provider) innerhalb von 48 Stunden.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-warning">+40</span> Rechenzentrums-ASN:</strong>
                Die Registrierungs-IP gehört einem bekannten Rechenzentrums-/VPN-Provider (OVH, Hetzner, DigitalOcean, Vultr u. a.). Liste per Config <code>guardian.dc_asns</code> anpassbar.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-warning">+40</span> Zufalls-Check:</strong>
                Nicknames ab 12 Zeichen, die zu 80 % aus lauter unterschiedlichen Zeichen ohne Wiederholungen bestehen (typisch für Bot-Generatoren).
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-warning">+20 bis +80</span> Namens-Dubletten:</strong>
                Identifiziert koordinierte Wellen. Punkte steigen mit der Anzahl identischer Anzeigenamen.
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-warning">+30</span> Zahlenfolge:</strong>
                4 oder mehr aufeinanderfolgende Ziffern im Nickname (typisch für Bot-Generatoren).
            </li>
            <li class="list-group-item">
                <strong><span class="badge alert-info">+10</span> Korrelation:</strong>
                Zusatzpunkt bei Freemailern, falls bereits andere Merkmale auf Spam hindeuten.
            </li>
        </ul>
    </div>

    <div class="col-md-6">
        <h5><i class="ri-filter-line"></i> Ansichts-Modi & Live-Suche</h5>
        <p>Das Panel durchsucht die letzten 2000 Registrierungen:</p>
        <ul>
            <li><strong>Letzte 48 Stunden:</strong> Fokus auf aktuelle Aktivitäten (standardmäßig nach Datum sortiert).</li>
            <li><strong>Spam-Verdacht:</strong> Zeigt nur Accounts mit Score &gt; 0. Ideal für die schnelle Moderation.</li>
            <li><strong>Nur ausstehende:</strong> Listet Accounts, die noch manuell bestätigt werden müssen.</li>
            <li><strong>Inaktiv:</strong> Accounts, die sich nie oder nur initial (nur Registrierungszeitpunkt, kein echter Login) angemeldet haben.</li>
            <li><strong>Alle Accounts:</strong> Vollständige Durchsicht der geladenen Daten.</li>
        </ul>
        <p><small class="text-muted">Die Live-Suche filtert die Tabelle in Echtzeit nach Namen, E-Mails, IP-Adressen oder AS-Nummern/Providern.</small></p>

        <h5><i class="ri-checkbox-multiple-line"></i> Aktionen</h5>
        <p>Accounts per Checkbox markieren, dann <strong>Sperren</strong>, <strong>Entsperren</strong> oder <strong>Löschen</strong>. Löschen erfordert zusätzlich das Wort <code>LOESCHEN</code> im Bestätigungsfeld. Guardian löscht niemals automatisch.</p>

        <h5><i class="ri-settings-line"></i> Auto-Block (optional, standardmäßig AUS)</h5>
        <p>Über <code>guardian.autoblock</code> (true/false) und <code>guardian.autoblock_threshold</code> (Standard 250) können Accounts bereits bei der Registrierung automatisch gesperrt werden, wenn der Registrierungs-Score die Schwelle erreicht. Gesperrte Accounts bleiben revidierbar (Entsperren); automatisches Löschen gibt es nicht.</p>
    </div>
</div>

<hr>

<div class="alert alert-info">
    <i class="ri-lightbulb-line"></i> <strong>Workflow-Tipp:</strong> Nutze die Checkboxen, um Accounts zu markieren. Die Markierung wird im Browser gespeichert (localStorage) und die Auswahl zugleich für Bulk-Aktionen (Sperren/Löschen) verwendet.
</div>

<div class="panel-footer" style="background: none; border: none; padding: 0; margin-top: 10px;">
    <small class="text-muted"><em>Hinweis: Registrierungs-IPs werden aus Datenschutzgründen temporär erfasst und nach 7 Tagen automatisch gelöscht (Wartungslauf über den Cron-Hook, zusätzlich bei jedem Panel-Aufruf). DNSBL- und AS-Nummern-Lookups (Team Cymru DNS) werden ebenfalls nur 7 Tage gespeichert. Das Entscheidungs-Log (Registrierungs-Score, Auto-Block, Aktionen) wird nach 90 Tagen gelöscht. Ein hoher Score ist ein starkes Indiz, aber kein automatischer Löschgrund.</em></small>
</div>
