<?php

/**
 * Description of scan_ip
 *
 * @author Ynats
 */

require_once __DIR__ . "/../../../../plugins/scan_ip/core/class/scan_ip.require_once.php";

class scan_ip_widget_normal extends eqLogic {
    
    public static function cmdRefreshWidgetNormal($_eqlogic, $_mapping = NULL){
        // 1. Récupération des données de l'appareil
        $device = scan_ip_json::searchByMac($_eqlogic->getConfiguration("mac_id"), $_mapping);
        $offline_time = $_eqlogic->getConfiguration("offline_time", scan_ip::$_defaut_offline_time);
        $isOnline = (!empty($device["time"]) && scan_ip_tools::isOffline($offline_time, $device["time"]) == 0);

        // 2. Récupération groupée
        $cmds = $_eqlogic->getCmd();
        $cmdCache = [];
        foreach($cmds as $c) {
            $cmdCache[$c->getLogicalId()] = $c;
        }

        // 3. Mise à jour des commandes
        $hasChangedStatus = false;
        if ($isOnline){
	        $_eqlogic->setStatus(array('lastCommunication' => date('Y-m-d H:i:s'), 'timeout' => 0));
            if (isset($cmdCache['on_line']) && $cmdCache['on_line']->execCmd() != 1) {
                $cmdCache['on_line']->event(1);
                $hasChangedStatus = true; // L'appareil vient d'apparaître
            }
            if (isset($cmdCache['ip_v4']) && $cmdCache['ip_v4']->execCmd() != $device["ip_v4"]) {
                $cmdCache['ip_v4']->event($device["ip_v4"]);
            }
            // Dernière IP connue : initialisée avec l'IP actuelle si elle est encore vide
            if (isset($cmdCache['last_ip_v4']) && $cmdCache['last_ip_v4']->execCmd() == "" && !empty($device["ip_v4"])) {
                $cmdCache['last_ip_v4']->event($device["ip_v4"]);
            }
        } else {
            if (isset($cmdCache['on_line']) && $cmdCache['on_line']->execCmd() != 0) {
                $cmdCache['on_line']->event(0);
            }
            if (isset($cmdCache['ip_v4']) && $cmdCache['ip_v4']->execCmd() != "") {
                $cmdCache['ip_v4']->event(NULL);
            }
            // Hors ligne : on conserve la dernière IP connue de l'appareil
            if (isset($cmdCache['last_ip_v4']) && !empty($device["ip_v4"]) && $cmdCache['last_ip_v4']->execCmd() != $device["ip_v4"]) {
                $cmdCache['last_ip_v4']->event($device["ip_v4"]);
            }
        }

        // Adresse MAC de l'appareil (affichée sous le nom dans le widget)
        if (isset($cmdCache['mac']) && !empty($device["mac"]) && $cmdCache['mac']->execCmd() != $device["mac"]) {
            $cmdCache['mac']->event($device["mac"]);
        }

        // 4. Gestion des dates uniquement si l'appareil est Online et que la date de dernière communication est disponible
        if ($isOnline && !empty($device["time"])) {
            $oldIp = $_eqlogic->getConfiguration('last_ip_v4');

            // CONDITION : On ne met à jour la date que si :
            // - L'appareil vient de passer Online ($hasChangedStatus)
            // - OU l'IP a changé ($oldIp != $device["ip_v4"])
            if ($hasChangedStatus || $oldIp != $device["ip_v4"]) {
                if (isset($cmdCache['update_time'])) {
                    $cmdCache['update_time']->event($device["time"]);
                }
                $newDate = date("d/m/Y H:i:s", $device["time"]);
                if (isset($cmdCache['update_date'])) {
                    $cmdCache['update_date']->event($newDate);
                }
            }
        }

        // 5. Gestion des Bridges et de la Config uniquement si l'ip ou les associations ont changé,
        // pour éviter les traitements inutiles (une association ajoutée reçoit l'ip actuelle sans attendre qu'elle change)
        $oldIp = $_eqlogic->getConfiguration('last_ip_v4');
        $associations = scan_ip_bridges::bridges_associationsSignature($_eqlogic);
        if (!empty($device["ip_v4"]) && ($oldIp != $device["ip_v4"] || $_eqlogic->getConfiguration('bridges_applied') !== $associations)) {
            $_eqlogic->setConfiguration('last_ip_v4', $device["ip_v4"]);
            $_eqlogic->setConfiguration('bridges_applied', $associations);
            $_eqlogic->save(true);
            scan_ip_bridges::majElementsAssocies($_eqlogic, $device);
        }
    }

    public static function setCmdWidgetNormal($_scanIp){
        
        $info = $_scanIp->getCmd(null, 'ip_v4');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('IpV4', __FILE__));
        }
        $info->setLogicalId('ip_v4');
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(0);
        $info->setIsVisible(0);
        $info->setType('info');
        $info->setSubType('string');
        $info->save();
        
        $info = $_scanIp->getCmd(null, 'mac');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('mac', __FILE__));
        }
        $info->setLogicalId('mac');
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(0);
        $info->setIsVisible(0);
        $info->setType('info');
        $info->setSubType('string');
        $info->save();

        $info = $_scanIp->getCmd(null, 'last_ip_v4');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('Last IpV4', __FILE__));
        }
        $info->setLogicalId('last_ip_v4');
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(0);
        $info->setIsVisible(0);
        $info->setType('info');
        $info->setSubType('string');
        $info->save();

        $info = $_scanIp->getCmd(null, 'update_time');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('Last Time', __FILE__));
        }
        $info->setLogicalId('update_time');
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(0);
        $info->setIsVisible(0);
        $info->setType('info');
        $info->setSubType('numeric');
        $info->save();

        $info = $_scanIp->getCmd(null, 'update_date');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('Last Date', __FILE__));
        }
        $info->setLogicalId('update_date');
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(0);
        $info->setIsVisible(0);
        $info->setType('info');
        $info->setSubType('string');
        $info->save();


        $info = $_scanIp->getCmd(null, 'on_line');
        if (!is_object($info)) {
            $info = new scan_ipCmd();
            $info->setName(__('Online', __FILE__));
        }
        $info->setEqLogic_id($_scanIp->getId());
        $info->setIsHistorized(1);
        $info->setLogicalId('on_line');
        $info->setType('info');
        $info->setSubType('binary');
        $info->save();

        $wol = $_scanIp->getCmd(null, 'wol');
        if($_scanIp->getConfiguration("enable_wol") == 1){ 
            if (!is_object($wol)) {
                $wol = new scan_ipCmd();
                $wol->setName(__('WoL', __FILE__));
            }
            $wol->setEqLogic_id($_scanIp->getId());
            $wol->setLogicalId('wol');
            $wol->setType('action');
            $wol->setSubType('other');
            $wol->save();
        } else {
            if (is_object($wol)) {
                $wol->remove();
            } 
        }  
        
    }

    public static function createSimpleWidget($scan_ip, $_replace) {

        log::add('scan_ip', 'debug', 'createSimpleWidget :.  Lancement');

        $replace = $_replace;

        $replace["#label_last_ip#"] = __('Dernier ip v4', __FILE__);
        $replace["#label_last_sync#"] = __('Dernière synchro', __FILE__);

        $replace["#ip_v4#"] = scan_ip_cmd::getCommande('ip_v4', $scan_ip);
        if($replace["#ip_v4#"] == "" OR $replace["#ip_v4#"] == 0){ $replace["#ip_v4#"] = "..."; $replace["#etat_cycle#"] = "red"; }
        else { $replace["#etat_cycle#"] = "#50aa50"; }

        if(!empty(scan_ip_cmd::getCommande('last_ip_v4', $scan_ip))){ $replace["#last_ip_v4#"] = scan_ip_cmd::getCommande('last_ip_v4', $scan_ip); } 
        else { $replace["#last_ip_v4#"] = "..."; }

        if(!empty(scan_ip_cmd::getCommande('update_date', $scan_ip))){ $replace["#update_date#"] = scan_ip_cmd::getCommande('update_date', $scan_ip); } 
        else { $replace["#update_date#"] = "..."; }

        if(!empty(scan_ip_cmd::getCommande('mac', $scan_ip))){ $replace["#mac#"] = scan_ip_cmd::getCommande('mac', $scan_ip); }
        else { $replace["#mac#"] = "..."; }

//        if($replace["#ip_v4#"] == "..."){ $replace["#etat_cycle#"] = "red"; } 
//        else{ $replace["#etat_cycle#"] = "#50aa50"; } 

        if($replace["#last_ip_v4#"] != $replace["#ip_v4#"] AND $replace["#ip_v4#"] != "..."){ $replace["#etat_last_ip#"] = ' color:orange;'; } 
        else { $replace["#etat_last_ip#"] = ''; }

        $wol = $scan_ip->getCmd(null,'wol');
        $replace['#cmdWol#'] = (is_object($wol)) ? $wol->getId() : '';

        if($scan_ip->getConfiguration("enable_wol") == 0){ $replace['#enableWol#'] = "display:none;"; }
        else { $replace['#enableWol#'] = ""; }

        return $replace;
    }

}
