<?php
if (!defined('access')) die();
if (!isLoggedIn()) { redirect(1, 'login'); return; }
?>
<header class="card__header card__header--has-filter">
	<h4>Ultimas veces que has muerto</h4>
</header>
<br>

<aside class="widget card widget--sidebar widget-standings">
	<div class="widget__content card__content imagen-kills">
		<div class="table-responsive">
			<table class="table table-hover table-standings killlogs">
				<tbody>
				<?php
				if (!defined('_TBL_KILLSLOGS_') || !defined('_CLMN_KILLSLOGS_NAMEKILLER_') || !defined('_CLMN_KILLSLOGS_NAMEDEAD_') || !defined('_CLMN_KILLSLOGS_MAP_') || !defined('_CLMN_KILLSLOGS_DATE_') || !defined('_CLMN_KILLSLOGS_ACCDEAD_')) {
					echo '<tr><td class="text-center"><div class="alert alert-info" style="margin:10px 0;">Kill logs are not configured for this server mode.</div></td></tr>';
				} else {
					$mu = Connection::Database('MuOnline');
					$Character = new Character();
					try {
						$WhoKill = $mu->query_fetch("SELECT TOP 50 "._CLMN_KILLSLOGS_NAMEKILLER_.","._CLMN_KILLSLOGS_NAMEDEAD_.","._CLMN_KILLSLOGS_MAP_.","._CLMN_KILLSLOGS_DATE_." FROM "._TBL_KILLSLOGS_." WHERE "._CLMN_KILLSLOGS_ACCDEAD_." = ? ORDER BY "._CLMN_KILLSLOGS_DATE_." DESC", array($_SESSION['username']));
					} catch (\Throwable $e) {
						$WhoKill = [];
					}
					if (!is_array($WhoKill) || empty($WhoKill)) {
						echo '<tr><td class="text-center"><div class="alert alert-info" style="margin:10px 0;">No kill logs recorded for your account.</div></td></tr>';
					} else {
						foreach ($WhoKill as $row) {
							$killerName = htmlspecialchars($row[_CLMN_KILLSLOGS_NAMEKILLER_] ?? '', ENT_QUOTES, 'UTF-8');
							$deadName = htmlspecialchars($row[_CLMN_KILLSLOGS_NAMEDEAD_] ?? '', ENT_QUOTES, 'UTF-8');
							$characterDataK = $Character->CharacterData($row[_CLMN_KILLSLOGS_NAMEKILLER_]);
							$characterDataD = $Character->CharacterData($row[_CLMN_KILLSLOGS_NAMEDEAD_]);
							$classK = is_array($characterDataK) ? ($characterDataK[_CLMN_CHR_CLASS_] ?? 0) : 0;
							$classD = is_array($characterDataD) ? ($characterDataD[_CLMN_CHR_CLASS_] ?? 0) : 0;
							$characterIMGK = function_exists('getPlayerClassAvatarTop1') ? getPlayerClassAvatarTop1($classK, true, true, 1) : '';
							$characterIMGD = function_exists('getPlayerClassAvatarTop1') ? getPlayerClassAvatarTop1($classD, true, true, 1) : '';
							$mapName = function_exists('returnMapName') ? returnMapName($row[_CLMN_KILLSLOGS_MAP_] ?? 0) : 'Map ' . ($row[_CLMN_KILLSLOGS_MAP_] ?? 0);
							$time = function_exists('timekills') ? timekills(strtotime($row[_CLMN_KILLSLOGS_DATE_])) : ($row[_CLMN_KILLSLOGS_DATE_] ?? '');
							echo '<tr><td>';
							echo '<img class="mu-usercp-dies-style-001" src="'.__PATH_TEMPLATE_IMG__.'lapid.png" alt="" > ';
							echo '<span class="killer">['.$killerName.']</span> '.$characterIMGK.' mato a tu personaje <span class="dead">['.$deadName.']</span> '.$characterIMGD.' en '.$mapName.' <span class="timekill"> '.$time.' </span>';
							echo '</td></tr>';
						}
					}
				}
				?>
				</tbody>
			</table>
		</div>
	</div>
</aside>
