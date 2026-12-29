<?php
/** Compatibility route: all character marketplace operations live in Character Market. */
if(!defined('access'))exit;
header('Location: '.__BASE_URL__.'character-market/',true,303);exit;
