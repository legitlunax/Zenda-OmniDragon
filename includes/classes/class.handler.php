<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.2
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class Handler {
	
	private $_disableWebEngineFooterVersion = false;
	private $_disableWebEngineFooterCredits = false;
	
	public function loadPage() {
		global $config,$lang,$custom,$tSettings;
		
		# object instances
		$handler = $this;
		
		# load language
		$language=(string)($config['language_default']??'en');
		if(defined('access')&&access==='index'&&!empty($config['language_switch_active']))$language=backend()->services()->get('localization.visitor')->select($_SESSION,$_COOKIE,$_SERVER,(bool)($config['language_auto_detect']??true),$language,true,__BASE_URL__);
		elseif(!empty($config['language_switch_active'])&&$this->languageExists($_SESSION['language_display']??null))$language=$_SESSION['language_display'];
		$this->_loadLanguagePhrases($this->languageExists($language)?$language:'en');
		
		# access
		if(!defined('access')) throw new Exception('Access forbidden.');
		switch(access) {
			case 'index':
				# check if template exists
				if(!$this->templateExists($config['website_template'])) throw new Exception('The chosen template cannot be loaded ('.$config['website_template'].').');
				// Migrated views consume prepared reads; custom templates retain their existing contract.
				$publicTemplate = strtolower($config['website_template']);
				$templateRoot = defined('__PATH_TEMPLATES__') ? __PATH_TEMPLATES__ . $config['website_template'] . '/' : '';
				$isMigratedTemplate = in_array($publicTemplate, ['default','backup','globalmu'], true)
					|| ($templateRoot !== '' && (is_file($templateRoot . 'inc/site-copy.php') || is_file($templateRoot . 'inc/stylesheets.php')));
				if($isMigratedTemplate) {
					$publicPageContext = \WebEngine\Backend\Support\RequestContext::scope('public.site', 'prepare-shell');
					try {
						$publicShellData = backend()->services()->get('public.shell')->read((string)($_SERVER['REQUEST_URI'] ?? '/'), __BASE_URL__);
						if($publicTemplate !== 'backup') {
							$tickerLeaders = backend()->services()->get('public.ticker')->leaders();
                            $publicContentData = backend()->services()->get('public.content')->read((string)($_SESSION['language_display'] ?? $config['language_default'] ?? 'en'), $publicShellData['is_homepage']);
						if($publicShellData['is_homepage']) {
                            $homeEventData = backend()->services()->get('public.home-events')->read();
                            $homeRankingData = backend()->services()->get('public.home-rankings')->read();
                        }
						}
					} catch(\Throwable $error) {
						\WebEngine\Backend\Support\ErrorHandler::report($error, 'public.site', 'prepare-shell');
						throw $error;
					} finally {
						\WebEngine\Backend\Support\RequestContext::restore($publicPageContext);
					}
				}
				
				# load template
				include(__PATH_TEMPLATES__ . $config['website_template'] . '/index.php');
				
				# show admincp button
				if(isLoggedIn() && canAccessAdminCP($_SESSION['username'])) {
					echo '<a href="'.__PATH_ADMINCP_HOME__.'" class="btn btn-primary admincp-button">AdminCP</a>';
				}
				break;
			case 'api':
				
				break;
			case 'cron':
				
				break;
			case 'admincp':
				
				break;
			case 'install':
				
				break;
			default:
				throw new Exception('Access forbidden.');
		}
	}

	public function loadModule($page = 'news',$subpage = 'home') {
		global $config,$lang,$custom,$mconfig,$tSettings;
		$moduleDiagnosticOperation = 'module';
		$moduleDiagnosticContext = \WebEngine\Backend\Support\RequestContext::scope('website', 'module');
		try {
			$handler = $this;
			$page = $this->cleanRequest($page);
			$subpage = $this->cleanRequest($subpage);

			if(is_numeric($page) && isset($_SERVER['REQUEST_URI'])) {
				$uriPath = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
				$basePath = defined('__BASE_URL__') ? trim((string)parse_url(__BASE_URL__, PHP_URL_PATH), '/') : '';
				if($basePath !== '' && strpos($uriPath, $basePath) === 0) {
					$uriPath = trim(substr($uriPath, strlen($basePath)), '/');
				}
				$segments = array_values(array_filter(explode('/', $uriPath), 'strlen'));
				if(!empty($segments[0])) {
					$recoveredPage = $this->cleanRequest($segments[0]);
					$recoveredSubpage = isset($segments[1]) ? $this->cleanRequest($segments[1]) : '';
					if($recoveredSubpage !== '' && $this->moduleExists($recoveredPage . '/' . $recoveredSubpage)) {
						$page = $recoveredPage;
						$subpage = $recoveredSubpage;
					} elseif($this->moduleExists($recoveredPage)) {
						$page = $recoveredPage;
						$subpage = $recoveredSubpage;
					}
				}
			}
			
			$request = explode("/", is_string($_GET['request'] ?? null) ? $_GET['request'] : '');
			if(is_array($request)) {
				for($i = 0; $i < count($request); $i++) {
					if(check_value($request[$i])) {
						if(check_value($request[$i+1] ?? null)) {
							$_GET[$request[$i]] = strip_tags(trim((string)$request[$i+1]));
						} else {
							$_GET[$request[$i]] = NULL;
						}
					}
					$i++;
				}
			}
			
			if(!check_value($page)) { $page = 'news'; }
			
			if(!check_value($subpage)) {
				if($this->moduleExists($page)) {
					$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
					\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
					@loadModuleConfigs($page);
					include(__PATH_MODULES__ . $page . '.php');
				} else {
					$this->module404();
				}
			} else {
				// HANDLE PAGE AS DIRECTORY (PATH)
				switch($page) {
					case 'news':
						if($this->moduleExists($page)) {
							$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
							\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
							@loadModuleConfigs($page);
							include(__PATH_MODULES__ . $page . '.php');
						} else {
							$this->module404();
						}
					break;
					case 'guides':
						if($this->moduleExists($page)) {
							$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
							\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
							@loadModuleConfigs($page);
							include(__PATH_MODULES__ . $page . '.php');
						} else {
							$this->module404();
						}
					break;
				case 'changelogs':
					if($this->moduleExists($page)) {
						$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
						\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
						@loadModuleConfigs($page);
						include(__PATH_MODULES__ . $page . '.php');
					} else {
						$this->module404();
					}
				break;
				case 'rankings':
				case 'newrankings':
					if($this->moduleExists($page)) {
						$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
						\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
						@loadModuleConfigs($page);
						include(__PATH_MODULES__ . $page . '.php');
					} else {
						$this->module404();
					}
				break;
				default:
						$path = $page.'/'.$subpage;
						if($this->moduleExists($path)) {
							$cnf = $page.'.'.$subpage;
							$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $path);
							\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
							@loadModuleConfigs($cnf);
							include(__PATH_MODULES__ . $path . '.php');
						} elseif(($subpage === 'home' || $subpage === '') && $this->moduleExists($page)) {
							$moduleDiagnosticOperation = 'module.'.str_replace('/', '.', $page);
							\WebEngine\Backend\Support\RequestContext::scope('website', $moduleDiagnosticOperation);
							@loadModuleConfigs($page);
							include(__PATH_MODULES__ . $page . '.php');
						} else {
							$this->module404();
						}
					break;
				}
			}
		} catch(Exception $ex) {
			\WebEngine\Backend\Support\ErrorHandler::report($ex, 'website', $moduleDiagnosticOperation);
			message('error', $ex->getMessage());
		} catch(\Throwable $error) {
			\WebEngine\Backend\Support\ErrorHandler::report($error, 'website', $moduleDiagnosticOperation);
			throw $error;
		} finally {
			\WebEngine\Backend\Support\RequestContext::restore($moduleDiagnosticContext);
		}
	}
	
	private function moduleExists($page) {
		if(!is_string($page) || !preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)?$~D', $page)) return false;
		if(function_exists('backend') && !backend()->legacyEnabled($page)) throw new DomainException('This module is currently disabled.');
		if(file_exists(__PATH_MODULES__ . $page . '.php')) return true;
		return false;
	}
	
	private function usercpmoduleExists($page) {
		if(!is_string($page) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $page)) return false;
		if(file_exists(__PATH_MODULES_USERCP__ . $page . '.php')) return true;
		return false;
	}
	
	private function templateExists($template) {
		if(!is_string($template) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $template)) return false;
		if(file_exists(__PATH_TEMPLATES__ . $template . '/index.php')) return true;
		return false;
	}
	
	private function languageExists($language) {
		if(!is_string($language) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $language)) return false;
		if(file_exists(__PATH_LANGUAGES__ . $language . '/language.php')) return true;
		return false;
	}
	
	private function admincpmoduleExists($page) {
		if(!is_string($page) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $page)) return false;
		if(file_exists(__PATH_ADMINCP_MODULES__ . $page . '.php')) return true;
		return false;
	}
	
	public function webenginePowered() {
		if($this->_disableWebEngineFooterCredits) return;
		
		echo '<a href="https://webenginecms.org/" target="_blank" class="webengine-powered">';
			echo 'Powered by WebEngine';
			if(!$this->_disableWebEngineFooterVersion) echo ' ' . __WEBENGINE_VERSION__;
		echo '</a>';
	}
	
	public function loadAdminCPModule($module='home') {
		global $config,$lang,$custom,$handler,$mconfig,$gconfig,$webengine;
		if(!defined('access')||access!=='admincp') throw new \DomainException('Administration access required.');
		$module=(is_string($module)&&$module!==''?$module:'home');
		if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),$module,$_SERVER['REQUEST_METHOD']??'GET')) {
			http_response_code(403);message('error','Your administrator role cannot access this page.');return;
		}
		if(!\WebEngine\Backend\Security\AdminElevation::valid($_SESSION)) {
			http_response_code(403);message('error','Confirm your password to continue in AdminCP.');return;
		}
		
		$dB = Connection::Database('MuOnline');
		$dB2 = Connection::Database('Me_MuOnline');
		$dB3 = Connection::Database('ZendaWeb');
		$common = new common();
		
		if($this->admincpmoduleExists($module)) {
			$moduleDiagnosticOperation = 'module.'.$module;
			$moduleDiagnosticContext = \WebEngine\Backend\Support\RequestContext::scope('admin', $moduleDiagnosticOperation);
			try{include(__PATH_ADMINCP_MODULES__.$module.'.php');}
			catch(\Throwable $error){
				$reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'admin',$moduleDiagnosticOperation);
				http_response_code(500);message('error','The administration page could not be loaded. Reference: '.$reference);
			} finally {
				\WebEngine\Backend\Support\RequestContext::restore($moduleDiagnosticContext);
			}
		} else {
			message('error','INVALID MODULE');
		}
	}
	
	public function websiteTitle() {
		$websiteTitle = (check_value(lang('website_title',true)) && lang('website_title',true) != 'ERROR' ? lang('website_title',true) : config('website_title',true));
		echo $websiteTitle;
	}
	
	private function cleanRequest($string) {
		return preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$string);
	}
	
	private function module404() {
		http_response_code(404);
		header('X-Robots-Tag: noindex, follow');
		echo '<section class="page-not-found"><h1>Page not found</h1><p>This page is unavailable.</p><a href="'.htmlspecialchars(__BASE_URL__,ENT_QUOTES,'UTF-8').'">Return to the homepage</a></section>';
	}
	
	public function switchLanguage($language) {
		if(!check_value($language)) return;
		if(!$this->languageExists($language)) return;
		
		# set session variable
		return backend()->services()->get('localization.visitor')->choose($language,$_SESSION,$_SERVER,__BASE_URL__);
	}
	
	private function _loadLanguagePhrases($language='en') {
		global $lang;
		if(!$this->languageExists($language)) throw new RuntimeException('Invalid language selection.');
		require_once dirname(__DIR__).'/backend/src/Localization/Catalog.php';
		$catalog=\WebEngine\Backend\Localization\Catalog::runtime();
		$lang=array_replace($lang??[], $catalog->rawGroup('legacy',$language));$lang['guilds']=$catalog->rawGroup('guilds',$language);
	}
	
	public function checkWebEngineBlacklist() {
		$url = 'http://version.webenginecms.org/1.0/blacklist.php';
		$fields = array(
			'baseurl' => urlencode(__BASE_URL__),
		);
		foreach($fields as $key => $value) {
			$fieldsArray[] = $key . '=' . $value;
		}
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_POST, count($fields));
		curl_setopt($ch, CURLOPT_POSTFIELDS, implode("&", $fieldsArray));
		curl_setopt($ch, CURLOPT_TIMEOUT, 10);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_USERAGENT, 'WebEngine');
		curl_setopt($ch, CURLOPT_HEADER, false);
		$result = curl_exec($ch);
		curl_close($ch);
		if(!$result) return;
		$resultArray = json_decode($result, true);
		if(!is_array($resultArray)) return;
		if(!array_key_exists('blacklisted', $resultArray)) return;
		if($resultArray['blacklisted'] === 1) {
			$webengineConfigurations = webengineConfigs();
			$webengineConfigurations['blacklisted'] = true;
			$newWebEngineConfig = json_encode($webengineConfigurations, JSON_PRETTY_PRINT);
			$cfgFile = fopen(__PATH_CONFIGS__.'webengine.json', 'w');
			if(!$cfgFile) return;
			if(!fwrite($cfgFile, $newWebEngineConfig)) return;
			fclose($cfgFile);
		}
		return;
	}
	
	public function versionApiListener() {
		if(!array_key_exists('HTTP_USER_AGENT', $_SERVER)) return;
		if($_SERVER['HTTP_USER_AGENT'] != "WebEngine") return;
		$this->checkWebEngineBlacklist();
	}
}
