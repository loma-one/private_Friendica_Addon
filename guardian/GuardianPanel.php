<?php

namespace Friendica\Addon\guardian;

use Friendica\DI;
use Friendica\Model\User;
use Friendica\Core\Renderer;
use Friendica\Content\Pager;

class GuardianPanel
{
	private const SORTABLE = ['display_name', 'register_date', 'spam_score'];
	private const VIEWS    = ['48h', 'spam', 'pending', 'inactive', 'all'];

	private function registerTime(string $registerDate): int
	{
		$time = strtotime($registerDate . ' UTC');
		return ($time === false) ? 0 : $time;
	}

	private function isFreemailer(string $email): bool
	{
		$domain = strtolower(explode('@', $email)[1] ?? '');
		if ($domain === '') {
			return false;
		}

		return (bool) preg_match(
			'/(^|\.)(gmail|googlemail|gmx|web|outlook|hotmail|live|msn|yahoo|icloud|me|mac|proton|protonmail|freenet|yandex|aol)\.[a-z]{2,}$/i',
			$domain
		);
	}

	public function getAuditContent(): string
	{
		$sort_by   = (isset($_GET['sort']) && in_array($_GET['sort'], self::SORTABLE, true)) ? $_GET['sort'] : 'register_date';
		$order     = ($_GET['order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
		$search    = isset($_GET['search']) ? trim($_GET['search']) : '';
		$view_mode = (isset($_GET['view']) && in_array($_GET['view'], self::VIEWS, true)) ? $_GET['view'] : '48h';

		if (function_exists('guardian_gc')) {
			\guardian_gc();
		}

		$entries = \guardian_ip_entries();
		$ipMapping = [];
		foreach ($entries as $nickname => $data) {
			$ipMapping[$nickname] = (string)$data['ip'];
		}

		$ipCounts  = \guardian_ip_counts();
		$asnCounts = \guardian_asn_counts($ipCounts);
		$dcAsns    = \guardian_dc_asns();

		$hourAgo = time() - 3600;
		$registrationsLastHour = 0;
		foreach ($entries as $entry) {
			if ($entry['time'] >= $hourAgo) {
				$registrationsLastHour++;
			}
		}
		$wave_alert = ($registrationsLastHour >= 10)
			? 'Anmelde-Welle: ' . $registrationsLastHour . ' Registrierungen in der letzten Stunde!'
			: '';

		$decisions = [];
		$storedDecisions = DI::config()->get('guardian_decisions');
		if (is_array($storedDecisions)) {
			foreach ($storedDecisions as $nickname => $json) {
				$decision = json_decode((string)$json, true);
				if (is_array($decision)) {
					$decisions[(string)$nickname] = $decision;
				}
			}
		}

		$users = User::getList(0, 2000, 'all');
		if (!is_array($users)) {
			$users = [];
		}

		$all_names = array_map(function($user) {
			$name = !empty($user['name']) ? $user['name'] : $user['nickname'];
			return strtolower(trim($name));
		}, $users);
		$name_counts = array_count_values($all_names);

		$filteredUsers = [];
		$fortyEightHoursAgo = time() - (48 * 3600);

		foreach ($users as $u) {
			$u['display_name'] = !empty($u['name']) ? $u['name'] : $u['nickname'];
			$u['register_ip'] = $ipMapping[$u['nickname']] ?? 'Unbekannt';
			$u['spam_score'] = 0;
			$u['spam_reasons'] = [];

			$email_lc = strtolower($u['email']);
			$reg_time = $this->registerTime((string)$u['register_date']);

			$asn = 0;
			if ($u['register_ip'] !== 'Unbekannt' && $u['register_ip'] !== 'unknown') {
				$resolved = \guardian_resolve_asn($u['register_ip']);
				$asn = (int)$resolved['asn'];
				$u['register_asn'] = ($asn > 0) ? ('AS' . $asn . ' · ' . $resolved['holder']) : 'Unbekannt';
			} else {
				$u['register_asn'] = 'Unbekannt';
			}

			$emailScore = \guardian_score_email($u['email']);
			$u['spam_score'] += $emailScore['score'];
			$u['spam_reasons'] = array_merge($u['spam_reasons'], $emailScore['reasons']);

			$nickScore = \guardian_score_nickname($u['nickname']);
			$u['spam_score'] += $nickScore['score'];
			$u['spam_reasons'] = array_merge($u['spam_reasons'], $nickScore['reasons']);

			$current_name_lc = strtolower(trim($u['display_name']));
			if (isset($name_counts[$current_name_lc]) && $name_counts[$current_name_lc] > 1) {
				$extra_points = min(80, 10 + ($name_counts[$current_name_lc] * 10));
				$u['spam_score'] += $extra_points;
				$u['spam_reasons'][] = "Dublette: Name " . $name_counts[$current_name_lc] . "x vorhanden";
			}

			$is_freemailer = $this->isFreemailer($u['email']);

			if ($u['spam_score'] > 0 && $u['spam_score'] < 100 && $is_freemailer) {
				$u['spam_score'] += 10;
				$u['spam_reasons'][] = "Korrelation: Freemailer";
			}

			if (!$is_freemailer && strlen($u['nickname']) > 10 && strpos($u['display_name'], ' ') === false) {
				$u['spam_score'] += 30;
				$u['spam_reasons'][] = "Korrelation: Kryptischer Name auf Custom-Domain";
			}

			if ($u['register_ip'] !== 'Unbekannt' && $u['register_ip'] !== 'unknown'
				&& \guardian_check_dnsbl($u['register_ip'])) {
				$u['spam_score'] += 80;
				$u['spam_reasons'][] = "DNSBL: IP auf Blacklist gelistet";
			}

			if ($u['register_ip'] !== 'Unbekannt' && $u['register_ip'] !== 'unknown') {
				$ipCount = $ipCounts[$u['register_ip']] ?? 0;
				if ($ipCount >= 3) {
					$u['spam_score'] += 70;
					$u['spam_reasons'][] = "IP-Cluster: " . $ipCount . " Registrierungen von dieser IP (48 h)";
				} elseif ($ipCount === 2) {
					$u['spam_score'] += 30;
					$u['spam_reasons'][] = "IP-Cluster: 2 Registrierungen von dieser IP (48 h)";
				}

				if ($asn > 0) {
					$asnCount = $asnCounts[$asn] ?? 0;
					if ($asnCount >= 3) {
						$u['spam_score'] += 40;
						$u['spam_reasons'][] = "ASN-Cluster: " . $asnCount . " Registrierungen aus AS" . $asn . " (48 h)";
					}
					if (in_array($asn, $dcAsns, true)) {
						$u['spam_score'] += 40;
						$u['spam_reasons'][] = "Rechenzentrums-ASN: AS" . $asn;
					}
				}
			}

			if (isset($decisions[$u['nickname']]['action']) && $decisions[$u['nickname']]['action'] === 'auto_blocked') {
				$u['spam_reasons'][] = "Auto-Block: bei Registrierung gesperrt (Score " . (int)($decisions[$u['nickname']]['score'] ?? 0) . ")";
			}

			$show = false;
			if (!empty($search)) {
				if (strpos(strtolower($u['display_name']), strtolower($search)) !== false ||
					strpos(strtolower($u['nickname']), strtolower($search)) !== false ||
					strpos(strtolower($u['email']), strtolower($search)) !== false ||
					strpos(strtolower($u['register_ip']), strtolower($search)) !== false ||
					strpos(strtolower($u['register_asn']), strtolower($search)) !== false) {
					$show = true;
				}
			} else {
				switch ($view_mode) {
					case 'spam': if ($u['spam_score'] > 0) $show = true; break;
					case 'pending': if (!empty($u['pending'])) $show = true; break;
					case 'inactive':
						$has_never_logged_in = empty($u['login']) || strpos($u['login'], '0000-00-00') === 0;
						$has_only_initial_login = !$has_never_logged_in && ($this->registerTime($u['login']) <= ($reg_time + 60));
						if ($has_never_logged_in || $has_only_initial_login) {
							$show = true;
						}
						break;
					case 'all': $show = true; break;
					case '48h':
					default: if ($reg_time >= $fortyEightHoursAgo) $show = true; break;
				}
			}

			if ($show) {
				if ((isset($u['account_removed']) && $u['account_removed']) || (isset($u['deleted']) && $u['deleted'])) {
					$u['status_text'] = 'Gelöscht';
					$u['status_class'] = 'default';
				} elseif (!empty($u['pending'])) {
					$u['status_text'] = 'Wartend';
					$u['status_class'] = 'warning';
				} elseif (isset($u['blocked']) && $u['blocked']) {
					$u['status_text'] = 'Gesperrt';
					$u['status_class'] = 'danger';
				} else {
					$u['status_text'] = 'Aktiv';
					$u['status_class'] = 'success';
				}
				$filteredUsers[] = $u;
			}
		}

		usort($filteredUsers, function($a, $b) use ($sort_by, $order, $view_mode) {
			if ($view_mode === '48h' || $view_mode === 'pending' || $view_mode === 'inactive') {
				return $this->registerTime($b['register_date']) <=> $this->registerTime($a['register_date']);
			}
			if (!isset($a[$sort_by], $b[$sort_by])) {
				return 0;
			}
			return ($order === 'asc') ? ($a[$sort_by] <=> $b[$sort_by]) : ($b[$sort_by] <=> $a[$sort_by]);
		});

		$pager = new Pager(DI::l10n(), DI::args()->getQueryString(), 50);

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('guardian.tpl', 'addon/guardian'), [
			'$title'       => 'Guardian Spam Audit',
			'$base_url'    => DI::baseUrl(),
			'$count'       => count($filteredUsers),
			'$users'       => array_slice($filteredUsers, $pager->getStart(), 50),
			'$search_val'  => $search,
			'$view_mode'   => $view_mode,
			'$sort_by'     => $sort_by,
			'$sort_url'    => DI::baseUrl() . '/guardian',
			'$next_order'  => ($order === 'asc' ? 'desc' : 'asc'),
			'$pager'       => $pager->renderFull(count($filteredUsers)),
			'$wave_alert'  => $wave_alert,
			'$hilfe'       => Renderer::replaceMacros(Renderer::getMarkupTemplate('hilfe.tpl', 'addon/guardian'), []),
		]);
	}
}
