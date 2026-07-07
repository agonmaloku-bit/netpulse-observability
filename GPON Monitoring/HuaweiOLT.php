<?php

namespace App\Protocols;

use App\AppModel;
use App\Protocols\GenieAcs;
use App\Protocols\Telnet;
use Illuminate\Support\Str;
use MongoDB\BSON\UTCDateTime;
use SNMP;

class HuaweiOLT
{

    public static $compatibility = [
        'editOntprofile' => true,
        'snEditable' => true,
        'configureEthPort' => true,
        'addServicePort' => true,
        'removeServicePort' => true,
        'changeMode' => true,
        'addVoipPots' => true,
        'cattv' => true,
        'readFromTerminal' => true,
        'enableDisableOnu' => true,
        'unprovision' => true,
        'provision' => true,
        'resyncConfig' => true,
        'importOnu' => true,
        'rebootOnu' => true,
    ];

    public $mibs = [
        'hwGponDeviceOltControlOntNum' => '1.3.6.1.4.1.2011.6.128.1.1.2.21.1.16',

        // interfaceindex, onuid
        //provisionOnu()
        'hwGponDeviceOntAuthMethod' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.2',
        'hwGponDeviceOntSn' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3',
        'hwGponDeviceOntManagementMode' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.6',
        'hwGponDeviceOntEntryStatus' => "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.10",
        'hwGponDeviceOntLineProfName' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.7',
        'hwGponDeviceOntServiceProfName' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.8',
        'hwGponDeviceOntDespt' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9',

        // addWanConnection()
        'hwGponDeviceOntIpConfigMode' => '1.3.6.1.4.1.2011.6.128.1.1.2.49.1.1',
        'hwGponDeviceOntIpConfigVlan' => '1.3.6.1.4.1.2011.6.128.1.1.2.49.1.8',
        'hwGponDeviceOntIpConfigPriority' => '1.3.6.1.4.1.2011.6.128.1.1.2.49.1.9',

        //assignTr069Server($tr069Name)
        'hwXponOntUsedTr069ServerProfName' => '1.3.6.1.4.1.2011.6.145.1.1.1.13.1.3',

        //configureVlanOnEth(array{1,2,3,4}, vlan)
        'hwGponDeviceOntEthernetVlanDefault' => '1.3.6.1.4.1.2011.6.128.1.1.2.62.1.7',
        'hwGponDeviceOntEthernetVlanDefaultPriority' => '1.3.6.1.4.1.2011.6.128.1.1.2.62.1.8',

         //hwGponDeviceOntPortVlanTable
        'hwGponDeviceOntPortVlanCfgType' => '1.3.6.1.4.1.2011.6.128.1.1.2.147.1.6',
        'hwGponDeviceOntPortVlanSVlan' => '1.3.6.1.4.1.2011.6.128.1.1.2.147.1.7',
        'hwGponDeviceOntPortVlanSPri' => '1.3.6.1.4.1.2011.6.128.1.1.2.147.1.8',
        'hwGponDeviceOntPortVlanSPriPolicy' => '1.3.6.1.4.1.2011.6.128.1.1.2.147.1.9',
        'hwGponDeviceOntPortVlanRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.2.147.1.11',

        //createOntsServicePortsInInterface($ifindex,$ontid)
        'hwExtSrvFlowIndexNext' => '1.3.6.1.4.1.2011.5.14.5.1',
        'hwExtSrvFlowPara1' => '1.3.6.1.4.1.2011.5.14.5.2.1.2', // . service_index = frame
        'hwExtSrvFlowPara2' => '1.3.6.1.4.1.2011.5.14.5.2.1.3', // . service_index = slot
        'hwExtSrvFlowPara3' => '1.3.6.1.4.1.2011.5.14.5.2.1.4', // . service_index = port
        'hwExtSrvFlowPara4' => '1.3.6.1.4.1.2011.5.14.5.2.1.5', // . service_index = ont_id int
        'hwExtSrvFlowPara5' => '1.3.6.1.4.1.2011.5.14.5.2.1.6', // . service_index = gemport
        'hwExtSrvFlowParaType' => '1.3.6.1.4.1.2011.5.14.5.2.1.7', // . service_index = 4 gpon is the value 4
        'hwExtSrvFlowVlanid' => '1.3.6.1.4.1.2011.5.14.5.2.1.8', // . service_index = mng_vlan
        'hwExtSrvFlowReceiveTrafficDescrIndex' => '1.3.6.1.4.1.2011.5.14.5.2.1.9', // . service_index = $outbound_trafic_table_index + 1
        'hwExtSrvFlowTransmitTrafficDescrIndex' => '1.3.6.1.4.1.2011.5.14.5.2.1.10', // . service_index = $inbound_trafic_table_index + 1
        'hwExtSrvFlowMultiServiceType' => '1.3.6.1.4.1.2011.5.14.5.2.1.11', // . service_index = byuservlan(1)
        'hwExtSrvFlowMultiServiceUserPara' => '1.3.6.1.4.1.2011.5.14.5.2.1.12', // . service_index = mng_vlan
        'hwExtSrvFlowRowStatus' => '1.3.6.1.4.1.2011.5.14.5.2.1.15', // . service_index = 4 - createAndGo  6 - Destroy

        // olt mibs
        'hwXponOntTr069ServerProfileUrl' => '1.3.6.1.4.1.2011.6.145.1.1.5.3.1.3', // . profileNameTr069Ascii = profile name
        'hwXponOntTr069ServerProfileUserName' => '1.3.6.1.4.1.2011.6.145.1.1.5.3.1.4', // . profileNameTr069Ascii = username = acs
        'hwXponOntTr069ServerProfilePassword' => '1.3.6.1.4.1.2011.6.145.1.1.5.3.1.5', // . profileNameTr069Ascii = password = acs
        'hwXponOntTr069ServerProfileRowStatus' => '1.3.6.1.4.1.2011.6.145.1.1.5.3.1.7', // . profileNameTr069Ascii = row status 4 me kriju e 6 me fshi destroy

        'hwGponDeviceSrvProfileOntCfgTable' => '1.3.6.1.4.1.2011.6.128.1.1.3.66', //

        //A special value of 0xFE (254) indicates the number of port is adaptive.
        'hwGponDeviceSrvProfilePotsNum' => '1.3.6.1.4.1.2011.6.128.1.1.3.66.1.2', // . modelAscii = $voipPorts
        'hwGponDeviceSrvProfileEthNum' => '1.3.6.1.4.1.2011.6.128.1.1.3.66.1.3', // . modelAscii = $ethernetPorts
        'hwGponDeviceSrvProfileCatvNum' => '1.3.6.1.4.1.2011.6.128.1.1.3.66.1.8',// . modelAscii = $catTv
        'hwGponDeviceSrvProfileRingCheckSwitch' => '1.3.6.1.4.1.2011.6.128.1.1.3.66.1.21', // . modelAscii = value ketu eshte statikisht gjithemon 1 integer
        'hwGponDeviceSrvProfileCommit' => '1.3.6.1.4.1.2011.6.128.1.1.3.65.1.3', // . modelAscii = integer 1 dmth commitExecute
        'hwGponDeviceSrvProfileRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.65.1.4', // . modelAscii = value 4 per create ose 6 per destroy

        'hwIpTrafficName' => '1.3.6.1.4.1.2011.5.14.3.8.1.2',
        'hwIpTrafficCir' => '1.3.6.1.4.1.2011.5.14.3.8.1.3', // cir 1048064
        'hwIpTrafficCbs' => '1.3.6.1.4.1.2011.5.14.3.8.1.4', // CBS 307200
        'hwIpTrafficPir' => '1.3.6.1.4.1.2011.5.14.3.8.1.5', // PIR 307200
        'hwIpTrafficPbs' => '1.3.6.1.4.1.2011.5.14.3.8.1.6', // PBS 307200
        'hwIpTrafficRowStatus' => '1.3.6.1.4.1.2011.5.14.3.8.1.10', // createAndGo - 6 per destroy


        'hwGponDeviceLineProfileRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.7', // createAndGo - 6 per destroy
        'hwGponDeviceLineProfileUpFEC' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.3', // 1-enable
        'hwGponDeviceLineProfileMappingMode' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.4', // pri8021p(2)
        'hwGponDeviceLineProfileQosMode' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.5', // 1
        'hwGponDeviceLineProfileTr069ManagementSwitch' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.9', // 1-enable
        'hwGponDeviceLineProfileCommit' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.6', // pri8021p(2)
        'hwGponDeviceLineProfileOMCCEncrypt' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.8', //2
        'hwGponDeviceLineProfileTr069ManagementIpIndex' => '1.3.6.1.4.1.2011.6.128.1.1.3.61.1.12',


        // tcont 0 dba-profile-id 2
        'hwGponDeviceLineProfTcontCfgRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.62.1.4',
        'hwGponDeviceLineProfTcontCfgDbaProfileName' => '1.3.6.1.4.1.2011.6.128.1.1.3.62.1.3',

        // gem add 1 eth tcont 1
        'hwGponDeviceLineProfGemCfgRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.9',
        'hwGponDeviceLineProfGemCfgTcontIndex' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.4',
        'hwGponDeviceLineProfGemCfgServiceType' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.5', // eth(1)
        'hwGponDeviceLineProfGemCfgCascadeMode' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.7', // off(2)
        'hwGponDeviceLineProfGemCfgEncryptMode' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.6', // 2
        'hwGponDeviceLineProfGemCfgUpPQIndex' => '1.3.6.1.4.1.2011.6.128.1.1.3.63.1.8', // 0


        'hwGponDeviceLineProfMappingCfgRowStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.64.1.10',
        'hwGponDeviceLineProfMappingCfgMappingMode' => '1.3.6.1.4.1.2011.6.128.1.1.3.64.1.4',
        'hwGponDeviceLineProfMappingCfgVlanId' => '1.3.6.1.4.1.2011.6.128.1.1.3.64.1.8',
        'hwGponDeviceLineProfMappingCfgVlanPriority' => '1.3.6.1.4.1.2011.6.128.1.1.3.64.1.9',

        'hwXponDeviceDbaProfileType' => '1.3.6.1.4.1.2011.6.128.1.1.3.21.1.2',
        'hwXponDeviceDbaProfileMaxRate' => '1.3.6.1.4.1.2011.6.128.1.1.3.21.1.5',
        'hwXponDeviceDbaProfileEntryStatus' => '1.3.6.1.4.1.2011.6.128.1.1.3.21.1.8',

        // olt vlan.
        'hwVlanIndex' => "1.3.6.1.4.1.2011.5.6.1.1.1.1",
        'hwVlanDescription' => '1.3.6.1.4.1.2011.5.6.1.1.1.2',
        'hwVlanType' => '1.3.6.1.4.1.2011.5.6.1.1.1.4', // to create we choose smartvlan - smartVlan(7)
        'hwVlanPriority' => '1.3.6.1.4.1.2011.5.6.1.1.1.12', // to create we choose value 255
        'hwVlanRowStatus' => '1.3.6.1.4.1.2011.5.6.1.1.1.13', // 4 create and 6 destroy
        'hwVlanAttrib' => '1.3.6.1.4.1.2011.5.6.1.1.1.14', // default 1 (common)
        'hwVlanForwarding' => '1.3.6.1.4.1.2011.5.6.1.1.1.16', // default vlanMac(1)
        'hwVlanPorts' => '1.3.6.1.4.1.2011.5.6.1.1.1.3',


        'hwSlotIndex' => "1.3.6.1.4.1.2011.6.3.3.2.1.1",
        'hwSlotType' => "1.3.6.1.4.1.2011.6.3.3.2.1.2",
        'hwSlotWorkMode' => "1.3.6.1.4.1.2011.6.3.3.2.1.6",
        'hwSlotOperStatus' => "1.3.6.1.4.1.2011.6.3.3.2.1.8",
        'hwSlotPhySerialNum' => "1.3.6.1.4.1.2011.6.3.3.2.1.11",
        'hwSlotShutdownState' => "1.3.6.1.4.1.2011.6.3.3.2.1.12",
        'hwSlotTemprature' => "1.3.6.1.4.1.2011.6.3.3.2.1.13",
        'hwSlotTypeName' => "1.3.6.1.4.1.2011.6.3.3.2.1.21",
        'hwSubslotPorts' => "1.3.6.1.4.1.2011.6.3.3.3.1.3",
        'hwSlotCreateTime' => "1.3.6.1.4.1.2011.6.3.3.2.1.24",
        'hwSlotVersion' => "1.3.6.1.4.1.2011.6.3.3.2.1.5",
        'hwSlotAdminStatus' => "1.3.6.1.4.1.2011.6.3.3.2.1.9",


        // #btv #igmp user add 2 service-port 4 auth quickleave immediate globalleave enable
        'hwDslamNtvUserAuthority' => '1.3.6.1.4.1.2011.6.28.16.1.1', // auth(1)
        'hwDslamNtvUserMaxChannel' => '1.3.6.1.4.1.2011.6.28.16.1.6', // 8
        'hwDslamNtvUserEnableLog' => '1.3.6.1.4.1.2011.6.28.16.1.9', // 1
        'hwDslamNtvUserMaxBandWidth' => '1.3.6.1.4.1.2011.6.28.16.1.26', // 4294967295
        'hwDslamNtvUserQuickLeaveMode' => '1.3.6.1.4.1.2011.6.28.16.1.35', // immediate(1)
        'hwDslamNtvReceiveGlobalLeave' => '1.3.6.1.4.1.2011.6.28.16.1.36', // enable(1)
        'hwDslamNtvUserFlowID' => '1.3.6.1.4.1.2011.6.28.16.1.38', // service port = 33
        'hwDslamNtvUserRowStatus' => '1.3.6.1.4.1.2011.6.28.16.1.3', // 4

        // #multicast-vlan 39 #igmp multicast-vlan member service-port-list 7
        'hwDslamNtvMVlanMemberStatus' => '1.3.6.1.4.1.2011.6.28.80.1.1.1',
        'hwDslamNtvMVlanMembershipStatus' => '1.3.6.1.4.1.2011.6.28.124.1.1',

        //ont internet-config $port $onuindex ip-index 1\r"
        // snmpset -v2c -c HideNqa7OKoxlPWI 10.192.0.1 1.3.6.1.4.1.2011.6.145.1.1.1.13.1.8.4194312192.1 i 1
        'hwXponOntUsedInternetWanIpIndex' => '1.3.6.1.4.1.2011.6.145.1.1.1.13.1.8',


        //SNMPv2-SMI::enterprises.2011.6.145.1.1.1.31.1.4.4194312192.1.47.1 = INTEGER: 2 //47=eth , 34=ge, 50=iphost
        //ont port route 0 1 eth 1 disable
        'hwXponOntPortCfgRouteSwitch' => '1.3.6.1.4.1.2011.6.145.1.1.1.31.1.4',

        //Activate or deactive onu - ont deactivate 0 1 or ont activate 0 1, 1=activate , 2=deactivate
        'hwGponDeviceOntControlActive' => '1.3.6.1.4.1.2011.6.128.1.1.2.46.1.1',

        //ont policy-route-config 0 1 profile-id 0
        //The following profile has to be created manually to the Huawei OLT
        //ont policy-route-profile profile-id 0 profile-name "albismart"
        //policy-route 0 port-based eth 1-4 wlan 1 wan 1
        //quit
        //(config-if-gpon-0/1)#ont policy-route-config 0 1 profile-id 0
        // hwXponOntConfigEntry.7.4194312192.1 (HwXponOntConfigEntry) albismart [61.6C.62.69.73.6D.61.72.74 (hex) Size = 9]
        'hwXponOntUsedPolicyRouteProfileName' => '1.3.6.1.4.1.2011.6.145.1.1.1.13.1.7',


        // ont policy-route-profile profile-id 0 profile-name "albismart"
        // policy-route 0 port-based eth 1-2 wlan 1 wan 1
        'hwXponOntPolicyRouteProfileRowStatus' => '1.3.6.1.4.1.2011.6.145.1.1.5.11.1.3',
        'hwXponOntPolicyRouteProfilePortCfgWanIndex'=> '1.3.6.1.4.1.2011.6.145.1.1.5.12.1.3',
        'hwXponOntPolicyRouteProfilePortCfgEthPortBitMap'=> '1.3.6.1.4.1.2011.6.145.1.1.5.12.1.4',
        'hwXponOntPolicyRouteProfilePortCfgWlanPortBitMap'=> '1.3.6.1.4.1.2011.6.145.1.1.5.12.1.5',
        'hwXponOntPolicyRouteProfilePortCfgRowStatus'=> '1.3.6.1.4.1.2011.6.145.1.1.5.12.1.6',

        // nt wan-config $port $onuindex ip-index 1 profile-id 0
        'hwXponOntIpConfigUsedWanProfName'=> '1.3.6.1.4.1.2011.6.145.1.1.1.17.1.19',

        // wan profile
        'hwXponOntWanProfileBindNum'=> '1.3.6.1.4.1.2011.6.145.1.1.5.10.1.2',
        'hwXponOntWanProfileConnectionType'=> '1.3.6.1.4.1.2011.6.145.1.1.5.10.1.3',
        'hwXponOntWanProfileNatSwitch'=> '1.3.6.1.4.1.2011.6.145.1.1.5.10.1.4',
        'hwXponOntWanProfileRowStatus'=> '1.3.6.1.4.1.2011.6.145.1.1.5.10.1.5',

        // to confirm the card
        'hwSlotOperStatus'=> '1.3.6.1.4.1.2011.6.3.3.2.1.8',
        'hwSlotRowStatus'=> '1.3.6.1.4.1.2011.6.3.3.2.1.10',
        'hwSlotType'=> '1.3.6.1.4.1.2011.6.3.3.2.1.2',

        'hwOntSipAgentTemplateName'=> '1.3.6.1.4.1.2011.6.36.11.4.1.2',
        'hwOntSipAgentProxyUri'=> '1.3.6.1.4.1.2011.6.36.11.4.1.3',
        'hwOntSipAgentRtpPortMin'=> '1.3.6.1.4.1.2011.6.36.11.4.1.4',
        'hwOntSipAgentRtpPortMax'=> '1.3.6.1.4.1.2011.6.36.11.4.1.5',
        'hwOntSipAgentRtpDscp'=> '1.3.6.1.4.1.2011.6.36.11.4.1.6',
        'hwOntSipAgentSignalTransMode'=> '1.3.6.1.4.1.2011.6.36.11.4.1.7',
        'hwOntSipAgentSignalPortId'=> '1.3.6.1.4.1.2011.6.36.11.4.1.8',
        'hwOntSipAgentSignalDscp'=> '1.3.6.1.4.1.2011.6.36.11.4.1.9',
        'hwOntSipAgentRegisterUri'=> '1.3.6.1.4.1.2011.6.36.11.4.1.10',
        'hwOntSipAgentRegExpiration'=> '1.3.6.1.4.1.2011.6.36.11.4.1.11',
        'hwOntSipAgentReRegStartTime'=> '1.3.6.1.4.1.2011.6.36.11.4.1.12',
        'hwOntSipAgentVoicemailUri'=> '1.3.6.1.4.1.2011.6.36.11.4.1.13',
        'hwOntSipAgentVoicemailSubExpir'=> '1.3.6.1.4.1.2011.6.36.11.4.1.14',
        'hwOntSipAgentConfFactoryUri'=> '1.3.6.1.4.1.2011.6.36.11.4.1.15',
        'hwOntSipAgentBridgedLineAgentUri'=> '1.3.6.1.4.1.2011.6.36.11.4.1.16',
        'hwOntSipAgentUserAuthRealm'=> '1.3.6.1.4.1.2011.6.36.11.4.1.17',
        'hwOntSipAgentRowStatus'=> '1.3.6.1.4.1.2011.6.36.11.4.1.18',
        'hwOntSipAgentTemplateBindTimes'=> '1.3.6.1.4.1.2011.6.36.11.4.1.19',
        'hwOntSipAgentHomeDomain'=> '1.3.6.1.4.1.2011.6.36.11.4.1.20',
        'hwOntSipAgentTemplateEntry.21'=> '1.3.6.1.4.1.2011.6.3.3.2.1.2',

        'uptime' => ".1.3.6.1.2.1.1.3.0",
        'oltname' => ".1.3.6.1.2.1.1.5.0",
        'oltversion' => ".1.3.6.1.2.1.47.1.1.1.1.10.6749340",
        'modules' => ".1.3.6.1.4.1.2011.2.6.7.1.1.2.1.7",
        'ports' => "1.3.6.1.4.1.2011.6.3.3.3.1.3.0",
        'slotnr' => ".1.3.6.1.4.1.2011.6.3.3.2.1.1",
        'serialnr' => "1.3.6.1.4.1.2011.6.3.3.2.1.11",
        'moduledescription' => ".1.3.6.1.4.1.2011.6.3.3.2.1.5",
        'modulenames' => ".1.3.6.1.4.1.2011.6.3.3.2.1.21",
        'onlinestatus' => ".1.3.6.1.4.1.2011.2.6.7.1.1.2.1.8",
        'processorstatus' => ".1.3.6.1.4.1.2011.6.3.3.2.1.6",
        'ifalias' => "1.3.6.1.2.1.31.1.1.1.18",
        'pondescription' => ".1.3.6.1.2.1.31.1.1.1.1",
        'adminstatus' => ".1.3.6.1.2.1.2.2.1.7",
        'ponstatus' => "1.3.6.1.2.1.2.2.1.8",
        'ONU_QTY_IN_INTERFACE' => ".1.3.6.1.4.1.2011.6.128.1.1.2.21.1.16", // 16.4194312192 = INTEGER: 6
        'txpower' => ".1.3.6.1.4.1.2011.6.128.1.1.2.23.1.4",
        'rangemin' => "1.3.6.1.4.1.2011.6.128.1.1.2.21.1.1",
        'rangemax' => ".1.3.6.1.4.1.2011.6.128.1.1.2.21.1.2",
        'ponuptime' => ".1.3.6.1.2.1.2.2.1.9",
        'ifdescr' => "1.3.6.1.2.1.2.2.1.2",
        'iftype' => "1.3.6.1.2.1.2.2.1.3",
        'uplinkmtu' => ".1.3.6.1.2.1.2.2.1.4",
        'vlans' => ".1.3.6.1.4.1.2011.5.6.1.1.1.2",
        'uplinktype' => ".1.3.6.1.4.1.2011.5.14.1.4.1.5",
    ];

    public $host;
    public $writeCommunity;

    public function __construct($host, $writeCommunity)
    {
        $this->host = $host;
        $this->writeCommunity = $writeCommunity;
        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

    }

     public function createVoipProfile($voipProfileName = 'albismart_voip', $voipIndex='2', $registrarServer = null, $registrarPort = null, $proxyServer = null, $proxyPort = null, $outboundServer = null, $outboundPort = null)
    {
         $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

         try {

            @$session->set([
                "{$this->mibs['hwOntSipAgentRowStatus']}.$voipIndex",
            ], [
                'i',
            ], [
                6,
            ]);

            @$session->set([
                "{$this->mibs['hwOntSipAgentTemplateName']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentRowStatus']}.$voipIndex",
            ], [
                's',
                'i',
            ], [
                $voipProfileName,
                4,
            ]);

            //dd("test");
            $session->set([
                "{$this->mibs['hwOntSipAgentProxyUri']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentSignalTransMode']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentSignalPortId']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentRegisterUri']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentRegExpiration']}.$voipIndex",
                "{$this->mibs['hwOntSipAgentHomeDomain']}.$voipIndex",
            ],  [
                's',
                'i',
                'i',
                's',
                'i',
                's',
            ], [
                $proxyServer,
                2,
                5060,
                $registrarServer,
                600,
                $registrarServer,
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $voipProfileName,
            'voipIndex' => $voipIndex,
            'registrarServer' => $registrarServer,
            'registrarPort' => $registrarPort,
            'proxyServer' => $proxyServer,
            'proxyPort' => $proxyPort,
            'outboundServer' => $outboundServer,
            'outboundPort' => $outboundPort
        ];
    }

    /**
     * @param  int  $frame confirmCards
     * snmpwalk -v2c -c AlbiSmartRo 10.188.0.1 1.3.6.1.4.1.2011.6.3.3.2.1.8
     *   iso.3.6.1.4.1.2011.6.3.3.2.1.8.0.0 = INTEGER: 2
     *   iso.3.6.1.4.1.2011.6.3.3.2.1.8.0.1 = INTEGER: 2
     *   iso.3.6.1.4.1.2011.6.3.3.2.1.8.0.2 = INTEGER: 5
     *   iso.3.6.1.4.1.2011.6.3.3.2.1.8.0.3 = INTEGER: 2
     *   iso.3.6.1.4.1.2011.6.3.3.2.1.8.0.4 = INTEGER: 2
     *   The value integer has to be read. If integer==5 it has to be confirmed with value 5 otherwise continue...
     * @return true
     */
    public function confirmCards($frame = 0)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $array = @$session->walk($this->mibs['hwSlotOperStatus']) ?: [];

        foreach ((array) $array as $key => $value) {
            if ($value != 5) continue;
            $key = $this->arrayLastElement($key);
            @$session->set("{$this->mibs['hwSlotAdminStatus']}.$frame.$key", 'i', 5);
        }

        $session->close();

        return true;
    }

    /**
     * @param  int  $frame confirmCards
     * @return true
     */
    public function confirmCard($slot, $frame = 0)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        @$session->set("{$this->mibs['hwSlotAdminStatus']}.$frame.$slot", 'i', 5);

        $session->close();

        return true;
    }

      public function createOltPolicyRouteProfile($oltPolicyRouteProfileName = 'albismart', $wanIndex='1', $ethPorts='15', $wlanPort='117')
    {
         $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        $oltPolicyRouteProfileNameAscii = implode('.', unpack("C*", $oltPolicyRouteProfileName));
        $charCount = strlen($oltPolicyRouteProfileName);

        try {

          @$this->setRowStatusCreate($session, "{$this->mibs['hwXponOntPolicyRouteProfileRowStatus']}.{$oltPolicyRouteProfileNameAscii}");

            @$session->set([
                "{$this->mibs['hwXponOntPolicyRouteProfilePortCfgWanIndex']}.$charCount.{$oltPolicyRouteProfileNameAscii}.0",
                "{$this->mibs['hwXponOntPolicyRouteProfilePortCfgEthPortBitMap']}.$charCount.{$oltPolicyRouteProfileNameAscii}.0",
                "{$this->mibs['hwXponOntPolicyRouteProfilePortCfgWlanPortBitMap']}.$charCount.{$oltPolicyRouteProfileNameAscii}.0",
                "{$this->mibs['hwXponOntPolicyRouteProfilePortCfgRowStatus']}.$charCount.{$oltPolicyRouteProfileNameAscii}.0",
            ],  [
                'i',
                'i',
                'i',
                'i',
            ], [
                $wanIndex,
                $ethPorts,
                $wlanPort,
                4,
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $oltPolicyRouteProfileName,
            'nameAscii' => $oltPolicyRouteProfileNameAscii,
            'wanIndex' => $wanIndex,
            'ethPorts' => $ethPorts,
            'wlanPort' => $wlanPort
        ];
    }


    public function createWanProfile($wanName = 'albismart')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        $wanNameAscii = implode('.', unpack("C*", $wanName));
        try {

            @$session->set([
                "{$this->mibs['hwXponOntWanProfileConnectionType']}.$wanNameAscii",
                "{$this->mibs['hwXponOntWanProfileNatSwitch']}.$wanNameAscii",
                "{$this->mibs['hwXponOntWanProfileRowStatus']}.$wanNameAscii",
            ],  [
                'i',
                'i',
                'i',
            ], [
                1,
                1,
                4,
            ]);

            @$session->set("{$this->mibs['hwXponOntWanProfileNatSwitch']}.$wanNameAscii", 'i', 1);


        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $wanName,
            'wanNameAscii' => $wanNameAscii
        ];
    }

    public function removeWanProfile($wanName = 'albismart')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        $wanNameAscii = implode('.', unpack("C*", $wanName));
         try {

            @$session->set([
                "{$this->mibs['hwXponOntWanProfileRowStatus']}.$wanNameAscii",
            ], [
                'i',
            ], [
                6,
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $wanName,
            'nameAscii' => $wanNameAscii
        ];
    }

    public function removeOltPolicyRouteProfile($oltPolicyRouteProfileName = 'albismart')
     {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $charCount = strlen($oltPolicyRouteProfileName);

        $oltPolicyRouteProfileNameAscii= implode('.', unpack("C*", $oltPolicyRouteProfileName));
         try {

            @$session->set([
                "{$this->mibs['hwXponOntPolicyRouteProfilePortCfgRowStatus']}.$charCount.{$oltPolicyRouteProfileNameAscii}.0",
            ],[
                'i',
            ], [
                6,
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        // return [
        //     'name' => $wanName,
        //     'nameAscii' => $wanNameAscii
        // ];
    }
    public function configureWanConfig($interfaceindex, $ontId, $wanConfigProfile = 'albismart', $wanIndex='1')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        try {

            @$session->set("{$this->mibs['hwXponOntIpConfigUsedWanProfName']}.$interfaceindex.$ontId.$wanIndex", 's', $wanConfigProfile);
        } catch (\Throwable $e) {
            $session->close();
            // throw $e;
        }

        $session->close();
    }

    public function configurePolicyRouteProfile($interfaceindex, $ontId, $policyRouteConfigProfile = 'albismart')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {

            @$session->set("{$this->mibs['hwXponOntUsedPolicyRouteProfileName']}.$interfaceindex.$ontId", 's', $policyRouteConfigProfile);
        } catch (\Throwable $e) {
            $session->close();
            // throw $e;
        }

        $session->close();
    }

    public function createDbaProfile($dbaProfileName = 'ALBISMART_DEFAULT_TCONT_1G', $maxRate = 1048000)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        $dbaProfileNameAscii = implode('.', unpack("C*", $dbaProfileName));
        try {

            @$session->set([
                "{$this->mibs['hwXponDeviceDbaProfileMaxRate']}.$dbaProfileNameAscii",
                "{$this->mibs['hwXponDeviceDbaProfileType']}.$dbaProfileNameAscii",
                "{$this->mibs['hwXponDeviceDbaProfileEntryStatus']}.$dbaProfileNameAscii",
            ], [
                'i',
                'i',
                'i',
            ], [
                $maxRate,
                4,
                4,
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $dbaProfileName,
            'nameAscii' => $dbaProfileNameAscii,
            'maxRate' => $maxRate
        ];
    }

    public function importServicePortsByTelnet($olt)
    {
        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        exec(storage_path('Telnet/servicePorts.sh') . " {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\"", $results);
        $results = (array)$results;

        $parsedResults = [];
        $add = false;
        $done = false;
        foreach ($results as $value) {
            if ($done) continue;
            if (str_contains($value, 'Switch-Oriented Flow List')) {
                $add = true;
            }
            if ($add) {
                $parsedResults[] = $value;
            }
            if (str_contains($value, 'Total : ')) {
                $done = true;
            }
        }

        $keys = [
            "service_port",
            "vlan",
            "vlan_attr",
            "port_type",
            "frame",
            "port",
            "vpi_onuindex",
            "vci",
            "flowType",
            "flowPara",
            "rx",
            "tx",
            "state"
        ];

        $data = [];
        foreach ($parsedResults as $key => $value) {
            $values = explode(' ', $value);

            $extractedData = [];
            foreach ($values ?? [] as $trimmedValue) {
                $trimmed = trim($trimmedValue);

                if($trimmed == "") continue;

                $extractedData[] = $trimmed;
            }

            if(count($extractedData) != 13) continue;

            $combined = array_combine($keys, $extractedData);

            [$frame, $board] = explode("/", $combined["frame"]);
            $combined["frame"] = $frame;
            $combined["board"] = $board;

            $combined["port"] = str_replace("/", "", $combined["port"]);

            $vlan = collect($olt->configurations['vlan'] ?? [])->firstWhere('index', (string) $combined["vlan"]) ?? [];
            $type = 'data';
            if (($vlan['default_for_iptv'] ?? false) == true || ($vlan['used_for_iptv'] ?? false) == true) {
                $type = 'iptv';
            }
            if (($vlan['default_for_voip'] ?? false) == true || ($vlan['used_for_voip'] ?? false) == true) {
                $type = 'voip';
            }
            if (($vlan['default_for_mgmt'] ?? false) == true || ($vlan['used_for_mgmt'] ?? false) == true) {
                $type = 'mng';
            }
            if (($vlan['default_vlan'] ?? false)) {
                $type = 'data';
            }

            $combined["service_type"] = $type;
            $combined["service_port_download"] = "ALBISMART-1G-DL";
            $combined["service_port_upload"] = "ALBISMART-1G-UL";
            $combined["service_port"] = (int)$combined["service_port"];


            $data[$key] = $combined;
        }

        $onus = [];
        foreach ($data as $dataValue) {
            $onu = model("internet/onu")
                ->where("olt.value", $olt->id)
                ->where("board", (int)$dataValue["board"])
                ->where("port", (int)$dataValue["port"])
                ->where("onuindex", $dataValue["vpi_onuindex"])
                ->first();
            if(empty($onu)) continue;

            if (array_key_exists($onu->id, $onus)) {
                $onus[$onu->id]['service_ports'][] = $dataValue;
            } else {
                $onus[$onu->id] = [
                    'onu' => $onu,
                    'service_ports' => [$dataValue]
                ];
            }
        }

        foreach ($onus as $onuData) {
            $service_ports = $onuData['service_ports'];
            $onu = $onuData['onu'];

            $onu->fill(['service_ports' => $service_ports])->saveRelations();
        }
        return $data;
    }

    public function removeDbaProfile($dbaProfileName = 'ALBISMART_DEFAULT_TCONT_1G')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $dbaProfileNameAscii = implode('.', unpack("C*", $dbaProfileName));

        try {

            @$session->set("{$this->mibs['hwXponDeviceDbaProfileEntryStatus']}.$dbaProfileNameAscii", 'i', 6);
        } catch (\Throwable $e) {
            $session->close();

            // throw $e;
        }

        $session->close();
    }

    /**
        ont-lineprofile gpon profile-id 1000 profile-name "Albismart_FLEXIBLE_GPON"
        tr069-management enable
        mapping-mode priority
        tcont 0 dba-profile-id 2
        tcont 1 dba-profile-id 10
        tcont 2 dba-profile-id 10
        tcont 3 dba-profile-id 10
        gem add 1 eth tcont 1
        gem add 2 eth tcont 1
        gem add 3 eth tcont 1
        gem add 4 eth tcont 1
        gem mapping 1 1 priority 0
        gem mapping 2 1 priority 2
        gem mapping 3 1 priority 5
        gem mapping 3 1 priority 10
        commit
        quit
     */

            public function createOntLineProfile($ontLineProfileName = 'Albismart_FLEXIBLE_GPON', $dbaProfileName = 'ALBISMART_DEFAULT_TCONT_1G')
        {
            $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
            $ontLineProfileNameAscii = implode('.', unpack("C*", $ontLineProfileName));
            $charCount = strlen($ontLineProfileName);

            try {

                 @$session->set("{$this->mibs['hwGponDeviceLineProfileRowStatus']}.{$ontLineProfileNameAscii}", 'i', 6);
                 @$session->set("{$this->mibs['hwGponDeviceLineProfileRowStatus']}.{$ontLineProfileNameAscii}", 'i', 4);

            @$session->set("{$this->mibs['hwGponDeviceLineProfileTr069ManagementIpIndex']}.{$ontLineProfileNameAscii}", 'i', 0);

            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfileUpFEC']}.{$ontLineProfileNameAscii}",
                 "{$this->mibs['hwGponDeviceLineProfileMappingMode']}.{$ontLineProfileNameAscii}",
                 "{$this->mibs['hwGponDeviceLineProfileQosMode']}.{$ontLineProfileNameAscii}",
                 "{$this->mibs['hwGponDeviceLineProfileOMCCEncrypt']}.{$ontLineProfileNameAscii}",
                 "{$this->mibs['hwGponDeviceLineProfileTr069ManagementSwitch']}.{$ontLineProfileNameAscii}",
            ], [
                'i',
                'i',
                'i',
                'i',
                'i',
            ], [
                1,
                2,
                1,
                2,
                1,
            ]);


            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgDbaProfileName']}.$charCount.{$ontLineProfileNameAscii}.0",
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.0",
            ], [
                's',
                'i',
            ], [
                'dba-profile_2',
                4,
            ]);

            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgDbaProfileName']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.1",
            ], [
                's',
                'i',
            ], [
                $dbaProfileName,
                4,
            ]);


            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgDbaProfileName']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.2",
            ], [
                's',
                'i',
            ], [
                $dbaProfileName,
                4,
            ]);



            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgDbaProfileName']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfTcontCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.3",
            ], [
                's',
                'i',
            ], [
                $dbaProfileName,
                4,
            ]);

            //@$session->set("{$this->mibs['hwGponDeviceLineProfGemCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.1", 'i', 4);

            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfGemCfgTcontIndex']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgServiceType']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgEncryptMode']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgCascadeMode']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgUpPQIndex']}.$charCount.{$ontLineProfileNameAscii}.1",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.1",
            ], [
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
            ], [
                1,
                1,
                1,
                2,
                0,
                4,
            ]);


            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfGemCfgTcontIndex']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgServiceType']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgEncryptMode']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgCascadeMode']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgUpPQIndex']}.$charCount.{$ontLineProfileNameAscii}.2",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.2",
            ], [
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
            ], [
                2,
                1,
                1,
                2,
                0,
                4,
            ]);


              @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfGemCfgTcontIndex']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgServiceType']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgEncryptMode']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgCascadeMode']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgUpPQIndex']}.$charCount.{$ontLineProfileNameAscii}.3",
                 "{$this->mibs['hwGponDeviceLineProfGemCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.3",
            ], [
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
            ], [
                3,
                1,
                1,
                2,
                0,
                4,
            ]);

            @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgMappingMode']}.$charCount.{$ontLineProfileNameAscii}.1.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgVlanPriority']}.$charCount.{$ontLineProfileNameAscii}.1.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.1.0",
            ], [
                'i',
                'i',
                'i',
            ], [
                2,
                0,
                4,
            ]);


              @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgMappingMode']}.$charCount.{$ontLineProfileNameAscii}.2.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgVlanPriority']}.$charCount.{$ontLineProfileNameAscii}.2.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.2.0",
            ], [
                'i',
                'i',
                'i',
            ], [
                2,
                2,
                4,
            ]);


           @$session->set([
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgMappingMode']}.$charCount.{$ontLineProfileNameAscii}.3.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgVlanPriority']}.$charCount.{$ontLineProfileNameAscii}.3.0",
                 "{$this->mibs['hwGponDeviceLineProfMappingCfgRowStatus']}.$charCount.{$ontLineProfileNameAscii}.3.0",
            ], [
                'i',
                'i',
                'i',
            ], [
                2,
                5,
                4,
            ]);


            @$session->set("{$this->mibs['hwGponDeviceLineProfileCommit']}.{$ontLineProfileNameAscii}", 'i', 1);
            @$session->set("{$this->mibs['hwGponDeviceLineProfileCommit']}.{$ontLineProfileNameAscii}", 'i', 2);

            /*
            dump(
                @$session->set("1.3.6.1.4.1.2011.6.128.1.1.3.63.1.9.4.78.111.114.105.1", 'i', 4)
                @$session->set("1.3.6.1.4.1.2011.6.128.1.1.3.63.1.5.4.78.111.114.105.1", 'i', 1)
                @$session->set("1.3.6.1.4.1.2011.6.128.1.1.3.63.1.4.4.78.111.114.105.1", 'i', 1)
                @$session->set("1.3.6.1.4.1.2011.6.128.1.1.3.63.1.7.4.78.111.114.105.1", 'i', 2)
            );
            */

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $ontLineProfileName,
            'nameAscii' => $ontLineProfileNameAscii,
            'charCount' => $charCount,
            'dbaProfileName' => $dbaProfileName,
        ];
    }

    public function removeOntLineProfile($ontLineProfileName = 'Albismart_FLEXIBLE_GPON')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $ontLineProfileNameAscii = implode('.', unpack("C*", $ontLineProfileName));

        $this->setRowStatusRemove($session, "{$this->mibs['hwGponDeviceLineProfileRowStatus']}.{$ontLineProfileNameAscii}");

        $session->close();
    }

    /**
     * ont-srvprofile gpon profile-id 13 profile-name "HG847H" ont-port pots 2 eth 4 catv 1 ring check enable commit
     *
     * @param  string $model         warehouse.products.model
     * @param  int $voipPorts        warehouse.products.integrations.onu.voip.ports
     * @param  int $ethernetPorts    warehouse.products.integrations.onu.ethernet.ports
     * @param  int $catTv            warehouse.products.integrations.onu.catv
     * @return void
     */
    public function createSrvProfileOnt($model, $voipPorts, $ethernetPorts, $catTv)
    {
        $voipPorts = $voipPorts == 'adaptive' ? 1 : $voipPorts;
        $ethernetPorts = $ethernetPorts == 'adaptive' ? 4 : $ethernetPorts;
        $catTv = $catTv == 'adaptive' ? 1 : $catTv;

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $modelAscii = implode('.', unpack("C*", $model));

        try {
            @$this->setRowStatusCreate($session, "{$this->mibs['hwGponDeviceSrvProfileRowStatus']}.{$modelAscii}");

            @$session->set("{$this->mibs['hwGponDeviceSrvProfilePotsNum']}.{$modelAscii}", 'i', $voipPorts);
            @$session->set("{$this->mibs['hwGponDeviceSrvProfileEthNum']}.{$modelAscii}", 'i', $ethernetPorts);
            @$session->set("{$this->mibs['hwGponDeviceSrvProfileCatvNum']}.{$modelAscii}", 'i', $catTv);
            // $session->set("{$this->mibs['hwGponDeviceSrvProfileRingCheckSwitch']}.{$modelAscii}", 'i', 1);
            @$session->set("{$this->mibs['hwGponDeviceSrvProfileCommit']}.{$modelAscii}", 'i', 1);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'model' => $model,
            'modelAscii' => $modelAscii,
            'voipPorts' => $voipPorts,
            'ethernetPorts' => $ethernetPorts,
            'catTv' => $catTv
        ];
    }

    /**
     * @param string $model warehouse.products.model
     * @return void
     * @throws \Throwable
     */
    public function removeSrvProfileOnt($model)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $modelAscii = implode('.', unpack("C*", $model));

        try {
            $this->setRowStatusRemove($session, "{$this->mibs['hwGponDeviceSrvProfileRowStatus']}.{$modelAscii}");
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * traffic table ip index 97 name "ALBISMART-1G-DL" cir 1048064 cbs 10240000 pir 1048064 pbs 10240000 color-mode color-blind priority 0 priority-policy local-setting
     * traffic table ip index 98 name "ALBISMART-1G-UL" cir 1048064 cbs 10240000 pir 1048064 pbs 10240000 color-mode color-blind priority 0 priority-policy     local-setting
     *
     * @return void
     */
    public function createIpTrafficTable($serviceName = 'ALBISMART-1G', $download = 1048064, $upload = 1048064, $cbs = 1048064, $pir = 1048064, $pbs = 1048064)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $download = $download < 0 ? 0 : $download;
        $download = $download > 10240000 ? 10240000 : $download;

        $upload = $upload < 0 ? 0 : $upload;
        $upload = $upload > 10240000 ? 10240000 : $upload;

        $cbs = $cbs < 2000 ? 2000 : $cbs;
        $cbs = $cbs > 10240000 ? 10240000 : $cbs;

        $pir = $pir < 64 ? 64 : $pir;
        $pir = $pir > 10240000 ? 10240000 : $pir;

        $pbs = $pbs < 2000 ? 2000 : $pbs;
        $pbs = $pbs > 10240000 ? 10240000 : $pbs;

        // prej crm/services integrations.internet.upload dhe download
        // duhet te behet njeher snmpwalk a egziston ai serviceDL me ate emer brenda olts. Nese po i merret indexi edhe mundet me u modifiku te dhenat
        // duke mos e dergu RowStatus = 4 . Ne momentin qe e dergon RowStatus 4 po i thu beje create po te gjitha te dhenat tjera munden me u modifiku pa e dergu ate.

        $serviceDL = "$serviceName-DL";
        $serviceUL = "$serviceName-UL";

        try {
            $serviceDLIndex = null;
            $serviceULIndex = null;
            $names = $session->walk("1.3.6.1.4.1.2011.5.14.3.8.1.2");
            $indexes = [];
            foreach ($names as $key => $name) {
                $key = (int)$this->arrayLastElement($key);
                $indexes[] = $key;
                if ($serviceDL == $name) {
                    $serviceDLIndex = $key;
                }

                if ($serviceUL == $name) {
                    $serviceULIndex = $key;
                }
            }

            $availableIndexes = array_values(array_diff(range(1, 1024), $indexes));
            if ($serviceDLIndex == null) {
                $serviceDLIndex = current($availableIndexes);

                $session->set([
                    "{$this->mibs['hwIpTrafficRowStatus']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficName']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficCir']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficCbs']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficPir']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficPbs']}.{$serviceDLIndex}",
                ], [
                    'i','s','i', 'i', 'i', 'i'
                ], [
                    4,
                    $serviceDL,
                    $download,
                    $cbs,
                    $pir,
                    $pbs
                ]);

                unset($availableIndexes[0]);
                $availableIndexes = array_values($availableIndexes);
            }

            if ($serviceULIndex == null) {
                $serviceULIndex = $availableIndexes[0];

                $session->set([
                    "{$this->mibs['hwIpTrafficRowStatus']}.{$serviceULIndex}",
                    "{$this->mibs['hwIpTrafficName']}.{$serviceULIndex}",
                    "{$this->mibs['hwIpTrafficCir']}.{$serviceULIndex}",
                    "{$this->mibs['hwIpTrafficCbs']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficPir']}.{$serviceDLIndex}",
                    "{$this->mibs['hwIpTrafficPbs']}.{$serviceDLIndex}",
                ], [
                    'i','s','i', 'i', 'i', 'i'
                ], [
                    4,
                    $serviceUL,
                    $upload,
                    $cbs,
                    $pir,
                    $pbs
                ]);
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'download' => [
                'name' => $serviceDL,
                'index' => $serviceDLIndex
            ],
            'upload' => [
                'name' => $serviceUL,
                'index' => $serviceULIndex
            ],
        ];
    }

    /**
     * @return void
     */
    public function createOneIpTrafficTable($serviceName = 'ALBISMART-1G', $cir = 1048064, $cbs = 1048064, $pir = 1048064, $pbs = 1048064)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $cir = $cir < 0 ? 0 : $cir;
        $cir = $cir > 10240000 ? 10240000 : $cir;

        $cbs = $cbs < 2000 ? 2000 : $cbs;
        $cbs = $cbs > 10240000 ? 10240000 : $cbs;

        $pir = $pir < 64 ? 64 : $pir;
        $pir = $pir > 10240000 ? 10240000 : $pir;

        $pbs = $pbs < 2000 ? 2000 : $pbs;
        $pbs = $pbs > 10240000 ? 10240000 : $pbs;

        try {
            $serviceIndex = null;
            $names = $session->walk("1.3.6.1.4.1.2011.5.14.3.8.1.2");
            $indexes = [];
            foreach ($names as $key => $name) {
                $key = (int)$this->arrayLastElement($key);
                $indexes[] = $key;
                if ($serviceName == $name) {
                    $serviceIndex = $key;
                }
            }

            $availableIndexes = array_values(array_diff(range(1, 1024), $indexes));
            if ($serviceIndex == null) {
                $serviceIndex = current($availableIndexes);

                $session->set([
                    "{$this->mibs['hwIpTrafficRowStatus']}.{$serviceIndex}",
                    "{$this->mibs['hwIpTrafficName']}.{$serviceIndex}",
                    "{$this->mibs['hwIpTrafficCir']}.{$serviceIndex}",
                    "{$this->mibs['hwIpTrafficCbs']}.{$serviceIndex}",
                    "{$this->mibs['hwIpTrafficPir']}.{$serviceIndex}",
                    "{$this->mibs['hwIpTrafficPbs']}.{$serviceIndex}",
                ], [
                    'i','s','i', 'i', 'i', 'i'
                ], [
                    4,
                    $serviceName,
                    $cir,
                    $cbs,
                    $pir,
                    $pbs
                ]);

                unset($availableIndexes[0]);
                $availableIndexes = array_values($availableIndexes);
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'name' => $serviceName,
            'index' => $serviceIndex
        ];
    }

    /**
     * @param string $serviceName
     * @param string $newServiceName
     * @param int    $cir
     * @param int    $cbs
     * @param int    $pir
     * @param int    $pbs
     *
     * @return void
     * @throws \Throwable
     */
    public function modifyIpTrafficTable($serviceName = 'ALBISMART-1G', $newServiceName = 'ALBISMART-1G', $cir = 1048064, $cbs = 1048064, $pir = 1048064, $pbs = 1048064)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        try {

            $serviceIndex = collect($this->getIpTrafficTable())
                ->firstWhere('name', $serviceName);

            if ($serviceIndex == null) throw new \Exception("Cannot find ip traffic table for service name [{$serviceName}].");

            $cir = max($cir, 0);
            $cir = min($cir, 10240000);

            $cbs = max($cbs, 2000);
            $cbs = min($cbs, 10240000);

            $pir = max($pir, 64);
            $pir = min($pir, 10240000);

            $pbs = max($pbs, 2000);
            $pbs = min($pbs, 10240000);

            $serviceIndex = $serviceIndex['index'];

            $session->set([
                "{$this->mibs['hwIpTrafficName']}.{$serviceIndex}",
                "{$this->mibs['hwIpTrafficCir']}.{$serviceIndex}",
                "{$this->mibs['hwIpTrafficCbs']}.{$serviceIndex}",
                "{$this->mibs['hwIpTrafficPir']}.{$serviceIndex}",
                "{$this->mibs['hwIpTrafficPbs']}.{$serviceIndex}",
            ], [
                's', 'i', 'i', 'i', 'i'
            ], [
                $newServiceName,
                $cir,
                $cbs,
                $pir,
                $pbs
            ]);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * @return array
     */
    public function getIpTrafficTable()
    {

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $table = $session->walk($this->mibs['hwIpTrafficName']);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
        $table = $table === false ? [] : $table;

        $newList = [];
        foreach ($table as $key => $name) {

            $newList[] = [
                'index' => (int)$this->arrayLastElement($key),
                'name' => $name,
            ];
        }

        return $newList;
    }

    public function removeIPTrafficTable($serviceName)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $serviceDL = "$serviceName-DL";
        $serviceUL = "$serviceName-UL";
        try {
            $serviceDLIndex = null;
            $serviceULIndex = null;
            $names = (array) $session->walk("1.3.6.1.4.1.2011.5.14.3.8.1.2");
            foreach ($names as $key => $name) {
                $key = (int)$this->arrayLastElement($key);
                if ($serviceDL == $name) $serviceDLIndex = $key;

                if ($serviceUL == $name) $serviceULIndex = $key;
            }

            if ($serviceDLIndex != null) {
                $this->setRowStatusRemove($session, "{$this->mibs['hwIpTrafficRowStatus']}.{$serviceDLIndex}");
            }
            if ($serviceULIndex != null) {
                $this->setRowStatusRemove($session, "{$this->mibs['hwIpTrafficRowStatus']}.{$serviceULIndex}");
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * ont tr069-server-profile add profile-id 5 profile-name "Albismart" url "10.0.0.2:7547" user "acs" "acs"
     * @param  string $profileNameTr069
     * @param  null|string $ip               defaults to linux ip
     * @param  string $port
     * @param  string $username
     * @param  string $password
     * @return void
     */
    public function createTR069OltProfiles($profileNameTr069 = "AlbismartTr069", $ip = null, $port = '7547', $username = 'acs', $password = 'g3n1eacs.,2o23')
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {

            $profileNameTr069Ascii = implode('.', unpack("C*", $profileNameTr069));

            if ($ip == null) {
                exec("ip route | grep src | awk -F 'src' '{print \$NF; exit}' | awk '{print \$1}'", $ip);
                $ip = is_array($ip) ? (current($ip) ?: null) : $ip;
                if (requestFor()->id == '63c54151e7cf4a19887fa249') $ip = '10.14.247.144';
                if (requestFor()->id == '5d07a94b764fae72c864d59e') $ip = '95.86.40.55';
            }

            if (! $this->checkRowStatus($session, "{$this->mibs['hwXponOntTr069ServerProfileRowStatus']}.{$profileNameTr069Ascii}")) {
                $session->set([
                    "{$this->mibs['hwXponOntTr069ServerProfileUrl']}.{$profileNameTr069Ascii}",
                    "{$this->mibs['hwXponOntTr069ServerProfileUserName']}.{$profileNameTr069Ascii}",
                    "{$this->mibs['hwXponOntTr069ServerProfilePassword']}.{$profileNameTr069Ascii}",
                    "{$this->mibs['hwXponOntTr069ServerProfileRowStatus']}.{$profileNameTr069Ascii}",
                ], [
                    's','s','s','i',
                ], [
                    "{$ip}:{$port}",
                    $username,
                    $password,
                    4,
                ]);
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'profileNameTr069' => $profileNameTr069,
            'ip' => $ip,
            'port' => $port,
            'username' => $username,
            'password' => $password
        ];
    }

    public function removeTR069OltProfiles($profileNameTr069 = "AlbismartTr069")
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $profileNameTr069Ascii = implode('.', unpack("C*", $profileNameTr069));
            $this->setRowStatusRemove($session, "{$this->mibs['hwXponOntTr069ServerProfileRowStatus']}.{$profileNameTr069Ascii}");
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * @return string[]
     */
    public function getServiceProfileNames()
    {

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $rows = $session->walk('1.3.6.1.4.1.2011.6.128.1.1.3.65.1.4');

            $list = [];
            foreach ($rows as $key => $status) {
                [$key, $nameHex] = array_pad(explode('.1.1.3.65.1.4.', $key), 2, null);
                if (empty($nameHex)) continue;

                $name = pack("C*", ...explode('.', $nameHex));
                $list[] = $name;
            }

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return $list;
    }

    /**
     * @return string[]
     */
    public function getLineProfileNames()
    {

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $rows = $session->walk('1.3.6.1.4.1.2011.6.128.1.1.3.61.1.2');

            $list = [];
            foreach ($rows as $key => $status) {
                [$key, $nameHex] = array_pad(explode('.1.1.3.61.1.2.', $key), 2, null);
                if (empty($nameHex)) continue;

                $name = pack("C*", ...explode('.', $nameHex));
                $list[] = $name;
            }

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return $list;
    }

    public function setRowStatusCreate($session, $mib)
    {
        $status = 0;
        try {
            $status = (int)$session->get($mib);
        } catch (\Throwable $e) {}

        if (! in_array($status, [1,2,3])) {
            try {
                $session->set($mib, 'i', 4);
            } catch (\Throwable $e) {
                $session->close();
                throw $e;
            }
        }
    }

    public function setRowStatusRemove($session, $mib)
    {
        $status = 0;
        try {
            $status = (int)$session->get($mib);
        } catch (\Throwable $e) {}

        if (in_array($status, [1,2,3])) {
            try {
                $session->set($mib, 'i', 6);
            } catch (\Throwable $e) {
                $session->close();
                throw $e;
            }
        }
    }

    /**
     * add ONT (provision ont)
     * interface gpon 0/1
     * ont add 0 1 sn-auth "48575443744F829C" omci ont-lineprofile-id 1000 ont-srvprofile-id 47 desc "1321-Naim_Emin_Kryeziu"
     *
     * @param int $interfaceindex
     * @param string $rawsn
     * @param string $ontLineprofileName
     * @param string $ontSrvprofileName
     * @param string $description
     */
    public function createOnt($interfaceindex, $rawsn, $ontLineprofileName, $ontSrvprofileName, $description)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $ontId = null;
        foreach (range(0,127) as $n) {
            if (! empty($ontId)) continue;
            $result = @$session->get("{$this->mibs['hwGponDeviceOntSn']}.{$interfaceindex}.{$n}");

            if ($result === false) {
                $ontId = $n;
            }
        }

        if ($ontId === null) throw new \Exception("No available Indexes on this slot/port.");
        try {

            $session->set([
                "{$this->mibs['hwGponDeviceOntAuthMethod']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntSn']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntManagementMode']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntEntryStatus']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntLineProfName']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntServiceProfName']}.$interfaceindex.$ontId",
                "{$this->mibs['hwGponDeviceOntDespt']}.$interfaceindex.$ontId",
            ], [
                'i', 'x', 'i', 'i', 's', 's', 's'
            ], [
                1, // Auth by sn(1)  - Serial Number
                $rawsn,
                1, // omci(1)  - OMCI
                4, // createAndGo(4), destroy(6)
                $ontLineprofileName,
                $ontSrvprofileName,
                $description
            ]);

        } catch (\Throwable $e) {
            $session->close();
            $result = $this->checkExistSn($rawsn);
            if ($result != null) {
                @$this->removeServicePortsFor($result[0], $result[1]);
                @$this->removeOnt($result[0], $result[1]);
                throw new \Exception("This onu exists in {$result[0]}.{$result[1]}");
            }

            throw $e;
        }

        $session->close();

        return $ontId;
    }

    /**
     * @param  string $rawsn
     * @return array|null
     */
    public function checkExistSn($rawsn)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $session->valueretrieval = SNMP_VALUE_LIBRARY;
        $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;

        $result = (array) $session->walk($this->mibs['hwGponDeviceOntSn']);

        foreach ($result as $key => $value) {
            $snmpSn = (string) normalizeSnmp($value);
            $snmpRawsn = snToRawSN($snmpSn);
            if ($rawsn != $snmpRawsn) continue;
            $interfaceindex = $this->arrayLastElement($key,2);
            $onuindex = $this->arrayLastElement($key,1);
            return [$interfaceindex, $onuindex];
        }
    }

    public function swapOntSn($interfaceindex, $ontId, $rawsn)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        try {
            $session->set("{$this->mibs['hwGponDeviceOntSn']}.$interfaceindex.$ontId", 'x', $rawsn);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function removeOnt($interfaceindex, $ontId)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $this->setRowStatusRemove($session, "{$this->mibs['hwGponDeviceOntEntryStatus']}.$interfaceindex.$ontId");
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function deactivateOnt($interfaceindex, $ontId)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
              "{$this->mibs['hwGponDeviceOntControlActive']}.$interfaceindex.$ontId",
          ], [
              'i',
          ], [
              2,
          ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function activateOnt($interfaceindex, $ontId)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
              "{$this->mibs['hwGponDeviceOntControlActive']}.$interfaceindex.$ontId",
          ], [
              'i',
          ], [
              1,
          ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * Management vlan config-dhcp
     * interface gpon 0/1
     * ont ipconfig 0 1 dhcp vlan 10 priority 0
     * @param integer  $interfaceindex
     * @param integer  $ontId
     * @param integer  $mngVlan
     * @param integer $wanIndex
     * @param integer $configMode
     * @param integer $priority
     */
    public function addWanConnection($interfaceindex, $ontId, $vlan, $wanIndex = 0, $configMode = 1, $priority = 0)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $session->set([
                "{$this->mibs['hwGponDeviceOntIpConfigMode']}.$interfaceindex.$ontId.$wanIndex",
                "{$this->mibs['hwGponDeviceOntIpConfigVlan']}.$interfaceindex.$ontId.$wanIndex",
                "{$this->mibs['hwGponDeviceOntIpConfigPriority']}.$interfaceindex.$ontId.$wanIndex",
            ], [
                'i','i','i'
            ], [
                $configMode,
                $vlan,
                $priority
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

     public function configureOntInternetConfig($interfaceindex, $ontId, $wanIndex = 1)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
              "{$this->mibs['hwXponOntUsedInternetWanIpIndex']}.$interfaceindex.$ontId",
          ], [
              'i',
          ], [
              $wanIndex,
          ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }


        public function deleteOntInternetConfig($interfaceindex, $ontId, $wanIndex = 1)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
              "{$this->mibs['hwXponOntUsedInternetWanIpIndex']}.$interfaceindex.$ontId",
          ], [
              'i',
          ], [
              -1,
          ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    // 0=L3-ONT, 2=L2-ONT
      public function enableRouteOnEth($interfaceindex, $ontId, $ethIndex)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
                "{$this->mibs['hwXponOntPortCfgRouteSwitch']}.$interfaceindex.$ontId.47.$ethIndex",
            ], [
                'i',
            ], [
                1,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function disableRouteOnEth($interfaceindex, $ontId, $ethIndex)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
                "{$this->mibs['hwXponOntPortCfgRouteSwitch']}.$interfaceindex.$ontId.47.$ethIndex",
            ], [
                'i',
            ], [
                2,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function configHybridEthPort($interfaceindex, $onuindex, $vlans, $ethIndex)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        @$raw_vlans = $session->walk("{$this->mibs['hwGponDeviceOntPortVlanSVlan']}.$interfaceindex.$onuindex.47.$ethIndex");

        if($raw_vlans!=false)
        {
            foreach ($raw_vlans as $key => $value)
            {
                $vlan = clearSNMPResult($value);
                if (!in_array($vlan, $vlans))
                {
                    $this->setRowStatusRemove($session, "{$this->mibs['hwGponDeviceOntPortVlanRowStatus']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295");
                }
            }
        }
        try {
                $vlans = is_array($vlans) ? $vlans : [$vlans];
                foreach ($vlans as $vlan)
                {
                    $this->setRowStatusCreate($session, "{$this->mibs['hwGponDeviceOntPortVlanRowStatus']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295");
                    //@$session->set("{$this->mibs['hwGponDeviceOntPortVlanCfgType']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295", 'i', 2);
                    //@$session->set("{$this->mibs['hwGponDeviceOntPortVlanSVlan']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295", 'i', $vlan);
                    //@$session->set("{$this->mibs['hwGponDeviceOntPortVlanSPriPolicy']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295", 'i', 1);
                    //@$session->set("{$this->mibs['hwGponDeviceOntPortVlanSPri']}.$interfaceindex.$onuindex.47.$ethIndex.$vlan.0.4294967295", 'i', 0);
                }
            }
            catch (\Throwable $e)
            {
                $session->close();
                throw $e;
            }

        $session->close();

        return [
            'interfaceindex' => $interfaceindex,
            'onuindex' => $onuindex,
            'vlans' => $vlans,
            'ethIndex' => $ethIndex
        ];
    }

    /**
     * ont port native-vlan 0 1 eth 1 vlan 20 priority 0
     * if(onu==bridge) set native vlan to be default_data_vlan - foreach port
     * @param  integer $interfaceindex
     * @param  integer $ontId
     * @param  integer $vlan
     * @param  integer $ethIndex
     * @return void
     */

    public function createVlanOnEth($interfaceindex, $ontId, $vlan, $ethIndex)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $session->set([
                "{$this->mibs['hwGponDeviceOntEthernetVlanDefault']}.$interfaceindex.$ontId.$ethIndex",
                "{$this->mibs['hwGponDeviceOntEthernetVlanDefaultPriority']}.$interfaceindex.$ontId.$ethIndex",
            ], [
                'i',
                'i',
            ], [
                $vlan,
                0,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * TR 069 PRIFILE LIDHJA ME GENIEACS
     * interface gpon 0/1
     * ont tr069-server-config 0 1 profile-id 5
     * @param  integer $interfaceindex
     * @param  integer $ontId
     * @param  string $tr069ServerProfName
     * @return void
     */
    public function configureTr069Server($interfaceindex, $ontId, $tr069ServerProfName)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $session->set([
              "{$this->mibs['hwXponOntUsedTr069ServerProfName']}.$interfaceindex.$ontId",
          ], [
              's',
          ], [
              $tr069ServerProfName,
          ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

    }

    /**
     * @param  string|int $theindex
     * @param  string|int $onuindex
     *
     * @return void
     */
    public function removeServicePortsFor($theindex, $onuindex)
    {
        foreach ($this->getServicePorts($theindex, $onuindex) as $service_port) {
            @$this->removeMulticastVlanMember($service_port['service_port']);

            @$this->removeBtvIgmpUser($service_port['service_port']);
            @$this->removeServicePort($service_port['service_port']);
        }
    }

    public function getServicePorts($theindex, $onuindex)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $vlans = [];
        $raw_vlan = $session->walk("{$this->mibs['hwVlanIndex']}");
        foreach ($raw_vlan as $key => $value)
        {
            $vlans[] = clearSNMPResult($value);
        }


        $service_ports = [];
        foreach ($vlans as $value)
        {
            $service_port = $session->get("1.3.6.1.4.1.2011.5.14.5.5.1.7.{$theindex}.4.{$onuindex}.4294967295.4294967295.1.".(int)$value);
            $service_port = clearSNMPResult($service_port);

            if($service_port == "-1" || $service_port == false) continue;

            $service_port_download = $session->get("1.3.6.1.4.1.2011.5.14.5.2.1.21.{$service_port}");
            $service_port_download = clearSNMPResult($service_port_download);

            $service_port_upload = $session->get("1.3.6.1.4.1.2011.5.14.5.2.1.22.{$service_port}");
            $service_port_upload = clearSNMPResult($service_port_upload);

            $service_port = (int)$service_port - 1;


            $service_ports[] = [
                'vlan' => $value,
                'service_port' => $service_port,
                'service_port_download' => $service_port_download,
                'service_port_upload' => $service_port_upload
            ];
        }

        return $service_ports;
    }

    /**
     * @param  int $serviceIndex
     * @param  int $serviceDLIndex
     * @param  int $serviceULIndex
     *
     * @return void
     */
    public function updateServicePort($serviceIndex, $serviceDLIndex, $serviceULIndex)
    {
        $serviceIndex = $serviceIndex + 1;

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        try {
            $session->set([
                "{$this->mibs['hwExtSrvFlowReceiveTrafficDescrIndex']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowTransmitTrafficDescrIndex']}.$serviceIndex"
            ], [
                'i','i'
            ], [
                $serviceDLIndex,
                $serviceULIndex,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    /**
     * SERVICE PORT
     * service-port 7619 vlan 10 gpon 0/1/0 ont 1 gemport 1 multi-service user-vlan 10 tag-transform translate inbound traffic-table index 97 outbound traffic-table
     *
     * @param  int  $interfaceindex
     * @param  int  $ontId
     * @param  int  $vlan
     * @param  int  $serviceDLIndex
     * @param  int  $serviceULIndex
     * @param  integer $gemport
     * @return void
     */
    public function createServicePort($interfaceindex, $ontId, $vlan, $serviceDLIndex, $serviceULIndex, $gemport = 1)
    {
        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $serviceIndex = null;
        $result = @$session->get("{$this->mibs['hwExtSrvFlowIndexNext']}.0");
        if ($result !== false) {
            $serviceIndex = $result;
        }
        $frame = ($interfaceindex & bindec('00000001111110000000000000000000')) >> 19;
        $slot = ($interfaceindex & bindec('00000000000001111110000000000000')) >> 13;
        $port = ($interfaceindex & bindec('00000000000000000001111100000000')) >> 8;

        if ($serviceIndex === null) throw new \Exception("No available Indexes for service port.");
        try {
            $session->set([
                "{$this->mibs['hwExtSrvFlowPara1']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowPara2']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowPara3']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowPara4']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowPara5']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowParaType']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowVlanid']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowReceiveTrafficDescrIndex']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowTransmitTrafficDescrIndex']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowMultiServiceType']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowMultiServiceUserPara']}.$serviceIndex",
                "{$this->mibs['hwExtSrvFlowRowStatus']}.$serviceIndex",
            ], [
                'i','i','i',
                'i','i','i',
                'i','i','i',
                'i','i','i'
            ], [
                $frame,
                $slot,
                $port,
                $ontId,
                $gemport,
                4,
                $vlan,
                $serviceDLIndex,
                $serviceULIndex,
                1,
                $vlan,
                4
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return $serviceIndex - 1;
    }

    public function removeServicePort($servicePorts)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            foreach ((array)$servicePorts as $servicePort) {
                $servicePort = $servicePort +  1;
                $this->setRowStatusRemove($session, "{$this->mibs['hwExtSrvFlowRowStatus']}.$servicePort");
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function getOltVlan()
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $vlans = [];
            $indexes = @$session->walk($this->mibs['hwVlanIndex']);
            if ($indexes === false) return [];
            foreach ($indexes ?? [] as $index) {
                $vlans[] = [
                    'index' => $index,
                    'description' => @$session->get("{$this->mibs['hwVlanDescription']}.$index"),
                    'type' => @$session->get("{$this->mibs['hwVlanType']}.$index"),
                    'priority' => @$session->get("{$this->mibs['hwVlanPriority']}.$index"),
                    'status' => @$session->get("{$this->mibs['hwVlanRowStatus']}.$index"),
                    'attrib' => @$session->get("{$this->mibs['hwVlanAttrib']}.$index"),
                    'forwarding' => @$session->get("{$this->mibs['hwVlanForwarding']}.$index"),
                    "updated_at" => (string)now()
                ];
            }

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return $vlans;
    }

    public function createOltVlan($index, $description = null, $type = 7, $priority = 255, $attrib = 1, $forwarding = 1)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $description = $description ?: "ALBISMART-VLAN-{$index}";
        try {
            @$session->set([
                "{$this->mibs['hwVlanType']}.$index",
                "{$this->mibs['hwVlanRowStatus']}.$index"
            ], [
                'i', 'i'
            ], [
                $type, 4
            ]);

            @$session->set("{$this->mibs['hwVlanDescription']}.$index", 's', $description);
            @$session->set("{$this->mibs['hwVlanPriority']}.$index", 'i', $priority);
            @$session->set("{$this->mibs['hwVlanAttrib']}.$index", 'i', $attrib);
            @$session->set("{$this->mibs['hwVlanForwarding']}.$index", 'i', $forwarding);

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'index' => (string) $index,
            'description' => $description
        ];
    }

    public function readuplinks()
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $res = [];
        try {
            $vlans = @$session->walk("1.3.6.1.4.1.2011.5.6.1.1.1.3", true);
        } catch (\Throwable $th) {
            $session->close();
        }
        $session->close();
        $vlans = is_array($vlans) ? $vlans : [];
        foreach ($vlans as $vlan => $uplink) {
            $vlan = $this->arrayLastElement($vlan);
            $ports = str_split($uplink, 16);
            foreach ($ports as $row => $a) {
                $slotKey = -1;
                $b = str_split($a, 2);
                foreach ($b as $key => $value) {
                    foreach (array_reverse(str_split($this->hex2binString($value))) as $isSlotOpen) {
                        $slotKey++;
                        if ($isSlotOpen == '1') {
                            $res["0/$row/$slotKey"][] = $vlan;
                        }
                    }
                }
            }
        }

        return $res;
    }

    /**
     * @param  int $vlan
     * @param  int $frame
     * @param  int $slot
     * @param  int $port
     */
   public function configureUplink($vlan, $frame, $slot, $port)
    {
        $list = [];
        for ($i=0; $i < 26; $i++) {
            $slotKey = -1;
            $rows = [];
            for ($j=0; $j < 8; $j++) {
                $a = [];
                for ($k=0; $k < 8; $k++) {
                    $slotKey++;
                    if ($slot == $i && $slotKey == $port) {
                        $a[] = 1;
                    } else {
                        $a[] = 0;
                    }
                }
                $a = array_reverse($a);
                $rows[] = str_pad(dechex(bindec(implode('', $a))), 2, '0', STR_PAD_LEFT);
            }
            $list[] = implode('', $rows);
        }
        $list = implode('', $list);

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        try {
            @$session->set([
                "{$this->mibs['hwVlanPorts']}.{$vlan}",
                "{$this->mibs['hwVlanRowStatus']}.{$vlan}"
            ], [
                's', 'i'
            ], [
                $list, 4
            ]);
        } catch (\Throwable $th) {
            $session->close();
        }
        $session->close();
    }

    /**
     * @param  int $vlan
     * @param  int $frame
     * @param  int $slot
     * @param  int $port
     */
   public function undoUplink($vlan, $frame, $slot, $port)
   {
       $list = [];
       for ($i=0; $i < 26; $i++) {
           $slotKey = -1;
           $rows = [];
           for ($j=0; $j < 8; $j++) {
               $a = [];
               for ($k=0; $k < 8; $k++) {
                   $slotKey++;
                   if ($slot == $i && $slotKey == $port) {
                       $a[] = 1;
                   } else {
                       $a[] = 0;
                   }
               }
               $a = array_reverse($a);
               $rows[] = str_pad(dechex(bindec(implode('', $a))), 2, '0', STR_PAD_LEFT);
           }
           $list[] = implode('', $rows);
       }
       $list = implode('', $list);

       $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
       try {
           @$session->set([
               "{$this->mibs['hwVlanPorts']}.{$vlan}",
               "{$this->mibs['hwVlanRowStatus']}.{$vlan}"
           ], [
               's', 'i'
           ], [
               $list, 6
           ]);
       } catch (\Throwable $th) {
           $session->close();
       }
       $session->close();
   }


    public function createBtvIgmpUser($servicePort, $hwDslamNtvUserIndex = '4294967295')
    {
        $servicePort = $servicePort +  1;
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $session->set([
                "{$this->mibs['hwDslamNtvUserAuthority']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserMaxChannel']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserEnableLog']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserMaxBandWidth']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserQuickLeaveMode']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvReceiveGlobalLeave']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserFlowID']}.{$hwDslamNtvUserIndex}",
                "{$this->mibs['hwDslamNtvUserRowStatus']}.{$hwDslamNtvUserIndex}"
            ], [
                'i','i','i', 'u', 'i', 'i','i','i'
            ], [
                1,
                8,
                1,
                '4294967295',
                1,
                1,
                $servicePort,
                4
            ]);


        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function createMulticastVlanMember($servicePort)
    {
        $servicePort = $servicePort +  1;
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $array = @$session->walk($this->mibs['hwDslamNtvUserFlowID']);
        $portIndex = null;
        foreach ((array) $array as $key => $value) {
            if ($value == $servicePort) $portIndex = (int)$this->arrayLastElement($key);
        }
        if ($portIndex === null) return false;

        try {
            @$session->set("{$this->mibs['hwDslamNtvMVlanMemberStatus']}.{$portIndex}", 'i',1);
            @$session->set("{$this->mibs['hwDslamNtvMVlanMembershipStatus']}.39.{$portIndex}", 'i',1);
            @$session->set("{$this->mibs['hwDslamNtvMVlanMembershipStatus']}.239.{$portIndex}", 'i',2);
            // $session->set("{$this->mibs['hwDslamNtvMVlanMemberStatus']}.0", 'i',$portIndex);


        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }


    public function removeMulticastVlanMember($servicePort)
    {
        $servicePort = $servicePort +  1;
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);


        $array = @$session->walk($this->mibs['hwDslamNtvUserFlowID']);
        $portIndex = null;
        foreach ((array)$array as $key => $value) {
            if ($value == $servicePort) $portIndex = (int)$this->arrayLastElement($key);
        }
        if ($portIndex === null) return false;

        try {
            @$session->set("{$this->mibs['hwDslamNtvMVlanMemberStatus']}.{$portIndex}", 'i', 2);
            // $session->set("{$this->mibs['hwDslamNtvMVlanMemberStatus']}.0", 'i',$portIndex);


        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function removeBtvIgmpUser($servicePort)
    {
        $servicePort = $servicePort +  1;

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $array = @$session->walk($this->mibs['hwDslamNtvUserFlowID']);
        $portIndex = null;
        foreach ((array)$array as $key => $value) {
            if ($value == $servicePort) $portIndex = (int)$this->arrayLastElement($key);
        }
        if ($portIndex === null) return false;
        try {
            $this->setRowStatusRemove($session, "{$this->mibs['hwDslamNtvUserRowStatus']}.{$portIndex}");
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function removeOltVlan($index)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $this->setRowStatusRemove($session, "{$this->mibs['hwVlanRowStatus']}.$index");
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }


    public function hwSlotTable()
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $frame = 0;
        try {
            $hwSlotTable = [];
            $indexes = clearSNMPResult(@$session->walk($this->mibs['hwSlotIndex']));
            //dd($indexes);
            foreach ((array) $indexes as $index) {
                    $hwSlotType = clearSNMPResult(@$session->get("{$this->mibs['hwSlotType']}.$frame.$index"));
                    IF($hwSlotType=="148522" || $hwSlotType=="148654") $hwSlotType='H901GPHF';
                    IF($hwSlotType=="148504") $hwSlotType='H902MPLA';
                    IF($hwSlotType=="148526") $hwSlotType='H901PILA';

                    $hwSlotTypeName = clearSNMPResult(@$session->get("{$this->mibs['hwSlotTypeName']}.$frame.$index"));
                    $hwSlotWorkMode = clearSNMPResult(@$session->get("{$this->mibs['hwSlotWorkMode']}.$frame.$index"));
                    IF($hwSlotWorkMode=='255') { $hwSlotWorkMode='other';}
                    IF($hwSlotWorkMode=='1') { $hwSlotWorkMode='main';}
                    IF($hwSlotWorkMode=='2') { $hwSlotWorkMode='active';}


                    $hwSlotOperStatus = clearSNMPResult(@$session->get("{$this->mibs['hwSlotOperStatus']}.$frame.$index"));
                    IF($hwSlotOperStatus=='1') { $hwSlotOperStatus='online';}
                    IF($hwSlotOperStatus=='2') { $hwSlotOperStatus='normal';}
                    IF($hwSlotOperStatus=='3') { $hwSlotOperStatus='fault';}
                    IF($hwSlotOperStatus=='4') { $hwSlotOperStatus='forbidden';}
                    IF($hwSlotOperStatus=='5') { $hwSlotOperStatus='autofind';}
                    IF($hwSlotOperStatus=='6') { $hwSlotOperStatus='config';}
                    IF($hwSlotOperStatus=='7') { $hwSlotOperStatus='offline';}

                    $hwSlotPhySerialNum = clearSNMPResult(@$session->get("{$this->mibs['hwSlotPhySerialNum']}.$frame.$index"));
                    $hwSlotShutdownState = clearSNMPResult(@$session->get("{$this->mibs['hwSlotShutdownState']}.$frame.$index"));
                    IF($hwSlotShutdownState=='1') { $hwSlotShutdownState='powerOffState';}
                    IF($hwSlotShutdownState=='2') { $hwSlotShutdownState='powerOnState';}

                    $hwSlotTemprature = clearSNMPResult(@$session->get("{$this->mibs['hwSlotTemprature']}.$frame.$index"));
                    $hwSubslotPorts = clearSNMPResult(@$session->get("{$this->mibs['hwSubslotPorts']}.$frame.$index.65535"));
                    $hwSlotCreateTime = clearSNMPResult(@$session->get("{$this->mibs['hwSlotCreateTime']}.$frame.$index"));
                    $hwSlotVersion = clearSNMPResult(@$session->get("{$this->mibs['hwSlotVersion']}.$frame.$index"));

                $hwSlotTable[] = [
                    'index' => $index,
                    'hwSlotType' => $hwSlotType,
                    'hwSlotTypeName' => $hwSlotTypeName,
                    'hwSubslotPorts' => $hwSubslotPorts,
                    'hwSlotShutdownState' => $hwSlotShutdownState,
                    'hwSlotOperStatus' => $hwSlotOperStatus,
                    'hwSlotTemprature' => $hwSlotTemprature,
                    'hwSlotPhySerialNum' => $hwSlotPhySerialNum,
                    'hwSlotWorkMode' => $hwSlotWorkMode,
                    'hwSlotCreateTime' => $hwSlotCreateTime,
                    "updated_at" => (string)now(),
                    'hwSlotVersion' => $hwSlotVersion
                ];
            }

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return $hwSlotTable;
    }

     public function resetSlotAdminStatus($index)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $frame = 0;
        try {
            @$session->set("{$this->mibs['hwSlotAdminStatus']}.$frame.$index", 'i', 3);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
        return true;
    }

    public function modifyOntLineProfile($interfaceindex, $ontId, $newLineProfile)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        try {
            $oid = "{$this->mibs['hwGponDeviceOntLineProfName']}.$interfaceindex.$ontId";
            @$session->set($oid, 's', $newLineProfile);
            if ($session->get($oid) != $newLineProfile) {
                throw new \Exception("Update failed $newLineProfile might not exist.");
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function modifyOntServiceName($interfaceIndex, $ontId, $newServiceName)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            $oid = "{$this->mibs['hwGponDeviceOntServiceProfName']}.$interfaceIndex.$ontId";
            @$session->set($oid, 's', $newServiceName);
            if ($session->get($oid) != $newServiceName) {
                throw new \Exception("Update failed $newServiceName might not exist.");
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    public function checkRowStatus($session, $mib)
    {
        $status = 0;
        try {
            $status = (int)$session->get($mib);
        } catch (\Throwable $e) {}

        return in_array($status, [1,2,3]);
    }

    protected function arrayLastElement($string, $c = 1)
    {
        $e = explode(".", $string);
        return $e[count($e)-$c];
    }

    /**
     * @param  string $hex
     * @return string
     */
    public function hex2binString($hex)
    {
        return str_pad(base_convert($hex, 16, 2), 8, '0', STR_PAD_LEFT);
    }

    /**
     * @param  \App\AppModel $onu
     *
     * @return mixed
     */
    public function readLiveSignal($onu)
    {
        $onuindex = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;

        if(!isset($onuindex) || !isset($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        $status = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.$interfaceindex.$onuindex"));

        $rxOntSignal = "-";
        $rxOltSignal = "-";
        $ont_down_cause = "-";
        $lastDyingGaspTime="-";
        $catTVPower = "-";

        if($status == "1") {
            $rxOntSignal = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.$interfaceindex.$onuindex"));
            $rxOltSignal = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.$interfaceindex.$onuindex"));

            $rxOntSignal = (int)$rxOntSignal;
            $rxOltSignal = (int)$rxOltSignal;

            $catTVPower = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.51.1.7.$interfaceindex.$onuindex"));
            if(isset($catTVPower)) $catTVPower = (int)$catTVPower;
        } else {
            $lastDyingGaspTime = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.25.".$interfaceindex.".".$onuindex, 10000000, 2);
            $lastDyingGaspTime = clearSNMPResult($lastDyingGaspTime);
            $lastDyingGaspTime = str_replace(" ", "", $lastDyingGaspTime);
            $year = substr($lastDyingGaspTime, 0, 4);
            $year = hexdec($year);
            $fulldate = substr($lastDyingGaspTime, 4, 8);
            $fulldate = chunk_split($fulldate, 2, '|');
            $arr = explode('|', $fulldate);
            $date = null;
            foreach ($arr as $hexvalue) {
                $year .= " " . hexdec($hexvalue);
            }
            $lastDyingGaspTime = $year;

            $ont_down_cause = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.".$interfaceindex.".".$onuindex, 10000000, 2);
            $ont_down_cause = clearSNMPResult($ont_down_cause);
        }

        $cattv = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.9.".$interfaceindex."."."$onuindex"));

        return [
            "status" => (int)$status,
            "lastdowncause" => (int)$ont_down_cause,
            "lastDyingGaspTime" => $lastDyingGaspTime,
            "cattv" => (int)$cattv,
            "rxoltsignal" => (int)$rxOltSignal,
            "rxontsignal" => (int)$rxOntSignal,
            "cattvpower" => (int)$catTVPower
        ];


    }

    protected function getOnuIndexes($onu)
    {
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        $result = snmp2_real_walk($this->host, $this->writeCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", 100000, 2);
        $result = clearSNMPResult($result);

        $sn = $onu->sn;
        $rawsn = $this->snToRaw($sn);

        foreach ($result as $key => $value) {
            if($value == $rawsn) {
                $onuindex = $this->arrayLastElement($key);
                $interfaceindex = $this->arrayLastElement($key, 2);
                return [$interfaceindex, $onuindex];
            }
        }

        abort(422, "Couldn't find ONU index and Interface index!");
    }

    protected function snToRaw($sn)
    {
        $rawsn = bin2hex(substr($sn, 0, 4)).substr($sn, 4, 50);
        return (rtrim(chunk_split(substr($rawsn,-50),2,' '),' '))." ";
    }

    public function readUnconfiguredOnu($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        $data = [];
        $result = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.2.1.1.3.0", 1000000, 1));
        if(empty($result)) return [];
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        try {
            $result = snmp2_real_walk($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.52.1.2");
        } catch (\Throwable $e) {
            return [];
        }
        if(empty($result)) return [];
        foreach ($result as $key => $value) {
            $sn = normalizeSnmp($value);
            $rawsn = snToRawSN($sn);
            $interfaceindex = $this->arrayLastElement($key, 2);
            $onuindex = $this->arrayLastElement($key);

            try {
                $sv = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.52.1.10.$interfaceindex.$onuindex"));
                $sv = str_replace(" ", "", $sv);
                $sv = trim(hex2bin($sv));

            } catch (\Throwable $e) {
                continue;
            }
            if(empty($sv)) continue;

            $shelf_no = ( $interfaceindex & bindec('00000001111110000000000000000000') ) >> 19 ;
            $board = ( $interfaceindex & bindec('00000000000001111110000000000000') ) >> 13 ;
            $port = ( $interfaceindex & bindec('00000000000000000001111100000000') ) >> 8;
            $interfaceName = "GPON " . $shelf_no ."/" . $board ."/" . $port;

            $interfaceAlias = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.2.1.31.1.1.1.18.$interfaceindex"));

            $type = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.52.1.11.$interfaceindex.$onuindex", 5000000, 2));
            $type = @trim(hex2bin(str_replace([" ", "\n"], "", $type)));
            if(Str::startsWith($type, ["0", "1", "2", "4", "5"])) $type = "HG8".$type;
            $type = empty($type) ? 'Generic' : $type;
            $type = preg_replace('/[^A-Za-z0-9 \-_]/', '', $type);

            $hwmodel = normalizeSnmp(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.52.1.9.$interfaceindex.$onuindex", 5000000, 2));

            $data[] = [
                "sn" => $sn,
                "rawsn" => $rawsn,
                "interfaceindex" => $interfaceindex,
                "interfacename" => $interfaceName,
                "interfacealias" => $interfaceAlias,
                "shelf_no" => $shelf_no,
                "board" => $board,
                "port" => $port,
                "type" => $type,
                "softwareversion" => $sv,
                "hwmodel" => trim(str_replace(" ", "", $hwmodel)),
                "olt" => [
                    "from" => "backbone/olts",
                    "name" => $olt->name,
                    "value" => $olt->id
                ]
            ];

        }

        return $data;
    }

    public function readOnuSnmp($onu)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $onuindex = $onu->onuindex;
        $theindex = $onu->interfaceindex;

        if(!isset($onuindex) || !isset($theindex)) {
            [$theindex, $onuindex] = $this->getOnuIndexes($onu);
        }
        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        //$olt_ip = $onu->olt_ip;
        //$olt_model = $onu->model;
        //$olt_name = $onu->name;

        $olt_uptime = @snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.2.1.1.3.0", 10000000, 2);

        $olt_uptime = clearSNMPResult($olt_uptime);

        $type = @snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.2.1.31.1.1.1.1.".$theindex, 10000000, 2);
        $type = clearSNMPResult($type);
        $shelf_no = ( $theindex & bindec('00000001111110000000000000000000') ) >> 19 ;
        $board = ( $theindex & bindec('00000000000001111110000000000000') ) >> 13 ;
        $port = ( $theindex & bindec('00000000000000000001111100000000') ) >> 8;


        $description = $type;
        $type = Str::before($type, " ");

        $alias = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['ifalias'].".".$theindex, 10000000, 2);
        $alias = clearSNMPResult($alias);

        $adminstatus = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['adminstatus'].".".$theindex, 10000000, 2);
        $adminstatus = clearSNMPResult($adminstatus);

        $ponstatus = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['ponstatus'].".".$theindex, 10000000, 2);
        $ponstatus = clearSNMPResult($ponstatus);

        //$rangemin = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['rangemin'].".".$theindex, 10000000, 2);
        //$rangemin = clearSNMPResult($rangemin);

        //$rangemax = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['rangemax'].".".$theindex, 10000000, 2);
        //$rangemax = clearSNMPResult($rangemax);
        $rangemin = 0;
        $rangemax = 20;

        $txpower = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['txpower'].".".$theindex, 10000000, 2);
        $txpower = clearSNMPResult($txpower);

        $onu_qty_in_interface = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['hwGponDeviceOltControlOntNum'].".".$theindex, 10000000, 2);
        $onu_qty_in_interface = clearSNMPResult($onu_qty_in_interface);
        $ont_registered_in_interface = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.".$theindex.".".$onuindex, 10000000, 2);

        /*$vlans = null;
        $raw_vlan = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.5.6.1.1.1.2", 10000000, 2);
        foreach ( $raw_vlan as $key => $value)
        {
            $vlans[] = arrayLastElement($key);
        }
        */

        $onu_data = null;
        if($ont_registered_in_interface != false) {
            foreach ( $ont_registered_in_interface as $key => $value) {
                $onuindex = arrayLastElement($key);

                $sn = normalizeSnmp($value);

                $rawsn = snToRawSN($sn);


                $ont_description = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9.".$theindex.".".$onuindex, 10000000, 2);
                if (Str::of($ont_description)->startsWith('Hex-STRING:')) {
                    $ont_description = $this->hexToString(clearSNMPResult($ont_description));
                } else {
                    $ont_description = clearSNMPResult($ont_description);
                }

                $ont_type = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.8.".$theindex.".".$onuindex, 10000000, 2);
                $ont_type = clearSNMPResult($ont_type);

                $ont_profile = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.7.".$theindex.".".$onuindex, 10000000, 2);
                $ont_profile = clearSNMPResult($ont_profile);

                /* $ont_main_vlan = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.49.1.8.". $theindex.".". $onuindex, 10000000, 2);
                $ont_vlans = null;
                if($ont_main_vlan!=false)
                {
                    foreach($ont_main_vlan as $key => $value)
                    {     //$vlan_index = arrayLastElement($key);

                            $ont_vlans[] = [
                            //'vlan_index' => $vlan_index,
                            'vlan_id' => clearSNMPResult($value)
                            ];
                    }
                    }
                    */

                $ontRegisterInfoUpTime = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.101.1.6.". $theindex.".". $onuindex, 10000000, 2);
                $ont_logs = null;
                if ($ontRegisterInfoUpTime != false) {
                    $i = 0;
                    foreach($ontRegisterInfoUpTime as $key => $value) {
                        $log_index = arrayLastElement($key);
                        if($value=="\"\"") { continue; }
                        $downtime = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.101.1.7.". $theindex.".". $onuindex.".".$log_index, 10000000, 2));

                        $downcause = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.101.1.8.". $theindex.".". $onuindex.".".$log_index, 10000000, 2));

                        if ($downcause=="2") $downcause = "LOS";
                        if ($downcause=="3") $downcause = "Off or Power failure";
                        if ($downcause=="255") $downcause = "Online";

                        $ont_logs[] = [
                            'log_index' => $log_index,
                            'uptime' => clearSNMPResult($value),
                            'downtime' => $downtime,
                            'downcause' => $downcause,
                        ];
                    }
                }

                $ont_raw_ethernet_vlans = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.7.". $theindex.".". $onuindex, 10000000, 2);
                $ethernetports = null;
                if($ont_raw_ethernet_vlans!=false) {
                    foreach($ont_raw_ethernet_vlans as $key => $value) {
                        $ethernet_index = arrayLastElement($key);

                        $ethernetNegotiationMode = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.3.". $theindex.".". $onuindex.".".$ethernet_index, 10000000, 2));
                        if ($ethernetNegotiationMode == "1") $ethernetNegotiationMode = "half(1)";
                        if ($ethernetNegotiationMode == "2") $ethernetNegotiationMode = "full(2)";
                        if ($ethernetNegotiationMode == "3") $ethernetNegotiationMode = "autoneg(3)";
                        if ($ethernetNegotiationMode == "4") $ethernetNegotiationMode = "autohalf(4)";
                        if ($ethernetNegotiationMode == "5") $ethernetNegotiationMode = "autofull(5)";
                        if ($ethernetNegotiationMode == "-1") $ethernetNegotiationMode = "Invalid";

                        $ethSpeed = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.4.". $theindex.".". $onuindex.".".$ethernet_index, 10000000, 2));

                        if ($ethSpeed == "1") $ethSpeed = "speed10M(1)";
                        if ($ethSpeed == "2") $ethSpeed = "speed100M(2)";
                        if ($ethSpeed == "3") $ethSpeed = "speed1000M(3)";
                        if ($ethSpeed == "4") $ethSpeed = "autoneg(4)";
                        if ($ethSpeed == "5") $ethSpeed = "autospeed10M(5)";
                        if ($ethSpeed == "6") $ethSpeed = "autospeed100M(6)";
                        if ($ethSpeed == "7") $ethSpeed = "autospeed1000M(7)";
                        if ($ethSpeed == "-1") $ethSpeed = "Invalid";

                        $ethernetOperateStatus = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.5.". $theindex.".". $onuindex.".".$ethernet_index, 10000000, 2));


                        $ethPortType = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.21.". $theindex.".". $onuindex.".".$ethernet_index, 10000000, 2));
                        if ($ethPortType == "34") $ethPortType = "GE";
                        if ($ethPortType == "24") $ethPortType = "FE";
                        if ($ethPortType == "47") $ethPortType = "ETH";
                        if ($ethPortType == "50") $ethPortType = "IPHOST";
                        if ($ethPortType == "-1") $ethPortType = "Invalid";



                        $ethOnlineState = clearSNMPResult(@snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.22.". $theindex.".". $onuindex.".".$ethernet_index, 10000000, 2));

                        if ($ethOnlineState == "1") $ethOnlineState = "LinkUp";
                        if ($ethOnlineState == "2") $ethOnlineState = "LinkDown";
                        if ($ethOnlineState == "-1") $ethOnlineState = "Invalid";

                        $ethernetports[] = [
                            'index' => $ethernet_index,
                            'vlan_id' => clearSNMPResult($value),
                            'status' => $ethernetOperateStatus,
                            'ethernetNegotiationMode' => $ethernetNegotiationMode,
                            'ethPortType' => $ethPortType,
                            'ethSpeed' => $ethSpeed,
                            'ethOnlineState' => $ethOnlineState
                        ];
                    }
                }

                $ipConfigMode = @snmp2_real_walk($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.49.1.1.". $theindex.".". $onuindex, 10000000, 2);
                $ipConfigInfo = null;
                if($ipConfigMode!=false) {
                    foreach($ipConfigMode as $key => $value) {
                        $ip_index = arrayLastElement($key);

                        $ipAddress = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.49.1.2.". $theindex.".". $onuindex.".".$ip_index, 10000000, 2); //hwGponDeviceOntIpAddress

                        $ipConfigInfo[] = [
                            'ipIndex' => $ip_index,
                            'ipConfigMode' => clearSNMPResult($value),
                            'ipAddress' => clearSNMPResult($ipAddress),
                            'name' => "IP_WAN",
                            'connection_Status' => "Connected",
                            'uptime'=> "0h 0m 0s",
                            'nat_enabled' => false,
                            'vlan_id' => "1",
                            'subnet_mask' => "255.255.248.0",
                            'default_gateway' => "0.0.0.0",
                            'dns_servers' => "1.1.1.1,8.8.8.8",
                            'mac_address' => "00:11:22:33:44:55",
                            'max_mtu' => "1500",
                            'ipv6Address' => "0.0.0.0",
                        ];
                    }
                }

                /* $service_ports=null;
                foreach ( $vlans as $value)
                {
                    $service_port = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.5.14.5.5.1.7.".$theindex.".4.".$onuindex.".4294967295.4294967295.1.".(int)$value, 10000000, 2);
                    $service_port = clearSNMPResult($service_port);

                    if($service_port=="-1" || $service_port==false) continue;

                    $service_port_download = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.5.14.5.2.1.21.".$service_port, 10000000, 2);
                    $service_port_download = clearSNMPResult($service_port_download);

                    $service_port_upload = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.5.14.5.2.1.22.".$service_port, 10000000, 2);
                    $service_port_upload = clearSNMPResult($service_port_upload);

                    $service_port = (int)$service_port - 1;


                    $service_ports[] = [
                        'vlan' => $value,
                        'service_port' => $service_port,
                        'service_port_download' => $service_port_download,
                        'service_port_upload' => $service_port_upload
                    ];
                }
                */

                //$tv = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.9.".$theindex."."."$onuindex"));

                $ont_status = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.".$theindex.".".$onuindex, 10000000, 2);
                $ont_status = clearSNMPResult($ont_status);

                //$lastDyingGaspTime = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.25.".$theindex.".".$onuindex, 10000000, 2);
                //$lastDyingGaspTime = clearSNMPResult($lastDyingGaspTime);

                //$ont_down_cause = null;
                //$rxOltSignal = null;
                //$rxOntSignal = null;
                //$catTVPower = null;
                $ont_distance =null;
                $ont_temperature =null;
                $macAddresses = null;
                $OntOpticalDdmVoltage = null;

                if($ont_status == "1") {

                $ont_distance = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.20.".$theindex.".".$onuindex, 10000000, 2);
                $ont_distance = clearSNMPResult($ont_distance);

                $ont_temperature = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1.".$theindex.".".$onuindex, 10000000, 2);
                $ont_temperature = clearSNMPResult($ont_temperature);

                //$rxOltSignal = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.".$theindex.".".$onuindex, 10000000, 2);
                //$rxOltSignal = clearSNMPResult($rxOltSignal);
                //$rxOltSignal = ((int)$rxOltSignal - 10000) / 100;

                //$rxOntSignal = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.".$theindex."."."$onuindex"));
                //$rxOntSignal = (int)$rxOntSignal / 100;

                //$catTVPower = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.7.".$theindex."."."$onuindex"));

                //$catTVPower = (int)$catTVPower / 100;

                $macAddresses = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.21.".$theindex."."."$onuindex"));

                $OntOpticalDdmVoltage = clearSNMPResult(snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.5.".$theindex."."."$onuindex"));
            }

            //else {
            //    $ont_down_cause = @snmp2_get($this->host, $this->writeCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.".$theindex.".".$onuindex, 10000000, 2);
            //    $ont_down_cause = clearSNMPResult($ont_down_cause);
            //}

                $onu_data[] = [
                    'interfaceindex' => $theindex,
                    'onuindex' => $onuindex,
                    'sn' => (string)$sn,
                    'rawsn' => (string)$rawsn,
                    'ont_description' => $ont_description,
                    'ont_type' => $ont_type,
                    'ont_profile' => $ont_profile,
                    //'ont_vlans' => $ont_vlans,
                    //'service_ports' => $service_ports,
                    'ethernetports' => $ethernetports,
                    'ipConfigInfo'=> $ipConfigInfo,
                    //'cattv' => $tv,
                    //'ont_status' => $ont_status,
                    //'ont_down_cause' => $ont_down_cause,
                    //'rxoltsignal' => $rxOltSignal,
                    //'rxontsignal' => $rxOntSignal,
                    //'catTVPower' => $catTVPower,
                    'ont_temperature' => $ont_temperature,
                    'ont_distance' => $ont_distance,
                    'macAddresses' => $macAddresses,
                    'OntOpticalDdmVoltage' => $OntOpticalDdmVoltage/100,
                    'uptime' => "0h 0m 0s",
                    'outage_score' => "99%",
                    'cpu_usage' => "1%",
                    'throu' => "1%",
                    'memory_usage' => "1%",
                    'throughput_rx' => "1.66 kbps",
                    'throughput_tx' => "2.66 kbps",
                    'experience' => "100%",
                    // 'lastDyingGaspTime' => $lastDyingGaspTime,
                ];
            }
        }

        $ponuptime = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['ponuptime'].".".$theindex, 10000000, 2);
        $ponuptime = clearSNMPResult($ponuptime);
        $ponuptime = Str::between($ponuptime, "(", ")");
        $ponuptime = readableSeconds(substr($ponuptime, 0, -2));

        $data[] = [
            //"olt_name" =>$olt_name,
            //"olt_model" =>$olt_model,
            //"olt_ip" =>$olt_ip,
            "description" => $description,
            "alias" => $alias,
            "type" => $type,
            'olt_uptime' => $olt_uptime,
            "index" =>$theindex,
            "shelf_no" => $shelf_no,
            "board" => $board,
            "port" => $port,
            "ponuptime" => $ponuptime,
            "rangemin" => $rangemin,
            "rangemax" => $rangemax,
            "adminstatus" => $adminstatus,
            "status" => $ponstatus,
            "txpower" => (int)$txpower/100,
            "onu_qty_in_interface" => $onu_qty_in_interface,
            "ont_registered_in_interface" => $onu_data,
            "ont_logs" => $ont_logs ?? [],
            "updated_at" => (string)now()
        ];
        return $data;
    }

    /**
     * @return void
     */
    public function oltUptime()
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);


        $uptime = @snmp2_get($this->host, $this->writeCommunity, ".1.3.6.1.2.1.1.3.0", 5000000, 1);
        $uptime = clearSNMPResult($uptime);
        $uptime = Str::between($uptime, "(", ")");
        $uptime = readableSeconds($uptime);
        return $uptime;
    }

    /**
     * @param  string $theindex
     *
     * @return void
     */
    public function ponUptime($theindex)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $ponuptime = @snmp2_get($this->host, $this->writeCommunity, $this->mibs['ponuptime'].".".$theindex, 5000000, 1);
        $ponuptime = clearSNMPResult($ponuptime);
        $ponuptime = Str::between($ponuptime, "(", ")");
        $ponuptime = readableSeconds(substr($ponuptime, 0, -2));
        return $ponuptime;
    }

    public function hexToString($hex)
    {
        $hex = str_replace([' ', "\r", "\n"], '', $hex);
        return hex2bin($hex);
    }

    public function reboot($onu)
    {
        $onuindex = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        try {
            //  $interfaceName = clearSNMPResult(snmp2_set($host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.2.$interfaceindex.$onuindex", "i", 1));
            @snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.2.$interfaceindex.$onuindex", "i", 1);
            @snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.9.1.2.$interfaceindex.$onuindex", "i", 1);
            @snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.9.1.3.$interfaceindex.$onuindex", "i", 1);

        } catch (\Throwable $e) {
            abort(422, "Could not reboot the ONU!");
        }

        return true;
    }

    public function factoryReset($onu)
    {
        $onuindex = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        try {
            $interfaceName = clearSNMPResult(snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.9.1.1.$interfaceindex.$onuindex", "i", 1));
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * @param  \App\AppModel $olt
     * @param  \App\AppModel $onu
     * @param  \App\AppModel $product
     * @param  array         $data
     *
     * @return void
     */
    public function provision(AppModel $olt, AppModel $onu, $data = [])
    {
        $customer = $onu->getLoadedRelation("customer", true);
        abort_if(empty($customer), 422, "Customer not found!");

        $subscription = $onu->getLoadedRelation("subscription", true);
        abort_if(empty($subscription), 422, "Subscription not found!");

        $deposit = $onu->getLoadedRelation("deposit", true);
        abort_if(empty($deposit), 422, "Deposit not found!");

        $service = model("crm/services")->find($subscription->content[0]['snapshot']['id'] ?? null);
        abort_if(empty($service), 422, "Service not found!");

        $username = $subscription->fresh()->readonly['pppoe']['user'] ?? null;
        $password = $subscription->fresh()->readonly['pppoe']['pass'] ?? null;

        $vlans = collect($olt->configurations['vlan'] ?? []);

        $type = $customer->getCollectionName() == 'crm/residentials' ? 'residentials' : 'businesses';
        $defaultDataVlan = $vlans->where('default_vlan', true)->whereIn('data_customer_type', [$type, 'all', null])->first()['index'] ?? null;
        abort_if(empty($defaultDataVlan), 422, "There is no default Data Vlan configured in this OLT!");

        $defaultVoipVlan = $vlans->firstWhere('default_for_voip', true)['index'] ?? null;

        $defaultMngVlan = $vlans->firstWhere('default_for_mgmt', true)['index'] ?? null;
        abort_if(empty($defaultMngVlan), 422, "There is no default MNG Vlan configured in this OLT!");

        $defaultIPTV = $vlans->firstWhere('default_for_iptv', true)['index'] ?? null;

        $vlans = $olt->configurations['vlan'] ?? [];

        $onu->fill([
            "pppoe_username" => $username ?? null,
            "pppoe_password" => $password ?? null,
            "vlans" => [$defaultDataVlan],
            "provisionConfig" => [
                "defaultvoipvlan" => $defaultVoipVlan ?? null,
                "defaultDataVlan" => $defaultDataVlan ?? null,
                'defaultIPTV' => $defaultIPTV,
                'defaultmngvlan' => $defaultMngVlan
            ]
        ])->saveQuietly();

        $product = $this->findProduct($deposit, $onu->type);

        $onuTypeData = collect($olt->configurations['srvProfileOnt'] ?? [])->firstWhere('model', $product->model);
        if(empty($onuTypeData) || empty($onuTypeData['capability'])) {
            \App\Repositories\Action::dispatchNow("warehouseproductcreated", ["model" => $product, "olt" => $olt]);
            $olt = $olt->fresh();
            $onuTypeData = collect($olt->configurations['srvProfileOnt'] ?? [])->firstWhere('model', $product->model);
        }

        abort_if(empty($onuTypeData), 422, "Could not fetch ONU Type data from OLT!");

        $config_method = $onu->config_method ?: 'omci';
        if ($onu->config_method == null && $product->model == 'EG8145V5') $config_method = 'tr069';
        if ($onu->config_method == null && in_array(strtolower($product->model), ['innboxg92', 'innboxg93t'])) $config_method = 'tr069';

        $eth = $onuTypeData['ethernetPorts'];

        $capability = $onu->configured_as;
        if ($capability == 'Router') {
            $capability = 'bridging/routing';
        }
        elseif ($capability == 'Bridge') {
            $capability = 'bridging';
        } else {
            $capability = $product->integrations['internet']['onu_type']['capability'];
        }

        $neighbourhoods = getCustomersCoverage($customer, false)['neighbourhoods'] ?? '';
        $name = $customer->index."_".str_replace(" ", "_", getFullName($customer)).'_'.str_replace(" ", "_", $neighbourhoods);

        if (! empty($onu->ontLineprofileName)) {
            $ontLineprofileName = $onu->ontLineprofileName;
        } elseif (($product->integrations['internet']['onu_type']['allow_custom_profile'] ?? false) && ! empty($product->integrations['internet']['onu_type']['custom_line_profile_name'])) {
            $ontLineprofileName = $product->integrations['internet']['onu_type']['custom_line_profile_name'];
        } else {
            $ontLineprofileName = $olt['configurations']['ontLineProfile'][0]['name'] ?? '';
        }

        $type = $onu->type;
        if (requestFor()->id == '63c54151e7cf4a19887fa249' && $type == 'HG8242') {
            $type = $customer->getCollectionName() == 'crm/businesses' ? 'BUSINESS_HG8242' : 'RESIDENTIAL_HG8242';
        }

        // netplus to change the type
        if (requestFor()->id == '6500fff0e7cf4a780036c964' && ($type == 'WIR005ACRF' || $type == 'WIR001XRF')) {
            $type = 'srv-profile_default_0';
        }

        $ontId = $this->createOnt(
            $onu->interfaceindex,
            $onu->rawsn,
            $ontLineprofileName,
            $type,
            $name
        );

        if ($type != 'srv-profile_default_0' && $type != 'Fast5655v2AC') {
            $this->addWanConnection($onu->interfaceindex, $ontId, $defaultMngVlan,);
        }

        $isPppoe = in_array("PPPOE", ($deposit->content[0]['snapshot']['tags'] ?? []));
        if (! $isPppoe && $config_method == 'omci') {
            @$this->addWanConnection($onu->interfaceindex,$ontId,$defaultDataVlan,1,1,0);
            @$this->configurePolicyRouteProfile($onu->interfaceindex,$ontId, "albismart");
            @$this->configureOntInternetConfig($onu->interfaceindex,$ontId, 1);
            @$this->configureWanConfig($onu->interfaceindex,$ontId, "albismart");
        }

        $profileNameTr069 = $olt['configurations']['tr069OltProfiles'][0]['profileNameTr069'] ?? '';

        // avoid creating the tr069 server profile for WirKos Onts
        if ($type != 'srv-profile_default_0' && $type != 'Fast5655v2AC') {
            @$this->configureTr069Server($onu->interfaceindex, $ontId, $profileNameTr069);
        }

        [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($olt, $service, null, $data);

        $serviceDLIndex = $dlSelected['index'];
        $serviceULIndex = $ulSelected['index'];

        if ($capability != "bridging/routing") {
            for ($i = 1; $i <= $eth; $i++) {
                $newEthVlan = ($onu->service_port_configs["ethernet$i"] ?? null);
                @$this->createVlanOnEth($onu->interfaceindex, $ontId, $newEthVlan ?: $defaultDataVlan, $i);
            }
        } else {
            for ($i = 1; $i <= $eth; $i++) {
                if ($newEthVlan = ($onu->service_port_configs["ethernet$i"] ?? null)) {
                    @$this->createVlanOnEth($onu->interfaceindex, $ontId, $newEthVlan, $i);
                }

            }
        }

        $service_ports = [];

        @$this->activateOnt($onu->interfaceindex, $ontId);
        if ($type != 'srv-profile_default_0') {
            $service_ports[] = $this->createServicePortForVlan($olt, 'mng', $onu->interfaceindex, $ontId, $defaultMngVlan, $dlSelected, $ulSelected);
        }

        if (($onu->service_port_configs['voip_service'] ?? true) && ! empty($defaultVoipVlan)) {
            $service_ports[] = $this->createServicePortForVlan($olt, 'voip', $onu->interfaceindex, $ontId, $defaultVoipVlan, $dlSelected, $ulSelected);
            // if (requestFor()->id == '5f3fc202e7cf4a3bce3823aa') {
                $this->addWanConnection($onu->interfaceindex,$ontId,$defaultVoipVlan,2,1,0);
            // }

            try {
                $this->provisionAllVoice($olt, $onu, $ontId);
            } catch (\Throwable $th) {
                report($th);
            }

            if (requestFor()->id == '63c54151e7cf4a19887fa249') {
                // sip secondary server
                @snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.36.11.17.1.6.{$onu->interfaceindex}.$ontId.1", 's', '10.240.67.100');
                // sip secondary port
                @snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.36.11.17.1.7.{$onu->interfaceindex}.$ontId.1", 'i', 5060);
            }
        }

        if (($onu->service_port_configs['iptv_service'] ?? true) && ! empty($defaultIPTV)) {
            $service_port = $this->createServicePortForVlan($olt, 'iptv', $onu->interfaceindex, $ontId, $defaultIPTV, $dlSelected, $ulSelected);
            $service_ports[] = $service_port;

            // comment out from A.Gashi just for testing purposes.
            //if ($config_method == 'omci') {
                $newEthVlan = ($onu->service_port_configs["ethernet3"] ?? null);
                @$this->createVlanOnEth($onu->interfaceindex, $ontId, $newEthVlan ?: $defaultIPTV, 3);
                $newEthVlan = ($onu->service_port_configs["ethernet4"] ?? null);
                @$this->createVlanOnEth($onu->interfaceindex, $ontId, $newEthVlan ?: $defaultIPTV, 4);
            //}

            @$this->createBtvIgmpUser($service_port['service_port']);
            @$this->createMulticastVlanMember($service_port['service_port']);

        }

        if (($onu->service_port_configs['data_service'] ?? true)) {
            $service_ports[] = $this->createServicePortForVlan($olt, 'data', $onu->interfaceindex, $ontId, $defaultDataVlan, $dlSelected, $ulSelected);
        }

        $vlansToCreate = collect([
            ($onu->service_port_configs['ethernet1'] ?? null),
            ($onu->service_port_configs['ethernet2'] ?? null),
            ($onu->service_port_configs['ethernet3'] ?? null),
            ($onu->service_port_configs['ethernet4'] ?? null)
        ])->unique()->filter()->values()->all();

        foreach ($vlansToCreate as $newVlanFromAPI) {
            $service_ports[] = $this->createServicePortForVlan($olt, 'data', $onu->interfaceindex, $ontId, $newVlanFromAPI, $dlSelected, $ulSelected);
        }

        return [
            "onuindex" => (string)$ontId,
            "downloadindex" => $serviceDLIndex,
            "uploadindex" => $serviceULIndex,
            "vlans" => [$defaultDataVlan],
            "pppoe_username" => $username ?? null,
            "pppoe_password" => $password ?? null,
            'service_ports' => $service_ports,
            'config_method' => $config_method,
            "provisionConfig" => [
                "capability" => $capability,
                "trServerProfile" => $profileNameTr069,
                "defaultmngvlan" => $defaultMngVlan ?? null,
                "defaultvoipvlan" => $defaultVoipVlan ?? null,
                "defaultDataVlan" => $defaultDataVlan ?? null,
                'defaultIPTV' => $defaultIPTV,
            ]
        ];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  string $service_type
     * @param  int $interfaceindex
     * @param  int $ontId
     * @param  int $vlanID
     * @param  int $download
     * @param  int $upload
     * @param  int $gemport
     *
     * @return array
     */
    public function createServicePortForVlan($olt, $service_type, $interfaceindex, $ontId, $vlanID, $download, $upload, $gemport = 1)
    {
        $vlans = $olt->configurations['vlan'] ?? [];
        abort_if(
            ! empty($vlanID) && ! collect($vlans)->firstWhere('index', $vlanID),
            422,
            "This VLAN [{$vlanID}] does not exist in the OLT. Please go to the OLT -> Manage -> VLANS -> Add the VLAN in order to be able to assign it to this ONU."
        );
        $defaultVlanDownload = null;
        $defaultVlanUpload = null;

        foreach ($vlans as $vValue) {
            if($vValue['index'] == $vlanID) {
                $defaultVlanDownload = $vValue['download'] ?? null;
                $defaultVlanUpload = $vValue['upload'] ?? null;
                break;
            }
        }

        [$defaultVlanDownload, $defaultVlanUpload] = $this->getIpTrafficTableForVlan($olt, $vlanID, $defaultVlanDownload, $defaultVlanUpload);
        $dlSelected = $defaultVlanDownload ?: $download;
        $ulSelected = $defaultVlanUpload ?: $upload;
        $service_port = $this->createServicePort($interfaceindex, $ontId, $vlanID, $dlSelected['index'], $ulSelected['index'], $gemport);
        return [
            'vlan' => $vlanID,
            'service_port' => $service_port,
            'service_type' => $service_type,
            'service_port_download' => $dlSelected['name'],
            'service_port_upload' => $ulSelected['name']
        ];
    }

    /**
     * @param  \App\AppModel|null $service
     * @param  int
     * @return array
     */
    protected function getSelectedTraficTable($olt, $service = null, $vlanID = null, $data = [])
    {
        $dlSelected = null;
        $ulSelected = null;

        if (! empty($data['downloadName']) || ! empty($data['uploadName'])) {

            $table = collect($this->getIpTrafficTable());

            if (! empty($data['downloadName'])) {
                $dlSelected = $table->firstWhere('name', $data['downloadName']);
            }

            if (! empty($data['uploadName'])) {
                $ulSelected = $table->firstWhere('name', $data['uploadName']);
            }
        }

        if (! empty($vlanID)) {
            $defaultVlanDownload = null;
            $defaultVlanUpload = null;
            $vlans = $olt->configurations['vlan'] ?? [];
            foreach ($vlans as $vValue) {
                if($vValue['index'] == $vlanID) {
                    $defaultVlanDownload = $vValue['download'] ?? null;
                    $defaultVlanUpload = $vValue['upload'] ?? null;
                    break;
                }
            }

            [$defaultVlanDownload, $defaultVlanUpload] = $this->getIpTrafficTableForVlan($olt, $vlanID, $defaultVlanDownload, $defaultVlanUpload);
            $dlSelected = $defaultVlanDownload ?: $dlSelected;
            $ulSelected = $defaultVlanUpload ?: $ulSelected;
        }


        if (empty($dlSelected) || empty($ulSelected)) {
            $tableSelected = $this->getIpTrafficTableForService($olt, $service);
            if (empty($dlSelected)) $dlSelected = $tableSelected['download'];
            if (empty($ulSelected)) $ulSelected = $tableSelected['upload'];
        }

        return [$dlSelected, $ulSelected];
    }

    /**
     * @param  int $vlanID
     * @param  int $downloadRate
     * @param  int $uploadRate
     *
     * @return void
     */
    public function getIpTrafficTableForVlan($olt, $vlanID, $downloadRate, $uploadRate)
    {
        if (empty($downloadRate) || empty($uploadRate)) {
            return [null, null];
        }

        $ipTrafficTable = $olt['configurations']['ipTrafficTable'] ?? [];

        $table = collect($ipTrafficTable)->firstWhere('service_id', "defaultvlan-{$vlanID}");

        if (empty($table)) {
            $name = "defaultvlan-{$vlanID}";


            $downloadRate = (int)($downloadRate / 1000);
            $uploadRate = (int)($uploadRate / 1000);

            try {
                $table = ['service_id' => "defaultvlan-{$vlanID}"];
                $table['download'] = $this->createOneIpTrafficTable(
                    $name . '-DL',
                    $downloadRate,
                    $downloadRate,
                    $downloadRate,
                    $downloadRate
                );
                $table['upload'] = $this->createOneIpTrafficTable(
                    $name . '-UL',
                    $uploadRate,
                    $uploadRate,
                    $uploadRate,
                    $uploadRate
                );
            } catch (\Throwable $th) {
                report($th);
                $table = [null, null];
            }

            if (! empty($table)) {
                $ipTrafficTable = $olt['configurations']['ipTrafficTable'] ?? [];
                $ipTrafficTable[] = $table;
                $olt->fill(['configurations.ipTrafficTable' => $ipTrafficTable])->saveQuietly();
            }
        }

        return [$table['download'] ?? null, $table['upload'] ?? null];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  \App\AppModel|null $service
     *
     * @return array
     */
    public function getIpTrafficTableForService($olt, $service = null)
    {
        $ipTrafficTable = $olt['configurations']['ipTrafficTable'] ?? [];
        $table = collect($ipTrafficTable)->firstWhere('service_id', $service->id);

        if (empty($table)) {
            $name = strtoupper(trim(Str::limit($service->name, 20, '')));
            $name = $service->index . '-' . Str::of($name)->slug('-');

            $currentStats = $service['integrations']['internet']['configs']['default'] ?? [];
            $downloadRate = $currentStats['downloadRate'] ?? 0;
            $downloadRate = (int)($downloadRate / 1000);
            $uploadRate = $currentStats['uploadRate'] ?? 0;
            $uploadRate = (int)($uploadRate / 1000);

            try {
                $table = ['service_id' => $service->id];
                $table['download'] = $this->createOneIpTrafficTable(
                    $name . '-DL',
                    $downloadRate,
                    $downloadRate,
                    $downloadRate,
                    $downloadRate
                );
                $table['upload'] = $this->createOneIpTrafficTable(
                    $name . '-UL',
                    $uploadRate,
                    $uploadRate,
                    $uploadRate,
                    $uploadRate
                );
            } catch (\Throwable $th) {
                report($th);
                $table = null;
            }

            if (! empty($table)) {
                $ipTrafficTable = $olt['configurations']['ipTrafficTable'] ?? [];
                $ipTrafficTable[] = $table;
                $olt->fill(['configurations.ipTrafficTable' => $ipTrafficTable])->saveQuietly();
            }
        }

        return $table ?: $ipTrafficTable[0];
    }

    /**
     * @param  int $board
     * @param  int $port
     * @param  int $onuindex
     * @return void
     */
    public function provisionAllVoice($olt, $onu, $onuindex)
    {
        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;

        foreach (((array) $onu->voip) as $voip) {
            if (empty($voip['number'])) continue;

            $line = (int) str_replace('pots_0/', '', $voip['port']);
            $username = $voip['number']."@".$voip['profile'];
            $linepassword = $voip['password'];
            $telno = $voip['number'];
            $profilename = 'albismart_voip'; // will change later.
            exec(storage_path('Telnet/addVoidNumber.sh')." {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\" 0 {$onu->board} {$onu->port} $onuindex $line \"$username\" \"$linepassword\" \"$telno\" \"$profilename\"");

        }
    }

    /**
     * @param  \App\AppModel $deposit
     * @param  string|null $type
     *
     * @return \App\AppModel
     */
    public function findProduct($deposit, $type)
    {
        if (! empty($type) && is_string($type)) {
            try {

                $product = model('warehouse/products')
                    ->where('created_at', '!=', null)
                    ->where('tags', 'ONU')
                    ->where('model', $type)
                    ->caseInsensitive()
                    ->first();

                if ($product) return $product;

            } catch (\Throwable $th) {
                report($th);
            }
        }

        $productId = $deposit->content[0]['snapshot']['product']['value'] ?? null;
        if(empty($productId)) {
            $productId = $deposit->content[0]['snapshot']['id'] ?? null;
        }

        $product = model('warehouse/products')->find($productId);
        abort_if(empty($product), 422, 'Product not found!');
        return $product;
    }

    /**
     * @param  \App\AppModel $olt
     * @param  \App\AppModel $onu
     *
     * @return bool
     */
    public function unprovision($olt, $onu)
    {
        $board = $onu->board;
        $port = $onu->port;
        $onuindex = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;
        $servicePorts = [];

        abort_if(!isset($onuindex), 422, "Couldn't fetch required parameters from ONU for unprovision!");


        $servicePorts = @$this->getServicePorts($interfaceindex, $onuindex);
        foreach ($servicePorts ?? [] as $key => $value) $servicePorts[$key] = $value['service_port'];

        if (empty($servicePorts)) {
            $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
            $file = storage_path('Telnet/servicePortByOnt.sh');
            exec("$file {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\" 0 $board $port $onuindex", $data);
            $data = (array)$data;

            $servicePorts = [];
            foreach ($data as $key => $exp) {
                $trimmed = trim($exp);

                $str = Str::before($trimmed, " ");
                if(is_numeric($str)) {
                    $servicePorts[] = $str;
                }
            }
        }


        foreach ($servicePorts as $servicePort) {
            @$this->removeMulticastVlanMember($servicePort);

            @$this->removeBtvIgmpUser($servicePort);
        }
        foreach ($servicePorts as $servicePort) {
            @$this->removeServicePort($servicePort);
        }

        $this->removeOnt((int)$interfaceindex, (int) $onuindex);
        try {
            $genie = new GenieAcs;
            //$genie->deleteDevice($onu);
            $genie->setTag($onu,"WAN_SYNC");
            $genie->deleteTag($onu,"Provisioned");

        } catch (\Throwable $e) {}

        return true;
    }

    /**
     * @param  \App\AppModel $onu
     *
     * @return bool
     */
    public function verifySN($onu)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        $hex_sn = @snmp2_get($this->host, $this->writeCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.". $onu->interfaceindex . ".".$onu->onuindex, 10000000, 2);
        $snmp_sn = normalizeSnmp($hex_sn);
        $snmp_rawsn = snToRawSN($snmp_sn);

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        return $onu->rawsn == $snmp_rawsn;
    }

    public function writeOltCatv($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $timeout = 2000000;
        $retry = 2;

        $host = $olt->olt_ip.":".$olt->snmp_port;
        if(empty($host)) return null;

        $hostname = str_replace(" ", "_", trim($olt->name));
        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $timeout, $retry);
        } catch (\Throwable $e) {
            return [];
        }

        $data = [];
        foreach ($result as $key => $value) {
             $sn = normalizeSnmp($value);
             $parsedList = [];

            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);

            try {
                $catTV = clearSNMPResult(@snmp2_get($host, $readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.63.1.2.$interfaceindex.$onuindex.1", $timeout, $retry));
                $catTVPower = clearSNMPResult(@snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.51.1.7.$interfaceindex.$onuindex", $timeout, $retry));
                if(Str::startsWith($catTVPower, "21474836")) $catTVPower = null;
            } catch (\Throwable $e) {
                continue;
            }

            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "catvstatus" => (int)$catTV,
                "cattvpower" => (int)$catTVPower,
            ];

            $point = prepareSeperatedPoint("catv_olt", $tags, $parsedList);

            $data[] = $point;
            $parsedList['tags'] = ["onu"];
            $parsedList['catv_updated_at'] = new UTCDateTime;
            $sn = strtoupper($sn);

            try {
                mongoCollection('internet/onu')->updateOne(
                    ['sn' => $sn, "deleted_at" => null],
                    [
                        '$set' => $parsedList,
                        '$setOnInsert' => [
                            'created_at' => new UTCDateTime,
                            'name' => $sn
                        ]
                    ],
                    [ 'upsert' => true, 'collation' => ['strength' => 2, 'locale' => 'en_US']]
                );
            } catch (\Throwable $e) {
                continue;
            }
        }

        if(empty($data)) return;

        $influxip = config("api.influxIP");
        [$ip, $port] = explode(":", $influxip);

        $client = new \InfluxDB\Client($ip, $port, config("api.influxUser"), config("api.influxPass"));
        $database = $client->selectDB("olt_db");

        $database->writePoints($data, \InfluxDB\Database::PRECISION_SECONDS);
    }

    public function writeOltStatus($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $timeout = 2000000;
        $retry = 2;

        $host = $olt->olt_ip.":".$olt->snmp_port;
        if(empty($host)) return null;

        $hostname = str_replace(" ", "_", trim($olt->name));
        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $timeout, $retry);
        } catch (\Throwable $e) {
            return [];
        }

        //$result = clearSNMPResult($result);

        $data = [];
        foreach ($result as $key => $value) {
            //if(!Str::startsWith($value, "48")) $value = bin2hex(trim($value));
             $sn = normalizeSnmp($value);
             //$rawsn = snToRawSN($sn);

            $parsedList = [];

            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);


            $parsedList = [];

            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);
            $shelf_no = ( $interfaceindex & bindec('00000001111110000000000000000000') ) >> 19 ;
            $board = ( $interfaceindex & bindec('00000000000001111110000000000000') ) >> 13 ;
            $port = ( $interfaceindex & bindec('00000000000000000001111100000000') ) >> 8;
            $interfaceName = "GPON " . $shelf_no ."/" . $board ."/" . $port;

            try {
                $status = clearSNMPResult(snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.$interfaceindex.$onuindex", $timeout, $retry));
                $reason = clearSNMPResult(snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.$interfaceindex.$onuindex", $timeout, $retry));
            } catch (\Throwable $e) {
                continue;
            }

            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "status" => (int)$status,
                "lastdowncause" => (int)$reason
            ];

            $point = prepareSeperatedPoint("status_olt", $tags, $parsedList);

            $data[] = $point;

            array_change_key_case($parsedList, CASE_LOWER);
            $parsedList['status_updated_at'] = new UTCDateTime;
            $parsedList['interfaceindex'] = $interfaceindex;
            $parsedList['interfaceName'] = $interfaceName;
            $parsedList['board'] = $board;
            $parsedList['port'] = $port;

            $parsedList['onuindex'] = $onuindex;
            $parsedList['tags'] = ["onu"];

            $parsedList['olt'] = [
                "from" => "backbone/olts",
                "name" => $olt->name,
                "value" => $olt->id
            ];
            $sn = strtoupper($sn);

            try {
                $updateResult = mongoCollection('internet/onu')->updateOne(
                    ['sn' => $sn, "deleted_at" => null],
                    [
                        '$set' => $parsedList,
                        '$setOnInsert' => [
                            'created_at' => new UTCDateTime,
                            'name' => $sn
                        ]
                    ],
                    ['upsert' => true, 'collation' => ['strength' => 2, 'locale' => 'en_US']]
                );
            } catch (\Throwable $e) {
                continue;
            }
        }

        if(empty($data)) return;

        $influxip = config("api.influxIP");
        [$ip, $port] = explode(":", $influxip);

        $client = new \InfluxDB\Client($ip, $port, config("api.influxUser"), config("api.influxPass"));
        $database = $client->selectDB("olt_db");

        $database->writePoints($data, \InfluxDB\Database::PRECISION_SECONDS);
    }

    public function writeOltSpeed($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $timeout = 2000000;
        $retry = 2;

        $host = $olt->olt_ip.":".$olt->snmp_port;
        if(empty($host)) return null;

        $hostname = str_replace(" ", "_", trim($olt->name));
        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $timeout, $retry);
        } catch (\Throwable $e) {
            return [];
        }

        //$result = clearSNMPResult($result);

        $data = [];
        foreach ($result as $key => $value) {
            //if(!Str::startsWith($value, "48")) $value = bin2hex(trim($value));
             $sn = normalizeSnmp($value);
             //$rawsn = snToRawSN($sn);

            $parsedList = [];

            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);

            //$sn = hex2sn($value);
            try {
                $down = null;
                $up = null;
                $down = clearSNMPResult(snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.4.23.1.4.$interfaceindex.$onuindex", $timeout, $retry));
                if($down == 0) continue;
                $up = clearSNMPResult(snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.4.23.1.3.$interfaceindex.$onuindex", $timeout, $retry));
            } catch (\Throwable $e) {
                continue;
            }

            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "download" => (int)$down,
                "upload" => (int)$up,
            ];
            $point = prepareSeperatedPoint("speed_olt", $tags, $parsedList);

            $data[] = $point;

            $parsedList['tags'] = ["onu"];
            $parsedList['speed_updated_at'] = new UTCDateTime;
            $sn = strtoupper($sn);

            try {
                mongoCollection('internet/onu')->updateOne(
                    ['sn' => $sn, "deleted_at" => null],
                    [
                        '$set' => $parsedList,
                        '$setOnInsert' => [
                            'created_at' => new UTCDateTime,
                            'name' => $sn
                        ]
                    ],
                    ['upsert' => true, 'collation' => ['strength' => 2, 'locale' => 'en_US']]
                );
            } catch (\Throwable $e) {
                continue;
            }
        }

        if(empty($data)) return;

        $influxip = config("api.influxIP");
        [$ip, $port] = explode(":", $influxip);

        $client = new \InfluxDB\Client($ip, $port, config("api.influxUser"), config("api.influxPass"));
        $database = $client->selectDB("olt_db");

        $database->writePoints($data, \InfluxDB\Database::PRECISION_SECONDS);
    }

    public function writeOltPower($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $timeout = 2000000;
        $retry = 2;

        $host = $olt->olt_ip.":".$olt->snmp_port;
        if(empty($host)) return null;

        $hostname = str_replace(" ", "_", trim($olt->name));
        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $timeout, $retry);
        } catch (\Throwable $e) {
            return [];
        }

        //$result = clearSNMPResult($result);

        $influxip = config("api.influxIP");
        [$ip, $port] = explode(":", $influxip);

        $client = new \InfluxDB\Client($ip, $port, config("api.influxUser"), config("api.influxPass"));
        $database = $client->selectDB("olt_db");

        $data = [];
        $i = 0;
        foreach ($result as $key => $value) {
            //if(!Str::startsWith($value, "48")) $value = bin2hex(trim($value));
            $sn = normalizeSnmp($value);
            $parsedList = [];

            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);

            //$sn = hex2sn($value);
            try {
                $status = clearSNMPResult(snmp2_get($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.$interfaceindex.$onuindex", $timeout, $retry));

                if($status != 1) continue;
                $rxOntSignal = clearSNMPResult(snmp2_get($host, $readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.$interfaceindex.$onuindex", $timeout, $retry));
                if(Str::startsWith($rxOntSignal, "21474836")) $rxOntSignal = null;
                $rxOltSignal = clearSNMPResult(snmp2_get($host, $readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.$interfaceindex.$onuindex", $timeout, $retry));
                if(Str::startsWith($rxOltSignal, "21474836")) $rxOltSignal = null;
            } catch (\Throwable $e) {
                continue;
            }
            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "rxontsignal" => (int)$rxOntSignal,
                "rxoltsignal" => (int)$rxOltSignal,
            ];

            $point = prepareSeperatedPoint("power_olt", $tags, $parsedList);

            $data[] = $point;
            //file_put_contents(storage_path("oltpower/".strtoupper($sn).".json"), json_encode($parsedList));
            $parsedList['tags'] = ["onu"];
            array_change_key_case($parsedList, CASE_LOWER);
            $parsedList['rx_updated_at'] = new UTCDateTime;
            $sn = strtoupper($sn);

            try {
                mongoCollection('internet/onu')->updateOne(
                    ['sn' => $sn, "deleted_at" => null],
                    [
                        '$set' => $parsedList,
                        '$setOnInsert' => [
                            'created_at' => new UTCDateTime,
                            'name' => $sn
                        ]
                    ],
                    ['upsert' => true, 'collation' => ['strength' => 2, 'locale' => 'en_US']]
                );
            } catch (\Throwable $e) {
                continue;
            }

            $i++;
            if($i >= 100) {
                $database->writePoints($data, \InfluxDB\Database::PRECISION_SECONDS);
                $data = [];
                $i = 0;
            }
        }

        if(empty($data)) return;

        $database->writePoints($data, \InfluxDB\Database::PRECISION_SECONDS);
    }

    public function writeOltBasicData($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $timeout = 2000000;
        $retry = 2;

        $host = $olt->olt_ip.":".$olt->snmp_port;
        if(empty($host)) return null;

        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $timeout, $retry);
        } catch (\Throwable $e) {
            return [];
        }

        foreach ($result as $key => $value) {
            $sn = strtoupper(normalizeSnmp($value));
            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);

            try {
                $ont_distance = @snmp2_get($host, $readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.20.".$interfaceindex.".".$onuindex, $timeout, $retry);
                $ont_distance = clearSNMPResult($ont_distance);

                $ipConfigMode = @snmp2_real_walk($host, $readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.49.1.1.". $interfaceindex.".". $onuindex, $timeout, $retry);
                $ipConfigMode = $ipConfigMode != false ? $ipConfigMode : [];
                $ipConfigInfo = [];

                foreach($ipConfigMode as $key => $value) {
                    $ip_index = arrayLastElement($key);
                    $ipAddress = @snmp2_get($host, $readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.49.1.2.". $interfaceindex.".". $onuindex.".".$ip_index, $timeout, $retry);

                    $ipConfigInfo[] = [
                        'ipIndex' => $ip_index,
                        'ipConfigMode' => clearSNMPResult($value),
                        'ipAddress' => clearSNMPResult($ipAddress)
                    ];
                }

            } catch (\Throwable $e) {
                continue;
            }


            try {
                mongoCollection('internet/onu')->updateOne(
                    ['sn' => $sn, "deleted_at" => null],
                    [
                        '$set' => [
                            'ont_distance' => $ont_distance,
                            'ipConfigInfo' => $ipConfigInfo,
                            'basicdata_updated_at' => new UTCDateTime
                        ],
                        '$setOnInsert' => [
                            'created_at' => new UTCDateTime,
                            'name' => $sn
                        ]
                    ],
                    [ 'upsert' => true, 'collation' => ['strength' => 2, 'locale' => 'en_US']]
                );
            } catch (\Throwable $e) {
                continue;
            }
        }
    }

    public function readOltCards($olt)
    {
        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_FULL);

        $host = $this->host;
        $writeCommunity = $this->writeCommunity;
        try {
            $uptime = snmp2_walk($this->host, $writeCommunity, $this->mibs['uptime']);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        $timetick = Str::between(current($uptime), "(", ")");
        $data['uptime'] = readableSeconds(substr($timetick, 0, -2));

        $oltname = snmp2_walk($host, $writeCommunity, $this->mibs['oltname']);
        $data['oltname'] = clearSNMPResult(current($oltname));

        $modulesResult = clearSNMPResult(snmp2_real_walk($host, $writeCommunity, $this->mibs['modules']));
        foreach($modulesResult ?? [] as $modulesKey => $modulesValue) {
            //   $data['cards'][arrayLastElement($modulesKey)]["type"] = $modulesValue;
            $data['cards'][arrayLastElement($modulesKey)]["realtype"] = $modulesValue;
        }

        $ports = clearSNMPResult(snmp2_real_walk($host, $writeCommunity, $this->mibs['ports']));
        foreach($ports ?? [] as $portsKey => $portsValue) {
            $data['cards'][arrayLastElement($portsKey, 2)]['port'] = $portsValue;
        }

        foreach ($data['cards'] as $oltKey => $oltValue) {
            $data['cards'][$oltKey]['status'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['onlinestatus'].".0.".$oltKey)));
            $data['cards'][$oltKey]['processorstatus'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['processorstatus'].".0.".$oltKey)));
            $data['cards'][$oltKey]['hwSlotOperStatus'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['hwSlotOperStatus'].".0.".$oltKey)));
            $data['cards'][$oltKey]['serialnr'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['serialnr'].".0.".$oltKey)));
            $data['cards'][$oltKey]['type'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['modulenames'].".0.".$oltKey)));
            $data['cards'][$oltKey]['moduledescription'] = current((array) clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['moduledescription'].".0.".$oltKey)));

            $desc = clearSNMPResult(@snmp2_real_walk($host, $writeCommunity, $this->mibs['moduledescription'].".0.".$oltKey));
            !is_array($desc) ? $desc = (string)$desc : $desc = current($desc);
            $edesc = str_replace(" ", "", explode("\n", $desc));
            $sw = null;
            foreach ($edesc as $edescValue) {
                if(Str::startsWith($edescValue, "SoftwareVersion:")) {
                    $sw = trim(Str::after($edescValue, "SoftwareVersion:"));
                }
            }
            $data['cards'][$oltKey]['sw'] = $sw;
            $data['cards'][$oltKey]['updated_at'] = (string) now();
        }

        foreach ($data['cards'] as $key => $value) {
            $data['cards'][$key]['slot'] = $key;
        }

        $data['cards'] = array_values($data['cards']);

        $olt->fill(['content.cards' => $data])->saveRelations();

        return $data;
    }

    public function readPon($olt)
    {
        $host = $this->host;
        $writeCommunity = $this->writeCommunity;

        $data = [];
        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $aggregate = [
            ['$match' => [
                'deleted_at' => null,
                '_id' => ['$ne' => 'counter'],
                'created_at' => ['$ne' => null],
                'olt.value' => $olt->id,
            ]],
            ['$addFields' => [
                'status2' => [
                    '$cond' => [
                        'if' => ['$lt' => ['$status_updated_at', toDateTime(now()->subMinutes(30))]],
                        'then' => 2,
                        'else' => '$status'
                    ]
                ]
            ]],
            [
                '$group' => [
                    "_id" => ["interfaceindex" => '$interfaceindex', 'status' => '$status2'],
                    'count' => ['$sum' => 1]
                ]
            ],
        ];

        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, ['collation' => ['numericOrdering' => true, 'locale' => 'en_US']])->toArray());

        $list = [];
        foreach ($results as $result) {
            $interfaceindex = $result['id']['interfaceindex'] ?? null;
            if (empty($interfaceindex)) continue;
            $status = $result['id']['status'] ?? null;
            if ($status == 1) {
                $list[$interfaceindex]['online'] = ($list[$interfaceindex]['online'] ?? 0) + $result['count'];
            }
            else {
                $list[$interfaceindex]['offline'] = ($list[$interfaceindex]['offline'] ?? 0) + $result['count'];
            }
        }

        $aggregate = [
            ['$match' => [
                'deleted_at' => null,
                '_id' => ['$ne' => 'counter'],
                'created_at' => ['$ne' => null],
                // 'status' => 2,
                'olt.value' => $olt->id,
            ]],
            ['$addFields' => [
                'status2' => [
                    '$cond' => [
                        'if' => ['$lt' => ['$status_updated_at', toDateTime(now()->subMinutes(30))]],
                        'then' => 2,
                        'else' => '$status'
                    ]
                ],
                'lastdowncause2' => [
                    '$cond' => [
                        'if' => ['$lt' => ['$status_updated_at', toDateTime(now()->subMinutes(30))]],
                        'then' => 35,
                        'else' => '$lastdowncause'
                    ]
                ]
            ]],
            ['$match' => ['status2' => 2]],
            [
                '$group' => [
                    "_id" => ["interfaceindex" => '$interfaceindex', 'lastdowncause' => '$lastdowncause2'],
                    'count' => ['$sum' => 1]
                ]
            ],
        ];
        $aggregate = array_values(array_filter($aggregate));
        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, ['collation' => ['numericOrdering' => true, 'locale' => 'en_US']])->toArray());

        foreach ($results as $result) {
            $interfaceindex = $result['id']['interfaceindex'] ?? null;
            if (empty($interfaceindex)) continue;
            $lastdowncause = $result['id']['lastdowncause'] ?? null;
            $list[$interfaceindex]['lastdowncause'][$lastdowncause] = ($list[$interfaceindex]['lastdowncause'][$lastdowncause] ?? 0) + $result['count'];
        }

        $aggregate = [
            ['$match' => [
                'deleted_at' => null,
                '_id' => ['$ne' => 'counter'],
                'created_at' => ['$ne' => null],
                'status' => 1,
                'olt.value' => $olt->id,
            ]],
            [
                '$group' => [
                    "_id" => '$interfaceindex',
                    'rxontsignal' => ['$avg' => '$rxontsignal']
                ]
            ],
        ];
        $aggregate = array_values(array_filter($aggregate));
        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, ['collation' => ['numericOrdering' => true, 'locale' => 'en_US']])->toArray());

        foreach ($results as $result) {
            $interfaceindex = $result['id'] ?? null;
            if (empty($interfaceindex)) continue;
            $list[$interfaceindex]['avg_rxontsignal'] = $result['rxontsignal'];
        }


        try {
            $result = snmp2_real_walk($host, $writeCommunity, $this->mibs['iftype'], 2000000, 3);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        $result = clearSNMPResult($result);

        foreach ($result as $key => $value) {
            $theindex = arrayLastElement($key);

            if(!str_contains($value, "250")) continue;

            try {
                $type = @snmp2_get($host, $writeCommunity, $this->mibs['pondescription'].".".$theindex, 2000000, 3);
            } catch (\Throwable $e) {
                continue;
            }
            $type = clearSNMPResult($type);
            $slot = Str::between($type, "/", "/");
            $type = Str::before($type, " ");

            $description = @snmp2_get($host, $writeCommunity, $this->mibs['pondescription'].".".$theindex, 2000000, 3);
            $description = clearSNMPResult($description);

            $alias = @snmp2_get($host, $writeCommunity, $this->mibs['ifalias'].".".$theindex, 2000000, 3);
            $alias = htmlspecialchars($alias);
            $alias = clearSNMPResult($alias);

            $adminstatus = @snmp2_get($host, $writeCommunity, $this->mibs['adminstatus'].".".$theindex, 2000000, 3);
            $adminstatus = clearSNMPResult($adminstatus);

            $ponstatus = @snmp2_get($host, $writeCommunity, $this->mibs['ponstatus'].".".$theindex, 2000000, 3);
            $ponstatus = clearSNMPResult($ponstatus);

            $rangemin = @snmp2_get($host, $writeCommunity, $this->mibs['rangemin'].".".$theindex, 2000000, 3);
            $rangemin = clearSNMPResult($rangemin);

            $rangemax = @snmp2_get($host, $writeCommunity, $this->mibs['rangemax'].".".$theindex, 2000000, 3);
            $rangemax = clearSNMPResult($rangemax);

            $txpower = @snmp2_get($host, $writeCommunity, $this->mibs['txpower'].".".$theindex, 2000000, 3);
            $txpower = clearSNMPResult($txpower);

            $onu_qty_in_interface = @snmp2_get($host, $writeCommunity, $this->mibs['ONU_QTY_IN_INTERFACE'].".".$theindex, 2000000, 3);
            $onu_qty_in_interface = clearSNMPResult($onu_qty_in_interface);

            $ponuptime = @snmp2_get($host, $writeCommunity, $this->mibs['ponuptime'].".".$theindex, 2000000, 3);
            $ponuptime = clearSNMPResult($ponuptime);
            $ponuptime = Str::between($ponuptime, "(", ")");
            $ponuptime = readableSeconds(substr($ponuptime, 0, -2));

            $clients = $list[$theindex] ?? [];
            $data[] = [
                "index" => $theindex,
                "slot" => $slot,
                'port' => ($theindex & bindec('00000000000000000001111100000000')) >> 8,
                "type" => $type,
                "adminstatus" => $adminstatus,
                "status" => $ponstatus,
                "onu" => 0,
                "averagesignal" => 0,
                "description" => $description,
                "alias" => $alias,
                "rangemin" => $rangemin,
                "rangemax" => $rangemax,
                "txpower" => $txpower,
                "ponuptime" => $ponuptime,
                "total_online" => (int) ($clients['online'] ?? 0),
                "total_offline" => (int) ($clients['offline'] ?? 0),
                "lastdowncause" => $clients['lastdowncause'] ?? [],
                "avg_rxontsignal" => $clients['avg_rxontsignal'] ?? 0,
                "onu_qty_in_interface" => $onu_qty_in_interface,
                "updated_at" => (string)now()
            ];
        }

        $olt->fill([
            'content.pon' => $data
        ])->saveRelations();

        return $data;
    }

    public function readUplink($olt)
    {
        $host = $this->host;
        $writeCommunity = $this->writeCommunity;

        $taggedVlans = $this->readuplinks();

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        try {
            $result = snmp2_real_walk($host, $writeCommunity, $this->mibs['iftype'], 2000000, 3);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        foreach ($result as $key => $value) {
            $value = clearSNMPResult($value);
            $theindex = arrayLastElement($key);

            if($value != "6") continue;

            $uplinkport = clearSNMPResult(@snmp2_get($host, $writeCommunity, $this->mibs["pondescription"].".".$theindex));

            if(Str::contains(strtolower($uplinkport), "meth")) continue;

            preg_match('/[0-9]{1,3}\/[0-9]{1,3}\/[0-9]{1,3}/', $uplinkport, $result);
            $key = $result[0] ?? null;
            $description = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ifdescr"].".".$theindex));

            $adminstatus = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["adminstatus"].".".$theindex));

            $operstatus = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ponstatus"].".".$theindex));

            $copper = clearSNMPResult(@snmp2_get($host, $writeCommunity, $this->mibs["uplinktype"].".".$theindex));

            $ifalias = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ifalias"].".".$theindex));

            $mtu = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["uplinkmtu"].".".$theindex));

            $data[] = [
                "index" =>$theindex,
                "uplinkport" => $uplinkport,
                "description" => $description,
                "adminstatus" => $adminstatus,
                "operstatus" => $operstatus,
                "type" => $copper,
                "ifalias" => $ifalias,
                "mtu" => $mtu,
                'taggedVlans' => $taggedVlans[$key] ?? [],
                "updated_at" => (string)now()
            ];
        }

        $olt->fill([
            'content.uplink' => $data
        ])->saveRelations();

        return $data;
    }

    public function showRunningConfig($onu, $olt)
    {
        $onuindex = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        $board = $onu->board;
        $port = $onu->port;

        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        $file = storage_path('Telnet/hwShowRunning.sh');
        exec("$file {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\" 0 $board $port $onuindex", $data);
        $data = (array)$data;

        $newData = [];

        $add = false;
        $done = false;
        foreach ($data as $value) {
            if ($done) continue;
            if (str_contains($value, '[gpon]')) {
                $add = true;
            }
            if ($add) {
                $newData[] = $value;
            }
            if (str_contains($value, 'return')) {
                $done = true;
            }
        }

        $add = false;
        $done = false;
        foreach ($data as $value) {
            if ($done) continue;
            if (str_contains($value, 'Switch-Oriented Flow List')) {
                $add = true;
            }
            if ($add) {
                $newData[] = $value;
            }
            if (str_contains($value, 'Total : ')) {
                $done = true;
            }
        }
        return implode("\r\n", $newData);
    }

    public function readStatus($onu, $olt)
    {
        $data = [];

        $onuindex = $onu->onuindex;
        $board = $onu->board;
        $port = $onu->port;

        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        [$servicePort1, $servicePort2] = collect($onu->service_ports ?? [])->pluck('service_port')->pad(2, 2500)->all();
        $file = storage_path('Telnet/hwGetStatus.sh');
        exec("$file {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\" 0 $board $port $onuindex $servicePort1 $servicePort2", $data);

        $a = function($from, $to, $addLastLine = false) use ($data){
            $newData = [];
            $add = false;
            $done = false;
            foreach ($data as $value) {
                if ($to !== null && \Illuminate\Support\Str::is($to, trim($value))) {
                    if ($add == true) {
                        $done = true;
                        if ($addLastLine) {
                            $newData[] = $value;
                            $addLastLine = false;
                        }
                    }
                }
                if ($done) continue;
                if (\Illuminate\Support\Str::is($from, trim($value))) {
                    $add = true;
                }
                if ($add) {
                    $newData[] = $value;
                }

            }

            return implode("\r\n", $newData);
        };

        $newData['optical-info'] = $a('*display ont optical-info *', '*display ont info *');
        $newData['info'] = $a('*display ont info *', '*display ont port state * catv-port all');
        $newData['ps-cat-port'] = $a('*display ont port state * catv-port all', '*display ont port state * eth-port all');
        $newData['ps-eth-port'] = $a('*display ont port state * eth-port all', '*display ont register-info *');
        $newData['register-info'] = $a('*display ont register-info *', 'Total*', true);
        $newData['mac-address'] = $a('*display mac-address service-port *', '*display ont wan-info *', true);
        $newData['wan-info'] = $a('*display ont wan-info *', null);

        return $newData;
    }

    /**
     * @throws \Throwable
     */
    public function oltCreated($olt)
    {
        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        $file = storage_path('Telnet/configureHuaweiGlobalConfig.sh');
        exec("$file {$olt->olt_ip} $telnetPort {$olt->telnet_username} \"{$olt->telnet_password}\" \"{$olt->snmp_readonly_community}\" \"{$olt->snmp_readwrite_community}\"");

        $configurations = $olt->configurations ?? [];

        $configurations['dbaProfile'] = [];
        $configurations['dbaProfile'][] = $this->createDbaProfile();

        $configurations['tr069OltProfiles'] = [];
        $configurations['tr069OltProfiles'][] = $this->createTR069OltProfiles('AlbismartTr069', $olt->default_ip_tr069);

        $configurations['wanProfile'] = [];
        $configurations['wanProfile'][] = $this->createWanProfile();

        $configurations['policyRouteProfile'] = [];
        $configurations['policyRouteProfile'][] = $this->createOltPolicyRouteProfile();

        $configurations['ontLineProfile'] = [];
        $ontLineProfile = $this->createOntLineProfile();
        $configurations['ontLineProfile'][] = $ontLineProfile;

        $products = model('warehouse/products')->noCounter()->where('created_at', '!=', null)->where('tags', 'ONU')->get();
        $configurations['srvProfileOnt'] = [];
        foreach ($products as $product) {
            $onu_type = $product->integrations['internet']['onu_type'] ?? [];
            if (empty($onu_type)) continue;
            $configurations['srvProfileOnt'][] = $this->createSrvProfileOnt($product->model, $onu_type['voip_port'], $onu_type['ethernet_port'], $onu_type['catv']);
        }

        // create default 1G
        $configurations['ipTrafficTable'] = [];
        $configurations['ipTrafficTable'][] = $this->createIpTrafficTable();

        $vlans = [];
        if (requestFor()->id == '63c54151e7cf4a19887fa249') {
            $vlans = $this->createDefaultVlans($vlans);
            $configurations['voipProfile'] = [];
            $configurations['voipProfile'][] = @$this->createVoipProfile('albismart_voip', '2', 'ims.ipko.com','5060', '10.240.74.100', '5060','','');
        }

        if (requestFor()->id == '6463f54ae7cf4a5ba170271d') {
            $vlans = $this->createMtelVlans($vlans);
        }

        if (requestFor()->id != '63c54151e7cf4a19887fa249' && requestFor()->id != '6463f54ae7cf4a5ba170271d') {
            $vlans = $this->createDefaultGenericVlans($vlans);
        }

        // foreach ($configurations['vlan'] ?? [] as $vlan) $vlans[$vlan['index']] = $vlan;
        foreach ($this->getOltVlan() as $vlan) {
            if (array_key_exists($vlan['index'], $vlans)) {
                $vlans[$vlan['index']] = array_merge($vlans[$vlan['index']], $vlan);
            } else {
                $vlans[$vlan['index']] = array_merge($vlan, [
                    "created_at" => (string) now(),
                    "default_for_iptv" => false,
                    "default_for_voip" => false,
                    "default_for_mgmt" => false,
                    "default_vlan" => false,
                    "dhcp_snooping" => false,
                    "lan_to_lan" => false,
                    "used_for_iptv" => false,
                    "used_for_voip" => false,
                    "used_for_mgmt" => false,
                    "used_for_data" => false,
                ]);
            }
        }

        $configurations['vlan'] = array_values($vlans);

        $olt->fill(['configurations' => $configurations])->saveRelations();

        @$this->confirmCards();
        \App\Repositories\Action::dispatch("ManageOlt", ["model" => $olt, "action" => "enablePonPorts"])->delay(5);
        \App\Repositories\Action::dispatch("ManageOlt", ["model" => $olt, "action" => "enablePonAutoFind"])->delay(5);
        \App\Repositories\Action::dispatch("ManageOlt", ["model" => $olt, "action" => "checkNewOnu"])->delay(10);

        return $configurations;
    }

    /**
     * @throws \Throwable
     */
    public function createDefaultVlans($vlans)
    {
        if (! array_key_exists(30, $vlans)) {
            $this->createOltVlan(30, 'VOIP');
            $vlans[30] = [
                'index' => 30,
                'description' => 'VOIP',
                "value" => "VOIP",
                "used_for_iptv" => false,
                "used_for_voip" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => false,
                "default_for_iptv" => false,
                "default_for_voip" => true,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "VOIP",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "download" => "1024000",
                "upload" => "1024000",
                "data_customer_type" => null,
            ];
        }

        if (! array_key_exists(33, $vlans)) {
            $this->createOltVlan(33, 'Residential_VLAN');
            $vlans[33] = [
                "index" => "33",
                "description" => "Residential_VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "Residential_VLAN",
                "used_for_data" => true,
                "data_customer_type" => "residentials",
            ];
        }

        if (! array_key_exists(35, $vlans)) {
            $this->createOltVlan(35, 'MGMT VLAN');
            $vlans[35] = [
                "index" => "35",
                "description" => "MGMT VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "MGMT VLAN",
                "download" => "10240000",
                "upload" => "10240000",
                "default_for_mgmt" => true,
                "used_for_mgmt" => true,
                "data_customer_type" => null,
            ];
        }

        if (! array_key_exists(39, $vlans)) {
            $this->createOltVlan(39, 'IPTV');
            $vlans[39] = [
                "index" => "39",
                "description" => "IPTV",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => true,
                "default_for_voip" => false,
                "default_vlan" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => true,
                "used_for_voip" => false,
                "value" => "IPTV",
                "download" => "40960000",
                "upload" => "40960000",
                "data_customer_type" => null,
            ];
        }

        if (! array_key_exists(31, $vlans)) {
            $this->createOltVlan(31, 'B2B VLAN');
            $vlans[31] = [
                "index" => "31",
                "value" => "B2B VLAN",
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => true,
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "B2B VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "vlan" => true,
                "used_for_data" => true,
                "default_for_data" => true,
                "data_customer_type" => "businesses",
            ];
        }

        return $vlans;
    }

    /**
     * @throws \Throwable
     */
    public function createMtelVlans($vlans)
    {
        if (! array_key_exists(363, $vlans)) {
            $this->createOltVlan(363, 'VOIP');
            $vlans[363] = [
                'index' => 363,
                'description' => 'VOIP',
                "value" => "VOIP",
                "used_for_iptv" => false,
                "used_for_voip" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => false,
                "default_for_iptv" => false,
                "default_for_voip" => true,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "VOIP",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "download" => "10240000",
                "upload" => "10240000",
                "data_customer_type" => null,
            ];
        }

        if (! array_key_exists(362, $vlans)) {
            $this->createOltVlan(362, 'Residential_VLAN');
            $vlans[362] = [
                "index" => "362",
                "description" => "Residential_VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "Residential_VLAN",
                "used_for_data" => true,
                "data_customer_type" => "residentials",
            ];
        }

        if (! array_key_exists(361, $vlans)) {
            $this->createOltVlan(361, 'MGMT VLAN');
            $vlans[361] = [
                "index" => "361",
                "description" => "MGMT VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "MGMT VLAN",
                "download" => "10240000",
                "upload" => "10240000",
                "default_for_mgmt" => true,
                "used_for_mgmt" => true,
                "data_customer_type" => null,
            ];
        }


        if (! array_key_exists(415, $vlans)) {
            $this->createOltVlan(415, 'PBX');
            $vlans[415] = [
                "index" => "415",
                "value" => "PBX",
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => false,
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "PBX",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "vlan" => true,
                "used_for_data" => true,
                "default_for_data" => false,
                "data_customer_type" => null,
            ];
        }

        return $vlans;
    }

    public function createDefaultGenericVlans($vlans)
    {

        if (! array_key_exists(10, $vlans)) {
            $this->createOltVlan(10, 'MGMT VLAN');
            $vlans[10] = [
                "index" => "10",
                "description" => "MGMT VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "MGMT VLAN",
                "download" => "10240000",
                "upload" => "10240000",
                "default_for_mgmt" => true,
                "used_for_mgmt" => true,
                "data_customer_type" => null,
            ];
        }

        /*
        if (! array_key_exists(15, $vlans)) {
            $this->createOltVlan(15, 'VOIP');
            $vlans[15] = [
                'index' => 15,
                'description' => 'VOIP',
                "value" => "VOIP",
                "used_for_iptv" => false,
                "used_for_voip" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => false,
                "default_for_iptv" => false,
                "default_for_voip" => true,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "VOIP",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "download" => "1024000",
                "upload" => "1024000",
                "data_customer_type" => null,
            ];
        }
        */

        if (! array_key_exists(20, $vlans)) {
            $this->createOltVlan(20, 'Residential_VLAN');
            $vlans[20] = [
                "index" => "20",
                "description" => "Residential_VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "default_vlan" => true,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "value" => "Residential_VLAN",
                "used_for_data" => true,
                "data_customer_type" => "residentials",
            ];
        }

        if (! array_key_exists(25, $vlans)) {

            $this->createOltVlan(25, 'B2B VLAN');
            $vlans[25] = [
                "index" => "25",
                "value" => "B2B VLAN",
                "used_for_iptv" => false,
                "used_for_voip" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "default_vlan" => true,
                "default_for_iptv" => false,
                "default_for_voip" => false,
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "description" => "B2B VLAN",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "vlan" => true,
                "used_for_data" => true,
                "default_for_data" => true,
                "data_customer_type" => "businesses",
            ];
        }

        /*
        if (! array_key_exists(30, $vlans)) {
            $this->createOltVlan(30, 'IPTV');
            $vlans[30] = [
                "index" => "30",
                "description" => "IPTV",
                "type" => "7",
                "priority" => "255",
                "status" => "1",
                "attrib" => "1",
                "forwarding" => "1",
                "updated_at" => (string) now(),
                "created_at" => (string) now(),
                "default_for_iptv" => true,
                "default_for_voip" => false,
                "default_vlan" => false,
                "dhcp_snooping" => false,
                "lan_to_lan" => false,
                "used_for_iptv" => true,
                "used_for_voip" => false,
                "value" => "IPTV",
                "download" => "40960000",
                "upload" => "40960000",
                "data_customer_type" => null,
            ];
        }
        */

        return $vlans;
    }
}
