<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/* * ***************************Includes********************************* */

require_once __DIR__ . "/../../../../core/php/core.inc.php";
require_once __DIR__ . "/../../../../plugins/scan_ip/core/class/scan_ip.require_once.php";

class scan_ip extends eqLogic {
    
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# START | VARIABLES
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
    
    public static $_widgetPossibility = array('custom' => true);
    public static $_folderJson = __DIR__ . "/../../../../plugins/scan_ip/data/json/";
    public static $_jsonMapping = __DIR__ . "/../../../../plugins/scan_ip/data/json/mapping";
    public static $_jsonEquipement = __DIR__ . "/../../../../plugins/scan_ip/data/json/equipements";
    public static $_jsonCommentairesEquipement = __DIR__ . "/../../../../plugins/scan_ip/data/json/commentMac";
    
    public static $_pngIconMac = "./plugins/scan_ip/data/png/scan_ip_icon_mac.png";
    public static $_pngIconWidget = "./plugins/scan_ip/data/png/scan_ip_icon_widget.png";
    
    public static $_bash_oui = "sudo get-oui -u http://standards-oui.ieee.org/oui.txt -f " . __DIR__ . "/../../../../plugins/scan_ip/resources/oui.txt";
    public static $_file_oui =  __DIR__ . "/../../../../plugins/scan_ip/resources/oui.txt";
    public static $_bash_iab = "sudo get-iab -u http://standards-oui.ieee.org/iab/iab.txt -f " . __DIR__ . "/../../../../plugins/scan_ip/resources/iab.txt";
    public static $_file_iab =  __DIR__ . "/../../../../plugins/scan_ip/resources/iab.txt";
    public static $_file_lock =  __DIR__ . "/../../../../plugins/scan_ip/resources/lock";
    public static $_defaut_cron_pass = 1;
    public static $_defaut_offline_time = 4;
    public static $_defaut_alerte_new_equipement = 10;
    
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# END | VARIABLES
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
//
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# START | CONFIGURATON
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
    
    public static function getConfigMode() {
        return config::byKey('mode_plugin', 'scan_ip', "normal");
    }
    
    public function postInsert() {
        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
        log::add('scan_ip', 'debug', 'postInsert :. ' . __('Lancement', __FILE__));
        
        $this->setConfiguration("offline_time", self::$_defaut_offline_time);
        $this->save();
    }
    
    public static function postConfig_widget_network() { 
        
        $eqLogic = scan_ip_widget_network::getWidgetNetwork();
        
        if(config::byKey('widget_network', 'scan_ip', '1') == 1) {
            $eqLogic->setIsVisible(1);
            $eqLogic->setIsEnable(1);
        } else {
            $eqLogic->setIsVisible(0);
            $eqLogic->setIsEnable(0);
        }
        
        $eqLogic->save();        
    }
    
    public static function postConfig_widget_new_equipement() { 
        
        $eqLogic = scan_ip_widget_alerte::getWidgetAlerteNewEquipement();
        
        if(config::byKey('widget_new_equipement', 'scan_ip', '1') == 1) {
            $eqLogic->setIsVisible(1);
            $eqLogic->setIsEnable(1);
        } else {
            $eqLogic->setIsVisible(0);
            $eqLogic->setIsEnable(0);
        }
        
        $eqLogic->save();        
    }

////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# END | CONFIGURATON
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////    
//
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# START | CONFIGURATON
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
    
    public function postUpdate() {
        
        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
        log::add('scan_ip', 'debug', 'postUpdate :. '. __('Mise à jour de', __FILE__) .' : ' . $this->getId());
        
        switch (scan_ip_widgets::getWidgetType($this)) {
            
            case "normal":
                scan_ip_widget_normal::setCmdWidgetNormal($this);
                break;
            
            case "network":
                scan_ip_widget_network::setCmdWidgetNetwork($this);
                break;
            
            case "new_equipement":
                scan_ip_widget_alerte::setCmdAlerteNewEquipement($this);
                break;
        }
             
        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
    }
    
    public function preSave() {
        // Un élément ne peut être associé qu'à un seul équipement, et une seule fois :
        // les doublons sont vidés (la première occurrence est gardée)
        $seen = array();
        for ($index = 1; $index <= scan_ip_bridges::$_defaut_bridges_by_equipement; $index++) {
            $value = $this->getConfiguration("plug_element_plugin_" . $index);
            if ($value == "") {
                continue;
            }
            if (isset($seen[$value])) {
                log::add('scan_ip', 'debug', 'preSave :. ' . sprintf(__('Association "%s" en double retirée', __FILE__), $value));
                $this->setConfiguration("plug_element_plugin_" . $index, "");
                continue;
            }
            $other = scan_ip_bridges::bridges_getAssociatedElsewhere($value, $this->getId());
            if ($other !== NULL) {
                log::add('scan_ip', 'warning', 'preSave :. ' . sprintf(__('Association "%s" retirée de %s : elle est déjà utilisée par %s', __FILE__), $value, $this->getHumanName(), $other->getHumanName()));
                $this->setConfiguration("plug_element_plugin_" . $index, "");
                continue;
            }
            $seen[$value] = TRUE;
        }
    }

    public function postSave() {
        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
        log::add('scan_ip', 'debug', 'postSave :. '. __('Rafraichissement de la commande', __FILE__) .' : ' . $this->getId());
                
        // Mise à jour des données
        scan_ip_cmd::cmdRefresh($this, scan_ip_json::getJson(self::$_jsonMapping));

        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
    }
   
    public function toHtml($_version = 'dashboard') {

        log::add('scan_ip', 'debug', 'toHtml :. ' . __('Lancement', __FILE__));

        $replace = $this->preToHtml($_version); //récupère les informations de notre équipement

        if (!is_array($replace)) {
            return $replace;
        }
        
        $typeWidget = scan_ip_widgets::getWidgetType($this);
        
        if($typeWidget == "network"){
            log::add('scan_ip', 'debug', 'toHtml :. '. __('Création widget Network', __FILE__));
            // Le mapping n'est lu que pour le widget Network (seul à l'utiliser)
            $reseau = scan_ip_json::getJson(scan_ip::$_jsonMapping);
            $replace = scan_ip_widget_network::createNetworkWidget($this, $replace, $reseau);
            log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
            return template_replace($replace, getTemplate('core', 'dashboard', 'scan_ip_network', 'scan_ip')); 
        }elseif($typeWidget == "new_equipement"){
            log::add('scan_ip', 'debug', 'toHtml :. '. __('Création widget Alerte', __FILE__));
            $replace = scan_ip_widget_alerte::createAlerteWidget($this, $replace);
            log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
            return template_replace($replace, getTemplate('core', 'dashboard', 'scan_ip_alerte', 'scan_ip')); 
        } else {
            log::add('scan_ip', 'debug', 'toHtml :. '. __('Création widget Normal', __FILE__));
            $replace = scan_ip_widget_normal::createSimpleWidget($this, $replace);
            log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
            return template_replace($replace, getTemplate('core', 'dashboard', 'scan_ip', 'scan_ip')); 
        }
        
    }

////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# GESTION DU WIDGET
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////    

////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# TACHES CRON
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
    
    // Mise à jour automatique des fichiers constructeurs (oui.txt / iab.txt) selon la périodicité choisie
    public static function cronDaily() {
        $period = config::byKey('vendor_files_auto_update', 'scan_ip', 'monthly'); // mensuelle par défaut
        if ($period != 'weekly' AND $period != 'monthly') {
            return;
        }
        $days = ($period == 'weekly') ? 7 : 30;
        $last = intval(config::byKey('vendor_files_last_update', 'scan_ip', 0));
        if ($last == 0 AND @file_exists(self::$_file_oui)) {
            $last = filemtime(self::$_file_oui);
        }
        // Marge d'une heure pour que l'heure exacte du cron quotidien ne décale pas la mise à jour d'un jour
        if (time() - $last < ($days * 86400) - 3600) {
            return;
        }
        log::add('scan_ip', 'info', 'cronDaily :. ' . __('Mise à jour automatique des fichiers oui.txt et iab.txt', __FILE__));
        scan_ip_tools::updateVendorFiles();
    }
    
    public static function scan() {
  
        $cronConfig = config::byKey('cron_pass', 'scan_ip', 1);

        
        if((date('i') % $cronConfig) == 0) {
            
            if(scan_ip_tools::lockProcess() == TRUE){
                ////////////////////////////////////////////////////////////////////
                log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
                log::add('scan_ip', 'debug', 'CRON :. '. __('LANCEMENT', __FILE__));
                log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
                
                log::add('scan_ip', 'debug', 'cron :. '. __('Configuration Minute', __FILE__) .' : '. $cronConfig);
                 
                scan_ip_scan::syncScanIp();
                scan_ip_tools::unlockProcess();
                
                log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
                log::add('scan_ip', 'debug', 'CRON :. '. __('FIN', __FILE__));
                log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
            } else {
                log::add('scan_ip', 'debug', '!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!');
                log::add('scan_ip', 'debug', '!! cron :. '. __('Annulé parce qu\'il y a déjà un processus en cours', __FILE__));
                log::add('scan_ip', 'debug', '!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!');
            } 
            
        } else {
            log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
            log::add('scan_ip', 'debug', 'cron :. '. __('Annulé :. Configuration Minute', __FILE__) .' : '. $cronConfig);
            log::add('scan_ip', 'debug', '_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_');
        }
        

        
    }
    
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# INSTALL & DEPENDENCY
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
    
    public static function dependancy_info() {
        $error = 0;
        $return = array();
        $return['state'] = 'nok';
        $return['log'] = 'scan_ip_update';
        $return['progress_file'] = jeedom::getTmpFolder('scan_ip') . '/dependance';

        if(scan_ip_shell::dependancy_iproute2()[0] == FALSE AND scan_ip_shell::dependancy_net_tools()[0] == FALSE){
            $error++;
        }
        if(scan_ip_shell::dependancy_arp_scan()[0] == FALSE){
            $error++;
        }
        if(scan_ip_shell::dependancy_etherwake()[0] == FALSE){
            $error++;
        }
        if(scan_ip_shell::dependancy_wakeonlan()[0] == FALSE){
            $error++;
        }
        if($error == 0){
            $return['state'] = 'ok';
        }
        return $return;
    }

    public static function dependancy_install() {
        log::remove(__CLASS__ . '_update');
        return array('script' => dirname(__FILE__) . '/../../resources/install_#stype#.sh ' . jeedom::getTmpFolder('scan_ip') . '/dependance', 'log' => log::getPathToLog(__CLASS__ . '_update'));
    }
    
    
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
# INSTALL & DEPENDENCY
//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
  
    
}

class scan_ipCmd extends cmd {

    public function execute($_options = array()) {
        log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
        log::add('scan_ip', 'debug', 'execute :. '. __('Lancement', __FILE__));
        
        $eqlogic = $this->getEqLogic();
        $mapping = scan_ip_json::getJson(scan_ip::$_jsonMapping);
        
        switch ($this->getLogicalId()) { //vérifie le logicalid de la commande 			
            case 'refresh': // LogicalId de la commande rafraîchir que l’on a créé dans la méthode Postsave 
                log::add('scan_ip', 'debug', 'execute :. '. __('Lancement de la commande refresh', __FILE__) .' : #ID#' . $eqlogic->getId());
                scan_ip_cmd::cmdRefresh($eqlogic, $mapping);
                log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
                break;
            case 'wol': 
                log::add('scan_ip', 'debug', 'execute :. '. __('Lancement de la commande wol', __FILE__) .' : #ID#' . $eqlogic->getId());
                scan_ip_shell::wakeOnLanByCmd(scan_ip_json::getMac($eqlogic->getConfiguration("mac_id"))); 
                log::add('scan_ip', 'debug', '---------------------------------------------------------------------------------------');
                break;
        }
    }
    
   
    /*     * **********************Getteur Setteur*************************** */
}
