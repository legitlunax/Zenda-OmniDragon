from pathlib import Path
import re
root=Path(__file__).resolve().parents[2]
path=root/'includes/classes/class.newrankings.php'
text=path.read_text(encoding='utf-8')
text=text.replace("' . SiteBranding::name() . '", '{server}')
text=text.replace("return isset($copy[$lang][$key]) ? $copy[$lang][$key] : $key;", "$text = isset($copy[$lang][$key]) ? $copy[$lang][$key] : $key;\n\t\treturn strpos($text, '{server}') === false ? $text : str_replace('{server}', SiteBranding::name(), $text);")
path.write_text(text,encoding='utf-8',newline='\n')
path=root/'modules/info.php'
text=path.read_text(encoding='utf-8')
text=text.replace(' · 97d + 99i', "<?php if (config('server_info_season', true)): ?> · <?php echo $esc(config('server_info_season', true)); ?><?php endif; ?>")
text=text.replace('<strong>100<em>x</em></strong><b>EXP · 30% DROP</b>', "<strong><?php echo $esc(config('server_info_exp', true) ?: '—'); ?></strong><b>EXP · <?php echo $esc(config('server_info_drop', true) ?: '—'); ?> DROP</b>")
text=text.replace('<strong>97d + 99i</strong>', "<strong><?php echo $esc(config('server_info_season', true) ?: '—'); ?></strong>")
text=text.replace('<strong>100x</strong>', "<strong><?php echo $esc(config('server_info_exp', true) ?: '—'); ?></strong>")
text=text.replace('<strong>30%</strong>', "<strong><?php echo $esc(config('server_info_drop', true) ?: '—'); ?></strong>")
path.write_text(text,encoding='utf-8',newline='\n')
