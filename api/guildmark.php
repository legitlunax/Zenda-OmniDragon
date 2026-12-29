<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

// CONFIG
$cfg['min_size'] = 8;
$cfg['max_size'] = 512;
$cfg['def_size'] = 40;

// Size Option
if(isset($_GET['size'])) {
	if(is_numeric($_GET['size'])) {
		if($_GET['size'] >= $cfg['min_size'] && $_GET['size'] <= $cfg['max_size']) {
			$size = (int)$_GET['size'];
		} else {
			$size = $cfg['def_size'];
		}
	} else {
		$size = $cfg['def_size'];
	}
} else {
	$size = $cfg['def_size'];
}

// Binary Data
$binaryData = isset($_GET['data']) ? (string)$_GET['data'] : (isset($_GET['mark']) ? (string)$_GET['mark'] : "");
if(strlen($binaryData) != 64) {
	$binaryData = bin2hex($binaryData);
}
if(strlen($binaryData) != 64) {
	$binaryData = str_repeat("0", 64);
}

// HTTP Caching & Conditional GET
$etag = '"' . md5($binaryData . ':' . $size) . '"';
if(!headers_sent()) {
	header("Content-type: image/gif");
	header("ETag: " . $etag);
	header("Cache-Control: public, max-age=604800, immutable");
	header("Pragma: public");
}
if(isset($_SERVER['HTTP_IF_NONE_MATCH'])) {
	$ifNoneMatch = trim((string)$_SERVER['HTTP_IF_NONE_MATCH']);
	if($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag || strpos($ifNoneMatch, $etag) !== false) {
		http_response_code(304);
		exit;
	}
}

$hex = $binaryData;

// Palette definitions (MU Online 16-color guild mark palette)
$palette = [
	'0' => [17, 17, 17],    // #111111 (transparent key)
	'1' => [0, 0, 0],       // #000000
	'2' => [128, 128, 128], // #808080
	'3' => [255, 255, 255], // #ffffff
	'4' => [254, 0, 0],     // #fe0000
	'5' => [255, 127, 0],   // #ff7f00
	'6' => [255, 255, 0],   // #ffff00
	'7' => [128, 255, 0],   // #80ff00
	'8' => [0, 255, 1],     // #00ff01
	'9' => [0, 254, 129],   // #00fe81
	'A' => [0, 255, 255],   // #00ffff
	'B' => [0, 128, 255],   // #0080ff
	'C' => [0, 0, 254],     // #0000fe
	'D' => [127, 0, 255],   // #7f00ff
	'E' => [255, 0, 254],   // #ff00fe
	'F' => [255, 0, 128],   // #ff0080
];

// Compatibility wrapper function
function color($mark) {
	$mark = (is_numeric($mark) ? $mark : strtoupper($mark));
	$map = [
		'0' => '#111111', '1' => '#000000', '2' => '#808080', '3' => '#ffffff',
		'4' => '#fe0000', '5' => '#ff7f00', '6' => '#ffff00', '7' => '#80ff00',
		'8' => '#00ff01', '9' => '#00fe81', 'A' => '#00ffff', 'B' => '#0080ff',
		'C' => '#0000fe', 'D' => '#7f00ff', 'E' => '#ff00fe', 'F' => '#ff0080',
	];
	return $map[$mark] ?? '#111111';
}

$img = imagecreate($size, $size);
$allocatedColors = [];
foreach($palette as $key => $rgb) {
	$allocatedColors[$key] = imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
}

$pixelSize = $size / 8;
for($y = 0; $y < 8; $y++) {
	for($x = 0; $x < 8; $x++) {
		$bit = strtoupper(substr($hex, ($y * 8) + $x, 1));
		$color = $allocatedColors[$bit] ?? $allocatedColors['0'];
		$x1 = (int)($x * $pixelSize);
		$y1 = (int)($y * $pixelSize);
		$x2 = (int)(($x + 1) * $pixelSize) - 1;
		$y2 = (int)(($y + 1) * $pixelSize) - 1;
		imagefilledrectangle($img, $x1, $y1, $x2, $y2, $color);
	}
}

$borderColor = imagecolorallocate($img, 0, 0, 0);
imagerectangle($img, 0, 0, $size - 1, $size - 1, $borderColor);

$transColor = imagecolorexact($img, 17, 17, 17);
if($transColor !== -1) {
	imagecolortransparent($img, $transColor);
}

imagegif($img);
imagedestroy($img);
