<?php
/*
 *  Project : my.ri.net.ua
 *  File    : Icons.php
 *  Path    : config/Icons.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 20 Sep 2025 10:51:34
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace config;

/**
 * SRC для иконок
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class Icons {


    const STYLE               = "position:relative; top:2px; padding:0px; padding-right:0px; padding-left:0px;";
    const STYLE_MID           = "vertical-align: middle;";

    const ICON_SIZE           = 18; // размер иконок
    const ICON_WIDTH_DEF      = self::ICON_SIZE;
    const ICON_HEIGHT_DEF     = self::ICON_SIZE;

    const SRC_EDIT            = '/img/icon_edit.svg';
    const SRC_EDIT_REC        = '/img/icon_edit_record.svg';
    const SRC_CLONE           = '/img/btn_clone.svg';
    const SRC_PAUSE           = '/img/btn_pause.svg';
    const SRC_PAUSE_GRAY      = '/img/btn_pause_gray.svg';
    const SRC_UNPAUSE         = '/img/btn_pause_play.svg';
    const SRC_UNPAUSE_FORCE   = '/img/btn_unpause_force.svg';
    const SRC_DELETE          = '/img/btn_delete.svg';



    const SRC_GUH_REPORT      = '/img/icon_buh_report.svg';
    const SRC_PLUS            = '/img/icon_plus.svg';
    const SRC_WARN            = '/img/icon_warning.svg';
    const SRC_INFO            = '/img/icon_info.svg';
    const SRC_SAVE            = '/img/icon_save.png';
    const SRC_ERROR           = '/img/icon_error.svg';
    const SRC_OK              = '/img/green_circle_button.svg';
    const SRC_OK_ONLY_1       = '/img/ok_only_1.svg';
    const SRC_GRAY            = '/img/gray_circle_button.svg';
    const SRC_RED             = '/img/icon_error.svg';

    const SRC_DEF_ON          = '/img/green_circle_button.svg';
    const SRC_DEF_OFF         = '/img/gray_circle_button.svg';

    const SRC_PA_ACT          = '/img/icon_btn_pa_green.svg';
    const SRC_PA_OFF          = '/img/icon_btn_pa_gray.svg';
    const SRC_PA_EDIT         = '/img/icon_pa_edit.svg';

    const SRC_A_ACT           = '/img/icon_btn_abon_green.svg';
    const SRC_A_OFF           = '/img/icon_btn_abon_gray.svg';
    const SRC_ABON            = '/img/icon_abon.svg';

    const SRC_ABON_0          = '/img/icon_valid_id_0.svg';
    const SRC_ABON_NA         = '/img/icon_valid_id_na_gray.svg';
    const SRC_ABON_NA_RED     = '/img/icon_valid_id_na_red.svg';
    const SRC_SW              = '/img/icon_sw_01.svg';
    const SRC_ABON_OK         = '/img/icon_abon_ok.svg';
    const SRC_ABON_OFF        = '/img/icon_abon_off.svg';
    const SRC_ABON_LONG       = '/img/icon_abon_long_paused.svg';
    const SRC_ABON_PAUSED     = '/img/icon_abon_paused.svg';
    const SRC_ABON_WARN       = '/img/icon_abon_warn.svg';
    const SRC_ABON_WARN2      = '/img/icon_abon_warn2.svg';
    const SRC_ABON_ERROR      = '/img/icon_abon_error.svg';

    const SRC_LEASES_ACT      = '/img/icon_dhcp_ok.svg';
    const SRC_LEASES_OFF      = '/img/icon_dhcp_gray.svg';

    const SRC_DHCP_GRAY       = '/img/icon_dhcp_gray.svg';
    const SRC_DHCP_ERROR      = '/img/icon_dhcp_error.svg';
    const SRC_DHCP_WARN       = '/img/icon_dhcp_warn.svg';
    const SRC_DHCP_OK         = '/img/icon_dhcp_ok.svg';

    const SRC_NAT_ACT         = '/img/icon_btn_nat_green.svg';
    const SRC_NAT_OFF         = '/img/icon_btn_nat_gray.svg';
    const SRC_SW_ACT          = '/img/icon_valid_id_sw.svg';
    const SRC_SW_OFF          = '/img/icon_valid_id_sw_off.svg';
    const SRC_ARP_ACT         = '/img/icon_btn_arp_green.svg';
    const SRC_ARP_OFF         = '/img/icon_btn_arp_gray.svg';
    const SRC_GW_ACT          = '/img/icon_btn_gw_green.svg';
    const SRC_GW_OFF          = '/img/icon_btn_gw_gray.svg';

    const SRC_MIK_CMD_CLEAR   = '/img/mik_icon_clear_cmd.png';
    const SRC_MIK_CMD_DELETE  = '/img/mik_icon_delete.png';
    const SRC_MIK_CMD_DISABLE = '/img/mik_icon_disable.png';
    const SRC_MIK_CMD_ENABLE  = '/img/mik_icon_enable.png';
    const SRC_MIK_CMD_FLOOD   = '/img/mik_icon_flood.png';
    const SRC_MIK_CMD_FLOOD_GRAY = '/img/mik_icon_flood_gray.png';
    
    const SRC_ICON_HTTP       = '/img/icon_http_64.png';
    const SRC_ICON_SMS        = '/img/icon_sms.svg';
    const SRC_ICON_MAIL       = '/img/icon_mail.svg';
    const SRC_ICON_EMAIL2     = '/img/icon_email_0.svg';
    const SRC_ICON_EMAIL      = '/img/icon_email.svg';
    const SRC_ICON_EMAIL_OFF  = '/img/icon_email_gray.svg';
    const SRC_ICON_PHONE      = '/img/icon_phone.svg';
    const SRC_ICON_UAH        = '/img/icon_uah.svg';
    const SRC_ICON_UAH_OK     = '/img/icon_uah_ok.svg';
    const SRC_ICON_UAH_QUERY  = '/img/icon_uah_query.svg';
    const SRC_ICON_UAH2PAY    = '/img/icon_uah2pay.svg';
    const SRC_FAXIMILE        = '/img/ar_shtamp_podpis.jpg';

    const SRC_ICON_INV_ACT_SHTAMP   = '/img/inv_act_shtamp.svg';
    const SRC_ICON_INV_ACT          = '/img/inv_act.svg';
    const SRC_ICON_INV_SHTAMP       = '/img/inv_shtamp.svg';
    const SRC_ICON_INV              = '/img/inv.svg';
    const SRC_ICON_ACT_SHTAMP       = '/img/icon_akt_shtamp.svg';
    const SRC_ICON_ACT              = '/img/icon_akt.svg';
    const SRC_ICON_PRINT            = '/img/icon_print.png';
    const SRC_ICON_PDF              = '/img/icon_pdf.svg';
    
    const SRC_ICON_IP_1_GRAY       = '/img/icon_ip_1_gray.svg';
    const SRC_ICON_IP_1_GREEN      = '/img/icon_ip_1_green.svg';
    const SRC_ICON_IP_1_RED        = '/img/icon_ip_1_red.svg';
    
    const SRC_ICON_FILER      = '/img/icon_filter.svg';
    const SRC_ICON_MAPS       = '/img/google-maps_064.png';
    const SRC_ICON_CLIPBOARD  = '/img/icon_copy_clipboard.svg';

    const SRC_MIK_BTN_CLEAR   = '/img/mik_icon_clear_cmd.png';
    const SRC_MIK_LOGO16      = '/img/mikrotik_logo_16.png';
    const SRC_MIK_LOGO16_GRAY = '/img/mikrotik_logo_16_gray.png';
    const SRC_ICON_MIK_BLUE   = '/img/icon_mik_blue.svg';
    const SRC_ICON_MIK_GRAY   = '/img/icon_mik_gray.svg';
    const SRC_TP_EDIT         = '/img/icon_tp_edit.png';

    const SRC_USER_CARD       = '/img/user_card_black_128.png';
    const SRC_USER_EDIT       = '/img/user_edit_black_128.png';

    const SRC_ICON_TRASH      = '/img/icon_trash.svg';
    const SRC_ICON_EDIT       = '/img/icon_edit.svg';

    const SRC_ICON_VISIBLE_ON  = '/img/icon_visible_on.svg';
    const SRC_ICON_VISIBLE_OFF = '/img/icon_visible_off.svg';

    const SRC_ICON_MIK_OFF              = '/img/icon_mik_off.svg';
    const SRC_ICON_MIK_ABON_IP_NO       = '/img/icon_mik_abon_ip_no.svg';
    const SRC_ICON_MIK_ABON_IP_OFF_RED  = '/img/icon_mik_abon_ip_off_red.svg';
    const SRC_ICON_MIK_ABON_IP_OFF      = '/img/icon_mik_abon_ip_off.svg';
    const SRC_ICON_MIK_ABON_IP_ON       = '/img/icon_mik_abon_ip_on.svg';
    const SRC_ICON_MIK_ABON_IP_TURN_OFF = '/img/icon_mik_abon_ip_turn_off.svg';
    const SRC_ICON_MIK_ABON_IP_TURN_ON  = '/img/icon_mik_abon_ip_turn_on.svg';
    const SRC_ICON_MIK_ABON_NET_OFF     = '/img/icon_mik_abon_net_off.svg';
    const SRC_ICON_MIK_ABON_NET_ON      = '/img/icon_mik_abon_net_on.svg';

    const SRC_ICON_PPP        = '/img/icon_pap.svg';
    const SRC_ICON_PPP_CARD   = '/img/icon_ppp_card.svg';
    
    const SRC_ICON_LIST       = '/img/icon_list.svg';
    
    const SRC_ICON_IP_RED     = '/img/icon_ip_error.svg';
    const SRC_ICON_IP_GRAY    = '/img/icon_ip_gray.svg';
    const SRC_ICON_IP_GREEN   = '/img/icon_ip_green.svg';
    
    const SRC_ICON_PA_RED     = '/img/icon_pa_error.svg';
    const SRC_ICON_PA_GRAY    = '/img/icon_pa_gray.svg';
    const SRC_ICON_PA_GREEN   = '/img/icon_pa_green.svg';



    const SRC_ICON_ZABBIX     = '/img/icon_zabbix.svg';



    const BOOTSTRAP_PHONE     = '/public/bootstrap/icons/icons/telephone.svg';
    const BOOTSTRAP_EMAIL     = '/public/bootstrap/icons/icons/envelope-at.svg';
    const BOOTSTRAP_ADDRESS   = '/public/bootstrap/icons/icons/mailbox.svg';
    const BOOTSTRAP_TELEGRAM  = '/public/bootstrap/icons/icons/telegram.svg';
    const BOOTSTRAP_VIBER     = '/public/bootstrap/icons/icons/whatsapp.svg';
    const BOOTSTRAP_SIGNAL    = '/public/bootstrap/icons/icons/signal.svg';
    const BOOTSTRAP_WHATSAPP  = '/public/bootstrap/icons/icons/whatsapp.svg';
    const BOOTSTRAP_JABBER    = '/public/bootstrap/icons/icons/chat-left.svg';



}