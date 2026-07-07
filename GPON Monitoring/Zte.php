<?php

namespace App\Protocols;

use App\AppModel;
use App\Protocols\GenieAcs;
use App\Protocols\Telnet;
use App\Repositories\Action;
use Illuminate\Support\Str;
use MongoDB\BSON\UTCDateTime;
use SNMP;

class Zte
{
    /** @var AppModel|null ONU model */
    public $model = null;

    /** @var AppModel|null */
    public $onu = null;

    /** @var AppModel|null OLT model nëse e përdor */
    public $olt = null;

    /**
     * Temporarily force static traffic profiles (no SNMP traffic-table reads).
     * Toggle to false when dynamic lookup via SNMP becomes available.
     */
    protected bool $forceStaticTrafficProfiles = true;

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
        'resync' => true,
        'importOnu' => true,
        'rebootOnu' => true,
    ];

    public $mibs = [
        // ZTE zxAnGponRmIphostConfEntry
        'zteRmIphostIpOptions' => '1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.2',
        'zteRmIphostRowStatus' => '1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.50',
        'zteRmPppoeMode'       => '1.3.6.1.4.1.3902.1082.500.20.2.9.3.1.1',
        'zteRmPppoeUsername'   => '1.3.6.1.4.1.3902.1082.500.20.2.9.3.1.5',
        'zteRmPppoePassword'   => '1.3.6.1.4.1.3902.1082.500.20.2.9.3.1.6',
        'zteRmPppoeRowStatus'  => '1.3.6.1.4.1.3902.1082.500.20.2.9.3.1.50',
        'zteEthUniDhcpMode'    => '1.3.6.1.4.1.3902.1082.500.20.2.3.3.1.1',
        'zteCatvAdminState'    => '1.3.6.1.4.1.3902.1082.500.20.2.5.2.1.1',

        'zteGponDeviceOntSn'   => '1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3',

        // -------- Slot / Card inventory ZTE MIBs --------
        'uptime'             => '1.3.6.1.2.1.1.3.0',           // sysUpTime
        'oltname'            => '1.3.6.1.2.1.1.5.0',           // sysName

        // ENTITY-MIB basics (used for module descriptions)
        'slotDescr'          => '1.3.6.1.2.1.47.1.1.1.1.2',    // entPhysicalDescr
        'slotSerialNum'      => '1.3.6.1.2.1.47.1.1.1.1.11',   // entPhysicalSerialNum (fallback/optional)
        'slotSoftwareRev'    => '1.3.6.1.2.1.47.1.1.1.1.10',   // entPhysicalSoftwareRev (fallback/optional)

        // ZTE private MIBs (confirmed on C320)
        'zteBoardType'       => '1.3.6.1.4.1.3902.1015.2.1.1.3.1.4.1.1',
        //'zteBoardType'       => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.4.1.1',   // e.g., GTGHK / PRAM / SMXA
        'zteBoardDescr'      => '1.3.6.1.2.1.47.1.1.1.1.2',                 // same as slotDescr (kept for compatibility)
        'zteBoardStatus'     => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.5.1.1',   // online status (1=active, 3=reset/fault…)
        'zteBoardProcessor'  => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.6.1.1',   // processor state (ZTE: 4 → Huawei-like 255)
        'zteBoardPorts'      => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.7.1.1',   // port count (INTEGER)
        'zteBoardSerial'     => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.14.1.1',  // serial number (STRING)
        'zteBoardVersion'    => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.23.1.1',  // software version (STRING)
        'zteBoardSw'         => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.23.1.1',  // same as Version (kept for your code)

        'ifName'       => "1.3.6.1.2.1.31.1.1.1.1",
        'ifHighSpeed'  => "1.3.6.1.2.1.31.1.1.1.15",
        'ifAlias'      => "1.3.6.1.2.1.31.1.1.1.18",
        'adminstatus'  => "1.3.6.1.2.1.2.2.1.7",
        'ponstatus'    => "1.3.6.1.2.1.2.2.1.8",
        'ponuptime'    => "1.3.6.1.2.1.2.2.1.9",
        'iftype'       => "1.3.6.1.2.1.2.2.1.3",
        'zteUntaggedVlanList' => "1.3.6.1.4.1.3902.1082.40.50.2.1.4.1.6", // replace with your found OID
        'zteTaggedVlanList'   => "1.3.6.1.4.1.3902.1082.40.50.2.1.4.1.7", // replace with your found OID
        'zteTxpower' => '1.3.6.1.4.1.3902.1082.30.40.2.4.1.3',
        'zteRxpower' => '1.3.6.1.4.1.3902.1082.30.40.2.4.1.2',
        'zteuplinktype' => "1.3.6.1.4.1.3902.1082.30.20.2.2.3.1.6",
        'zteVlanIndex' => '1.3.6.1.2.1.17.7.1.4.3.1.1',
        'zteVlanDescription' => '1.3.6.1.4.1.3902.1082.40.50.2.1.2.1.2',
        'zteVlanRowStatus' => '1.3.6.1.4.1.3902.1082.40.50.2.1.2.1.50',
        'zteVlanIfConfVlanCmd' => '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.1',
        'zteVlanIfConfVlanList' => '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.2',
        'zteOntTr069ServerProfileUrl'=>'1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.2',
        'zteOntTr069ServerProfileUserName'=>'1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.4',
        'zteOntTr069ServerProfilePassword'=>'1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.5',
        'zxAnGponRmVeipAdminState'        => '1.3.6.1.4.1.3902.1082.500.20.2.13.2.1.2',
        'zxAnGponRmVeipIsPortAssigned'    => '1.3.6.1.4.1.3902.1082.500.20.2.13.2.1.5',
        'zxAnGponRmVeipProtoType'         => '1.3.6.1.4.1.3902.1082.500.20.2.13.2.1.6',
        'zxAnGponRmVeipAssignedPort'      => '1.3.6.1.4.1.3902.1082.500.20.2.13.2.1.7',
        'zxAnGponRmVeipHostId'            => '1.3.6.1.4.1.3902.1082.500.20.2.13.2.1.8',
        'zxAnGponRmTr069AcsAdminState'    => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.1',
        'zxAnGponRmTr069AcsUri'           => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.2',
        'zxAnGponRmTr069AcsValidation'    => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.3',
        'zxAnGponRmTr069AcsUsername'      => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.4',
        'zxAnGponRmTr069AcsPassword'      => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.5',
        'zxAnGponRmTr069AcsRealm'         => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.6',
        'zxAnGponRmTr069AssociatedTag'    => '1.3.6.1.4.1.3902.1082.500.20.2.14.2.1.7',
        'zteRangemin' => '1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.7',
        'zteRangemax' => '1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.8',

        // ------ ZTE createONT Mibs --------
        'zxGponOntRegMode' => '.1.3.6.1.4.1.3902.1012.3.28.1.1.12',
        'zxGponOntDevMgmtProvisionSn' => '.1.3.6.1.4.1.3902.1012.3.28.1.1.5',
        'zxGponOntDevMgmtTypeName' => '.1.3.6.1.4.1.3902.1012.3.28.1.1.1',
        'zxGponOntDevMgmtEntryStatus' => '.1.3.6.1.4.1.3902.1012.3.28.1.1.9',

        // ------ ZTE createServicePortForVlan MIBs --------
        'zxAnGponRmServiceMapEntry'     => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1',   // Table entry base

        // Columnar objects:
        'zxAnGponRmServiceName'         => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.1',  // Service name (index string)
        'zxAnGponRmServiceGemPort'      => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.2',  // GEM port index
        'zxAnGponRmServiceIfId'         => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.3',  // Interface ID/type (optional)
        'zxAnGponRmServiceMapType'      => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.4',  // Map type (1=cos, 2=vlan, 3=cosAndVlan, 4=transparent, 5=untag)
        'zxAnGponRmServiceMapCos'       => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.5',  // COS bitmask (optional)
        'zxAnGponRmServiceMapVid'       => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.6',  // VLAN list (OCTET STRING)
        'zxAnGponRmServiceRowStatus'    => '.1.3.6.1.4.1.3902.1082.500.20.2.7.2.1.50', // RowStatus (4=createAndGo, 6=destroy)

        // ---------- ZTE GPON Bandwidth (DBA) Profile (name-indexed) ----------
        'zteAnGponSrvBwPrfFixed'     => '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1.2', // zxAnGponSrvBwPrfFixed
        'zteAnGponSrvBwPrfAssured'   => '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1.3', // zxAnGponSrvBwPrfAssured
        'zteAnGponSrvBwPrfMaximum'   => '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1.4', // zxAnGponSrvBwPrfMaximum
        'zteAnGponSrvBwPrfType'      => '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1.5', // zxAnGponSrvBwPrfType
        'zteAnGponSrvBwPrfRowStatus' => '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1.50', // zxAnGponSrvBwPrfRowStatus

        // ---------- ZTE GPON Traffic Profile ----------
        'zteGponTrafficProfileIndex'       => '1.3.6.1.4.1.3902.1012.3.26.2.1.1',
        'zteGponTrafficProfileName'        => '1.3.6.1.4.1.3902.1012.3.26.2.1.2',
        'zteGponTrafficProfileSir'         => '1.3.6.1.4.1.3902.1012.3.26.2.1.3',
        'zteGponTrafficProfilePir'         => '1.3.6.1.4.1.3902.1012.3.26.2.1.4',
        'zteGponTrafficProfileEntryStatus' => '1.3.6.1.4.1.3902.1012.3.26.2.1.6',

        'zteActivateOnt' 				   => '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.1',
        'zteRemoveOnt'					   => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.50',
        'zteOnuMgmtTypeName'            => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.1',   // ONU type reference
        'zteOnuMgmtName'                => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2',   // Friendly name
        'zteOnuMgmtDesc'                => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.3',   // Description
        'zteOnuMgmtRegMode'             => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.5',   // Registration mode
        'zteOnuMgmtSn'                  => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.6',   // Serial (octet string)
        'zteOnuMgmtTargetStatus'        => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.10',  // omccReady/deactive
        'zteOnuMgmtVportMode'           => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.11',  // gemport/onu/manual
        'zteOnuMgmtDbaMode'             => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.12',  // sr/nsr/hybrid
        'zteOnuMgmtOmccProfile'         => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.13',  // OMCC bandwidth profile name
        'zteOnuMgmtEnableWithSn'        => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.14',  // Enable flag
        'zteOnuMgmtAuthPassCtrl'        => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.15',  // Authentication bitmap
        'zteOnuMgmtRowStatus'           => '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.50',  // RowStatus alias (same as zteRemoveOnt)
        'zteSrvTcontName'               => '1.3.6.1.4.1.3902.1082.500.10.2.3.4.1.2',   // zxAnGponSrvTcontName
        'zteSrvTcontBwProfile'          => '1.3.6.1.4.1.3902.1082.500.10.2.3.4.1.3',   // zxAnGponSrvTcontBwPrfName
        'zteSrvTcontAllocId'            => '1.3.6.1.4.1.3902.1082.500.10.2.3.4.1.4',   // zxAnGponSrvTcontAllocId
        'zteSrvTcontDbaGapMode'         => '1.3.6.1.4.1.3902.1082.500.10.2.3.4.1.5',   // zxAnGponSrvTcontDbaGapMode
        'zteSrvTcontRowStatus'          => '1.3.6.1.4.1.3902.1082.500.10.2.3.4.1.50',   // zxAnGponSrvTcontRowStatus
        'zteSrvGemPortName'             => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.2',   // zxAnGponSrvGemPortName
        'zteSrvGemPortTcontIndex'       => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.3',   // zxAnGponSrvGemPortTcontIndex
        'zteSrvGemPortId'               => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.4',   // zxAnGponSrvGemPortPortId
        'zteSrvGemPortQueueOfTcont'     => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.5',   // zxAnGponSrvGemPortQueueOfTcont
        'zteSrvGemPortEnable'           => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.6',   // zxAnGponSrvGemPortEnable
        'zteSrvGemPortDsQueueMapId'     => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.7',   // zxAnGponSrvGemPortDsQueueMapId
        'zteSrvGemPortUsQueueMapId'     => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.8',   // zxAnGponSrvGemPortUsQueueMapId
        'zteSrvGemPortEncrypt'          => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.9',   // zxAnGponSrvGemPortEncrypt
        'zteSrvGemPortUsTrafficPrf'     => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.10',  // zxAnGponSrvGemPortUsTrafficPrf
        'zteSrvGemPortDsTrafficPrf'     => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.11',  // zxAnGponSrvGemPortDsTrafficPrf
        'zteSrvGemPortRowStatus'        => '1.3.6.1.4.1.3902.1082.500.10.2.3.5.1.50',  // zxAnGponSrvGemPortRowStatus
        'zteSrvVportName'               => '1.3.6.1.4.1.3902.1082.500.10.2.3.6.1.2',   // zxAnGponSrvBpName
        'zteSrvVportMapType'            => '1.3.6.1.4.1.3902.1082.500.10.2.3.6.1.3',   // zxAnGponSrvBpMapType
        'zteSrvVportRowStatus'          => '1.3.6.1.4.1.3902.1082.500.10.2.3.6.1.50',  // zxAnGponSrvBpRowStatus
        'zteSrvVportMapCos'             => '1.3.6.1.4.1.3902.1082.500.10.2.3.7.1.1',   // zxAnGponSrvBpMapConfCos
        'zteSrvVportMapVid'             => '1.3.6.1.4.1.3902.1082.500.10.2.3.7.1.2',   // zxAnGponSrvBpMapConfVid
        'zteSrvVportMapRowStatus'       => '1.3.6.1.4.1.3902.1082.500.10.2.3.7.1.50',  // zxAnGponSrvBpMapConfRowStatus
        'zteVlanFilterModeForward'      => '1.3.6.1.4.1.3902.1082.500.20.2.4.58.1.1',  // zxAnGponRmVlanFiltModeFwdOper
        'zteVlanFilterModeRowStatus'    => '1.3.6.1.4.1.3902.1082.500.20.2.4.58.1.50', // zxAnGponRmVlanFiltModeRowStatus
        'zteVlanFilterRowStatus'        => '1.3.6.1.4.1.3902.1082.500.20.2.4.59.1.50', // zxAnGponRmVlanFilterRowStatus
        'zteServicePortDesc'            => '1.3.6.1.4.1.3902.1082.8.1.1.3',            // zxAnServicePortDesc
        'zteServicePortUserInVid'       => '1.3.6.1.4.1.3902.1082.8.1.1.5',            // zxAnUserInVid
        'zteServicePortRowStatus'       => '1.3.6.1.4.1.3902.1082.8.1.1.24',           // zxAnServicePortRowStatus

        // Operational status (Huawei-like “hwSlotOperStatus” counterpart)
        'zteBoardOperStatus' => '1.3.6.1.4.1.3902.1082.10.1.2.4.1.24.1.1',  // operational status (INTEGER)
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
        //'vlans' => ".1.3.6.1.4.1.2011.5.6.1.1.1.2",
        'vlans' => ".1.3.6.1.2.1.17.7.1.4.3.1.1",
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

    // ===== ZTE DBA Profile Helpers =====
    public function createDbaProfiles(): array
    {
        $profiles = [
            ['name' => 'ALBISMART_TCONT_1G', 'maxRate' => 1048000],
            ['name' => 'ALBISMART_MNG_10M',  'maxRate' => 10480],
        ];

        $results = [];
        foreach ($profiles as $p) {
            $results[] = $this->createDbaProfile($p['name'], $p['maxRate']);
        }

        return $results;
    }

    public function createIpTrafficTables(): array
    {
        $profiles = [
            ['name' => 'ALBISMART-1G-Traffic', 'sir' => 1024000, 'pir' => 1024000],
            ['name' => 'ALBISMART_MNG_10M',    'sir' => 10240,   'pir' => 10240],
        ];

        $results = [];
        foreach ($profiles as $p) {
            $results[] = $this->createIpTrafficTable(
                $p['name'],
                $p['sir'],
                $p['pir']
            );
        }

        return $results;
    }

    public function createDbaProfile(
        string $dbaProfileName = 'ALBISMART_TCONT_1G',
        int $maxRate = 1048000
    ): array {
        // Build ZTE index "<len>.<ASCII...>"
        $zteIndex = $this->zteNameToIndex($dbaProfileName);

        // ZTE DBA/Bandwidth Profile MIB
        $BASE        = '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1';
        $OID_FIXED   = "$BASE.2.$zteIndex";
        $OID_ASSURED = "$BASE.3.$zteIndex";
        $OID_MAX     = "$BASE.4.$zteIndex";
        $OID_TYPE    = "$BASE.5.$zteIndex";
        $OID_ROW     = "$BASE.50.$zteIndex";

        // Defaults
        $fixedKbps   = 64;
        $assuredKbps = 64;
        $type        = 5;

        $s = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $s->exceptions_enabled = SNMP::ERRNO_ANY;

        $getVal = static function (SNMP $snmp, string $oid) {
            $v = @$snmp->get($oid);
            if ($v === false) return null;
            if (is_string($v) && strpos($v, ':') !== false) {
                $v = trim(substr($v, strpos($v, ':') + 1));
            }
            return (is_numeric($v) ? (int)$v : $v);
        };

        try {
            // --- Step 0: check if profile exists by walking RowStatus column ---
            $exists = false;
            $rows = @$s->walk("$BASE.50");
            if (is_array($rows)) {
                foreach ($rows as $oid => $val) {
                    if (str_ends_with($oid, ".$zteIndex")) {
                        $exists = true;
                        break;
                    }
                }
            }

            if ($exists) {
                // Already exists → just return values
                return [
                    'name'        => $dbaProfileName,
                    'index'       => $zteIndex,
                    'fixedKbps'   => $getVal($s, $OID_FIXED),
                    'assuredKbps' => $getVal($s, $OID_ASSURED),
                    'maximumKbps' => $getVal($s, $OID_MAX),
                    'type'        => $getVal($s, $OID_TYPE),
                    'rowStatus'   => $getVal($s, $OID_ROW),
                    'existed'     => true,
                ];
            }

            // --- Otherwise, create the new row ---
            $done = false;

            try {
                // Fast path: createAndGo in one PDU
                $s->set(
                    [$OID_FIXED, $OID_ASSURED, $OID_MAX, $OID_TYPE, $OID_ROW],
                    ['i','i','i','i','i'],
                    [$fixedKbps, $assuredKbps, $maxRate, $type, 4]
                );
                $done = true;
            } catch (\Throwable $e) {
                // fallback will be tried below
            }

            if (!$done) {
                // Robust path: createAndWait → set fields → active
                $s->set([$OID_ROW], ['i'], [5]); // createAndWait
                $s->set([$OID_FIXED, $OID_ASSURED, $OID_MAX, $OID_TYPE],
                    ['i','i','i','i'],
                    [$fixedKbps, $assuredKbps, $maxRate, $type]
                );
                $s->set([$OID_ROW], ['i'], [1]); // active
            }

            return [
                'name'        => $dbaProfileName,
                'index'       => $zteIndex,
                'fixedKbps'   => $getVal($s, $OID_FIXED),
                'assuredKbps' => $getVal($s, $OID_ASSURED),
                'maximumKbps' => $getVal($s, $OID_MAX),
                'type'        => $getVal($s, $OID_TYPE),
                'rowStatus'   => $getVal($s, $OID_ROW),
                'existed'     => false,
            ];

        } finally {
            $s->close();
        }
    }

    protected function zteNameToIndex(string $name): string
    {
        $bytes = unpack('C*', $name);
        return strlen($name) . '.' . implode('.', $bytes);
    }
    public function createIpTrafficTable(
        string $profileName = 'ALBISMART-1G-Traffic',
        int $sir = 1024000,
        int $pir = 1024000,
        int $cbs = 0,
        int $pbs = 0
    ): array {
        $idx = $this->zteNameToIndex($profileName);

        $BASE    = '1.3.6.1.4.1.3902.1082.500.10.2.1.3.1';
        $OID_SIR = "$BASE.2.$idx";
        $OID_PIR = "$BASE.3.$idx";
        $OID_CBS = "$BASE.4.$idx";
        $OID_PBS = "$BASE.5.$idx";
        $OID_ROW = "$BASE.50.$idx";

        $s = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $s->exceptions_enabled = SNMP::ERRNO_ANY;

        $getVal = static function (SNMP $snmp, string $oid) {
            $v = @$snmp->get($oid);
            if ($v === false) return null;
            if (is_string($v) && strpos($v, ':') !== false) {
                $v = trim(substr($v, strpos($v, ':') + 1));
            }
            return (is_numeric($v) ? (int)$v : $v);
        };

        try {
            // --- Step 0: check if row exists ---
            $exists = false;
            $rows = @$s->walk("$BASE.50");
            if (is_array($rows)) {
                foreach ($rows as $oid => $val) {
                    if (str_ends_with($oid, ".$idx")) {
                        $exists = true;
                        break;
                    }
                }
            }

            if ($exists) {
                // Row already exists, just read values back
                return [
                    'name'      => $profileName,
                    'sir'       => $getVal($s, $OID_SIR),
                    'pir'       => $getVal($s, $OID_PIR),
                    'cbs'       => $getVal($s, $OID_CBS),
                    'pbs'       => $getVal($s, $OID_PBS),
                    'rowStatus' => $getVal($s, $OID_ROW),
                    'index'     => $idx,
                    'existed'   => true,
                ];
            }

            // --- Otherwise, create ---
            $done = false;
            try {
                // try fast path: all values + createAndGo
                $s->set([$OID_SIR,$OID_PIR,$OID_CBS,$OID_PBS,$OID_ROW],
                        ['i','i','i','i','i'],
                        [$sir,$pir,$cbs,$pbs,4]);
                $done = true;
            } catch (\Throwable $e) {
                // fall back if ZTE rejects createAndGo in same PDU
            }

            if (!$done) {
                $s->set([$OID_ROW], ['i'], [5]); // createAndWait
                $s->set([$OID_SIR,$OID_PIR,$OID_CBS,$OID_PBS],
                        ['i','i','i','i'],
                        [$sir,$pir,$cbs,$pbs]);
                $s->set([$OID_ROW], ['i'], [1]); // active
            }

            return [
                'name'      => $profileName,
                'sir'       => $getVal($s, $OID_SIR),
                'pir'       => $getVal($s, $OID_PIR),
                'cbs'       => $getVal($s, $OID_CBS),
                'pbs'       => $getVal($s, $OID_PBS),
                'rowStatus' => $getVal($s, $OID_ROW),
                'index'     => $idx,
                'existed'   => false,
            ];
        } finally {
            $s->close();
        }
    }

    public function removeDbaProfile(string $dbaProfileName = 'ALBISMART_TCONT_1G'): bool
    {
        // Build ZTE index "<len>.<ASCII...>"
        $bytes    = unpack('C*', $dbaProfileName);
        $zteIndex = strlen($dbaProfileName) . '.' . implode('.', $bytes);

        $BASE    = '1.3.6.1.4.1.3902.1082.500.10.2.1.2.1';
        $OID_ROW = "$BASE.50.$zteIndex";

        $s = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $s->exceptions_enabled = SNMP::ERRNO_ANY;

        try {
            // set RowStatus = 6 (destroy)
            $s->set([$OID_ROW], ['i'], [6]);
            return true;
        } catch (\Throwable $e) {
            // log or rethrow if you want
            return false;
        } finally {
            $s->close();
        }
    }

    public function createSrvProfileOnt(string $model, $voipPorts, $ethernetPorts, $catTv, $olt = null): array
    {
        // 1) Resolve OLT context automatically or via optional argument
        $olt = $olt ?? $this->olt ?? $this->model ?? null;
        if (!$olt || !isset($olt->olt_ip)) {
            throw new \RuntimeException("OLT context not found in ZTE::createSrvProfileOnt().");
        }

        // 2) Normalize adaptive/empty values
        $voipPorts     = ($voipPorts == 'adaptive')     ? 1 : (int)$voipPorts;
        $ethernetPorts = ($ethernetPorts == 'adaptive') ? 4 : (int)$ethernetPorts;
        $catTv         = ($catTv == 'adaptive')         ? 1 : (int)$catTv;
        $wifiPorts     = (int)($this->model->integrations['internet']['onu_type']['wifi_port'] ?? 0);

        // 3) Extract OLT connection info
        $host       = (string)($olt->olt_ip ?? $olt->host ?? '');
        $telnetPort = (int)($olt->telnet_port ?? 23);
        $user       = (string)($olt->telnet_username ?? $olt->username ?? 'admin');
        $pass       = (string)($olt->telnet_password ?? $olt->password ?? 'zte123');

        if ($host === '' || $user === '' || $pass === '') {
            throw new \RuntimeException("Missing OLT connection parameters (host/user/pass).");
        }
        if ($telnetPort < 1 || $telnetPort > 65535) {
            throw new \RuntimeException("Invalid telnet port: {$telnetPort}");
        }

        // 4) Sanitize host (remove SNMP port if present)
        if (strpos($host, ':') !== false) {
            [$host, ] = explode(':', $host, 2);
        }

        // 5) Locate Expect script
        $script = storage_path('Telnet/zteCreateONUtype.sh');
        if (!is_file($script)) {
            $script = '/api/storage/Telnet/zteCreateONUtype.sh';
        }
        if (!is_file($script) || !is_readable($script)) {
            throw new \RuntimeException("Script not found or not readable: {$script}");
        }
        if (!is_executable($script)) {
            @chmod($script, 0755);
        }

        // 6) Build arguments (same as provisioning script)
        $argv = [
            '/usr/bin/expect',
            $script,
            (string)$host,
            (string)$telnetPort,
            (string)$user,
            (string)$pass,
            (string)$model,
            (string)$voipPorts,
            (string)$ethernetPorts,
            (string)$catTv,
            (string)$wifiPorts,
        ];

        // 7) Mask password for logs
        $argvMasked = $argv;
        if (isset($argvMasked[5])) {
            $argvMasked[5] = '******';
        }

        $cmd       = implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1';
        $cmdMasked = implode(' ', array_map('escapeshellarg', $argvMasked)) . ' 2>&1';

        // 8) Execute command
        $lines = [];
        $rc    = 0;
        exec($cmd, $lines, $rc);
        $stdout = implode("\n", (array)$lines);
        $exit   = (int)$rc;

        // 9) Log execution for traceability
        logger()->info('ZTE createSrvProfileOnt executed', [
            'cmd'      => $cmdMasked,
            'exitCode' => $exit,
            'stdout'   => \Illuminate\Support\Str::limit($stdout, 2000),
            'olt_ip'   => $host,
            'telnet'   => $telnetPort,
            'model'    => $model,
            'ports'    => [
                'voip' => $voipPorts,
                'eth'  => $ethernetPorts,
                'catv' => $catTv,
                'wifi' => $wifiPorts,
            ],
        ]);

        // 10) Determine success status
        $status = 'error';
        if (stripos($stdout, 'Success:') !== false && $exit === 0) {
            $status = 'success';
        }

        // 11) Return structured response
        return [
            'model'          => $model,
            'voip_ports'     => $voipPorts,
            'ethernet_ports' => $ethernetPorts,
            'cat_tv'         => $catTv,
            'wifi_ports'     => $wifiPorts,
            'status'         => $status,
            'output'         => $stdout,
            'command'        => $cmdMasked,
        ];
    }

    public function removeSrvProfileOnt($model)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->valueretrieval = SNMP_VALUE_PLAIN;
        $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;

        $modelAscii = implode('.', unpack('C*', $model));
        $oidRowStatus = "1.3.6.1.4.1.3902.1082.500.1.2.2.2.1.50.{$modelAscii}";

        try {
            @$session->set($oidRowStatus, 'i', 6);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'model' => $model,
            'oid'   => $oidRowStatus,
            'status'=> 'ok',
        ];
    }

    public function removeIPTrafficTable(string $trafficProfileName = 'ALBISMART-1G-Traffic'): bool
    {
        // Build ZTE index "<len>.<ASCII...>"
        $bytes    = unpack('C*', $trafficProfileName);
        $zteIndex = strlen($trafficProfileName) . '.' . implode('.', $bytes);

        $BASE    = '1.3.6.1.4.1.3902.1082.500.10.2.1.3.1';
        $OID_ROW = "$BASE.50.$zteIndex";

        $s = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $s->exceptions_enabled = SNMP::ERRNO_ANY;

        try {
            // set RowStatus = 6 (destroy)
            $s->set([$OID_ROW], ['i'], [6]);
            return true;
        } catch (\Throwable $e) {
            // log or rethrow if needed
            return false;
        } finally {
            $s->close();
        }
    }

    public function createTR069OltProfiles(
        $profileNameTr069 = "AlbismartTr069",
        $ip = null,
        $port = '7547',
        $username = 'acs',
        $password = 'g3n1eacs.,2o23'
    ) {
        $resolvedIp = $this->resolveTr069IpAddress($ip);
        $acsUrl     = $this->buildTr069UrlFromProfile($resolvedIp, $port);

        return [
            'profileNameTr069' => $profileNameTr069,
            'index'            => implode('.', unpack('C*', $profileNameTr069)),
            'url'              => $acsUrl,
            'ip'               => $resolvedIp,
            'port'             => $port,
            'username'         => $username,
            'password'         => $password,
            'existed'          => false,
            'activated_via'    => 'database',
        ];
    }

    public function removeTR069OltProfiles($profileNameTr069 = "AlbismartTr069")
    {
        // ZTE OLTs do not persist TR-069 profiles, so removal is a no-op.
        return true;
    }

    private function resolveTr069IpAddress(?string $ip): ?string
    {
        if (!empty($ip)) {
            return $ip;
        }

        $output = [];
        @exec("ip route | grep src | awk -F 'src' '{print \$NF; exit}' | awk '{print \$1}'", $output);
        if (is_array($output) && isset($output[0])) {
            $candidate = trim((string)$output[0]);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    private function buildTr069UrlFromProfile(?string $ip, ?string $port, ?string $path = null, ?string $rawUrl = null): ?string
    {
        if (!empty($rawUrl)) {
            return $rawUrl;
        }

        if (empty($ip)) {
            return null;
        }

        $port = $port ?: '7547';
        $path = $path ?? '/acs';
        $path = '/' . ltrim($path, '/');

        return sprintf('http://%s:%s%s', $ip, $port, $path);
    }

    /**
     * @return string[]
     */

    public function getServiceProfileNames()
    {
        // ZTE-AN-PON-BASE-MIB → zxAnPonOnuTypePonType
        $oid = '1.3.6.1.4.1.3902.1082.500.1.2.2.2.1.2';

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->valueretrieval = SNMP_VALUE_PLAIN;

        try {
            $rows = $session->walk($oid);

            $list = [];
            foreach ($rows as $key => $status) {
                $indexPart = substr($key, strlen($oid) + 1);
                if (empty($indexPart)) continue;

                // dotted OID index → bytes
                $bytes = array_map('intval', explode('.', $indexPart));

                // remove first byte if it equals the remaining length
                if ($bytes && $bytes[0] === count($bytes) - 1) {
                    array_shift($bytes);
                }

                // convert to string
                $name = pack('C*', ...$bytes);

                // strip any non-printable ASCII (e.g., \f, \u0004, etc.)
                $name = preg_replace('/[^\x20-\x7E]/', '', $name);

                if (!empty($name)) {
                    $list[] = trim($name);
                }
            }

            $session->close();
            sort($list, SORT_NATURAL | SORT_FLAG_CASE);
            return $list;

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }
    }

    public function getLineProfileNames() { return []; }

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


    //ZTE create ONT function
    private function createOnuViaSnmp(AppModel $olt, AppModel $onu, string $ontType, string $name, string $description, ?int $preferredOntId = null, ?string $omccProfile = null): array
    {
        $ponIndex = (int)($onu->interfaceindex ?? 0);
        if ($ponIndex <= 0) {
            throw new \InvalidArgumentException("Invalid PON interface index for ONU '{$onu->id}'.");
        }

        $serialSource = (string)($onu->rawsn ?: $onu->sn ?: '');
        if ($serialSource === '') {
            throw new \InvalidArgumentException("ONU serial missing (rawsn/sn).");
        }

        $normalizedSerial = $this->normalizeZteSerial($serialSource);
        $rawSerialHex     = strtoupper(snToRawSN($normalizedSerial));

        if (strlen($rawSerialHex) !== 16) {
            $byteLength = (int)(strlen($rawSerialHex) / 2);
            throw new \RuntimeException("Unexpected ZTE serial length (expected 8 bytes, got '{$byteLength}').");
        }

        $ontId = $preferredOntId ?? $this->findNextFreeOnuId($ponIndex);
        if ($ontId === null) {
            throw new \RuntimeException("No free ONU-ID found on interface index {$ponIndex}.");
        }

        $session = $this->openSnmpSession();

        $suffix = "{$ponIndex}.{$ontId}";

        // ZTE expects strings without trailing spaces and within size limits.
        $ontType      = substr(trim($ontType), 0, 64);
        if ($ontType === '') {
            throw new \RuntimeException("ONU type is required for SNMP provisioning.");
        }
        $ontTypeHex   = strtoupper(bin2hex($ontType));
        $omccProfile = $omccProfile !== null ? substr(trim($omccProfile), 0, 64) : null;

        try {
            // 1) Minimal mandatory fields + createAndGo in a single SET (order matters)
            $session->set(
                [
                    "{$this->mibs['zteOnuMgmtRegMode']}.$suffix",
                    "{$this->mibs['zteOnuMgmtSn']}.$suffix",
                    "{$this->mibs['zteOnuMgmtTypeName']}.$suffix",
                    "{$this->mibs['zteOnuMgmtRowStatus']}.$suffix",
                ],
                ['i', 'x', 'x', 'i'],
                [
                    1,            // regModeSn(1)
                    $rawSerialHex,
                    $ontTypeHex,
                    4,            // createAndGo(4)
                ]
            );

            // 2) Optional defaults after creation.
            $postCreateOids   = [];
            $postCreateTypes  = [];
            $postCreateValues = [];

            $postCreateOids[]   = "{$this->mibs['zteOnuMgmtTargetStatus']}.$suffix";
            $postCreateTypes[]  = 'i';
            $postCreateValues[] = 2; // omccReady(2)

            $postCreateOids[]   = "{$this->mibs['zteOnuMgmtVportMode']}.$suffix";
            $postCreateTypes[]  = 'i';
            $postCreateValues[] = 1; // gemport(1)

            if ($omccProfile !== null && $omccProfile !== '') {
                $postCreateOids[]   = "{$this->mibs['zteOnuMgmtOmccProfile']}.$suffix";
                $postCreateTypes[]  = 's';
                $postCreateValues[] = $omccProfile;
            }

            $postCreateOids[]   = "{$this->mibs['zteOnuMgmtEnableWithSn']}.$suffix";
            $postCreateTypes[]  = 'i';
            $postCreateValues[] = 1; // enabled(1)

            if (!empty($postCreateOids)) {
                $session->set($postCreateOids, $postCreateTypes, $postCreateValues);
            }
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        logger()->info('ZTE SNMP: ONU created', [
            'olt'        => $olt->name ?? $this->host,
            'pon_index'  => $ponIndex,
            'ont_id'     => $ontId,
            'serial'     => $normalizedSerial,
            'type'       => $ontType,
        ]);

        return [
            'ont_id'     => $ontId,
            'serial'     => $normalizedSerial,
            'pon_index'  => $ponIndex,
        ];
    }

    private function openSnmpSession(): \SNMP
    {
        $session = new \SNMP(\SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->exceptions_enabled = \SNMP::ERRNO_ANY;
        $session->valueretrieval     = SNMP_VALUE_PLAIN;
        return $session;
    }

    private function formatSnmpStringIndex(string $value): string
    {
        $bytes = unpack('C*', $value);
        $bytes = $bytes ? array_values($bytes) : [];
        return strlen($value) . '.' . implode('.', $bytes);
    }

    private function buildPonOnuIfIndex(int $type, int $id): int
    {
        return (($type & 0xFFFF) << 16) | ($id & 0xFFFF);
    }

    private function setVlanFilterMode(\SNMP $session, int $ifIndex, int $onuIndex, int $onuIfIndex, int $mode): void
    {
        $oid    = "{$this->mibs['zteVlanFilterModeForward']}.$ifIndex.$onuIndex.$onuIfIndex";
        $oidRow = "{$this->mibs['zteVlanFilterModeRowStatus']}.$ifIndex.$onuIndex.$onuIfIndex";

        $session->set([$oid, $oidRow], ['i', 'i'], [$mode, 4]);
    }

    private function setVlanFilter(\SNMP $session, int $ifIndex, int $onuIndex, int $onuIfIndex, int $vlan, int $cos = 0): void
    {
        $tci = (($cos & 0x7) << 13) | ($vlan & 0x0FFF);
        $oid = "{$this->mibs['zteVlanFilterRowStatus']}.$ifIndex.$onuIndex.$onuIfIndex.$tci";
        $session->set([$oid], ['i'], [4]);
    }

    private function createServiceMapEntry(
        \SNMP $session,
        int $ifIndex,
        int $onuIndex,
        string $serviceName,
        int $gemPort,
        int $vlan,
        int $cos,
        int $ifType,
        int $ifId
    ): void {
        $index           = $this->formatSnmpStringIndex($serviceName);
        $ifIdentifier    = $this->buildPonOnuIfIndex($ifType, $ifId);
        $vlanOctets      = pack('n', $vlan) . str_repeat("\x00", 22);
        $cosMask         = 1 << max(0, min($cos, 7));

        $session->set(
            [
                "{$this->mibs['zxAnGponRmServiceGemPort']}.$ifIndex.$onuIndex.$index",
                "{$this->mibs['zxAnGponRmServiceIfId']}.$ifIndex.$onuIndex.$index",
                "{$this->mibs['zxAnGponRmServiceMapType']}.$ifIndex.$onuIndex.$index",
                "{$this->mibs['zxAnGponRmServiceMapCos']}.$ifIndex.$onuIndex.$index",
                "{$this->mibs['zxAnGponRmServiceMapVid']}.$ifIndex.$onuIndex.$index",
                "{$this->mibs['zxAnGponRmServiceRowStatus']}.$ifIndex.$onuIndex.$index",
            ],
            ['i', 'i', 'i', 'i', 'x', 'i'],
            [
                $gemPort,
                $ifIdentifier,
                2,
                $cosMask,
                $vlanOctets,
                4,
            ]
        );
    }

    private function lookupZteServicePortId(int $ifIndex, int $vlan): ?int
    {
        $oid = $this->mibs['zteServicePortUserInVid'] ?? null;
        if (!$oid) {
            return null;
        }

        $walk = @snmp2_real_walk($this->host, $this->writeCommunity, $oid, 100000, 2);
        if (!is_array($walk)) {
            return null;
        }

        foreach ($walk as $key => $value) {
            $parts = explode('.', $key);
            $count = count($parts);
            if ($count < 2) {
                continue;
            }
            $servicePortId   = (int)$parts[$count - 1];
            $bridgePortIndex = (int)$parts[$count - 2];

            if ($bridgePortIndex !== $ifIndex) {
                continue;
            }

            $vid = clearSNMPResult($value);
            if ((int)$vid === (int)$vlan) {
                return $servicePortId;
            }
        }

        return null;
    }

    private function configureTcont(int $ifIndex, int $ontId, int $tcontIndex, string $profileName): void
    {
        $suffix  = "{$ifIndex}.{$ontId}.{$tcontIndex}";
        $name    = substr(trim("tcont{$tcontIndex}"), 0, 64);
        $profile = substr(trim($profileName ?: 'ALBISMART_TCONT_1G'), 0, 64);

        $session = $this->openSnmpSession();

        try {
            // Grouped SET mirroring manual snmpset sequence
            $session->set(
                [
                    "{$this->mibs['zteSrvTcontName']}.$suffix",
                    "{$this->mibs['zteSrvTcontBwProfile']}.$suffix",
                    "{$this->mibs['zteSrvTcontRowStatus']}.$suffix",
                ],
                ['s', 's', 'i'],
                [
                    $name,
                    $profile,
                    4, // createAndGo
                ]
            );

            logger()->info('ZTE SNMP: TCONT setup', [
                'ifIndex' => $ifIndex,
                'ontId'   => $ontId,
                'tcont'   => $tcontIndex,
                'profile' => $profile,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function configureGemPort(int $ifIndex, int $ontId, int $gemIndex, int $tcontIndex, string $downstreamProfile, string $upstreamProfile): void
    {
        $suffix        = "{$ifIndex}.{$ontId}.{$gemIndex}";
        $name          = substr(trim(strtolower("gemport{$gemIndex}")), 0, 63);
        $downstreamPrf = substr(trim($downstreamProfile ?: $upstreamProfile), 0, 64);
        $upstreamPrf   = substr(trim($upstreamProfile ?: $downstreamProfile), 0, 64);

        $session = $this->openSnmpSession();

        try {
            // Minimal create set (name, T-CONT index, traffic profiles, RowStatus)
            $session->set(
                [
                    "{$this->mibs['zteSrvGemPortName']}.$suffix",
                    "{$this->mibs['zteSrvGemPortTcontIndex']}.$suffix",
                    "{$this->mibs['zteSrvGemPortDsTrafficPrf']}.$suffix",
                    "{$this->mibs['zteSrvGemPortUsTrafficPrf']}.$suffix",
                    "{$this->mibs['zteSrvGemPortRowStatus']}.$suffix",
                ],
                ['s', 'i', 's', 's', 'i'],
                [
                    $name,
                    $tcontIndex,
                    $downstreamPrf,
                    $upstreamPrf,
                    4, // createAndGo
                ]
            );

            logger()->info('ZTE SNMP: GEM created', [
                'ifIndex'   => $ifIndex,
                'ontId'     => $ontId,
                'gemIndex'  => $gemIndex,
                'tcontIndex'=> $tcontIndex,
                'dsProfile' => $downstreamPrf,
                'usProfile' => $upstreamPrf,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function configureVport(int $ifIndex, int $ontId, int $vportId, $name = null, int $mapType = 4): void
    {
        $suffix = "{$ifIndex}.{$ontId}.{$vportId}";
        $name   = $name !== null ? substr(trim($name), 0, 128) : "VPORT{$vportId}";

        $session = $this->openSnmpSession();

        try {
            $session->set(
                [
                    "{$this->mibs['zteSrvVportName']}.$suffix",
                    "{$this->mibs['zteSrvVportMapType']}.$suffix",
                ],
                ['s', 'i'],
                [
                    $name,
                    $mapType, // default oneToOne(4)
                ]
            );

            $session->set(
                ["{$this->mibs['zteSrvVportRowStatus']}.$suffix"],
                ['i'],
                [4]
            );
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function configureVportGemMapping(int $ifIndex, int $ontId, int $vportId, int $gemIndex, int $vlan, int $cos = 0): void
    {
        $suffix = "{$ifIndex}.{$ontId}.{$vportId}.{$gemIndex}.{$cos}.{$vlan}";

        $session = $this->openSnmpSession();

        try {
            $session->set(
                [
                    "{$this->mibs['zteSrvVportMapCos']}.$suffix",
                    "{$this->mibs['zteSrvVportMapVid']}.$suffix",
                ],
                ['i', 'i'],
                [
                    $cos,
                    $vlan,
                ]
            );

            $session->set(
                ["{$this->mibs['zteSrvVportMapRowStatus']}.$suffix"],
                ['i'],
                [4]
            );
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function ensureSnmpTcontGem(int $ifIndex, int $ontId): void
    {
        $profiles = [
            [
                'tcont'          => 1,
                'tcont_profile'  => 'ALBISMART_MNG_10M',
                'gem'            => 1,
                'downstream_prf' => 'ALBISMART_MNG_10M',
                'upstream_prf'   => 'ALBISMART_MNG_10M',
            ],
            [
                'tcont'          => 2,
                'tcont_profile'  => 'ALBISMART_TCONT_1G',
                'gem'            => 2,
                'downstream_prf' => 'ALBISMART-1G-Traffic',
                'upstream_prf'   => 'ALBISMART-1G-Traffic',
            ],
        ];

        foreach ($profiles as $profile) {
            try {
                $this->configureTcont(
                    $ifIndex,
                    $ontId,
                    $profile['tcont'],
                    $profile['tcont_profile']
                );
            } catch (\Throwable $e) {
                logger()->warning('ZTE SNMP: configureTcont failed', [
                    'ifIndex' => $ifIndex,
                    'ontId'   => $ontId,
                    'tcont'   => $profile['tcont'],
                    'error'   => $e->getMessage(),
                ]);
            }

            try {
                $this->configureGemPort(
                    $ifIndex,
                    $ontId,
                    $profile['gem'],
                    $profile['tcont'],
                    $profile['downstream_prf'],
                    $profile['upstream_prf']
                );
            } catch (\Throwable $e) {
                logger()->warning('ZTE SNMP: configureGemPort failed', [
                    'ifIndex'  => $ifIndex,
                    'ontId'    => $ontId,
                    'gemIndex' => $profile['gem'],
                    'error'    => $e->getMessage(),
                ]);
            }
        }
    }

    public function createOnt($interfaceindex, $rawsn, $ontLineprofileName, $ontSrvprofileName, $description)
    {
        // --- Resolve F/S/P
        [$frame, $slot, $port] = $this->resolveFspFromInterfaceIndex((string)$interfaceindex);
        $ponIdx = "{$frame}.{$slot}.{$port}";

        // --- Validate SN
        $sn = trim((string)$rawsn);
        if ($sn === '') {
            throw new \InvalidArgumentException("Serial is empty; cannot create ONU on {$ponIdx}");
        }

        // --- SNMP session (for checking/free slot + later config)
        $session = new \SNMP(\SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->exceptions_enabled = \SNMP::ERRNO_ANY;
        snmp_set_valueretrieval(\SNMP_VALUE_PLAIN);

        // 1) Find next free ONU-ID (1..128)
        $oidSn = $this->mibs['zxGponOntDevMgmtProvisionSn'];
        $ontId = null;
        foreach (range(1, 128) as $n) {
            try {
                $val = $session->get("{$oidSn}.{$ponIdx}.{$n}");
                if ($val === '' || stripos($val, 'No Such Instance') !== false) {
                    $ontId = $n;
                    break;
                }
            } catch (\Throwable $e) {
                if (stripos($e->getMessage(), 'No Such') !== false) {
                    $ontId = $n;
                    break;
                }
            }
        }

        if ($ontId === null) {
            $session->close();
            throw new \RuntimeException("No available ONU index found on {$ponIdx}");
        }

        // --- Prepare Telnet command
        $portTelnet = $this->olt->telnet_port ? $this->olt->telnet_port : 23;
        $user       = escapeshellarg($this->olt->telnet_username);
        $pass       = escapeshellarg($this->olt->telnet_password);
        $snEsc      = escapeshellarg($sn);
        $nameEsc    = escapeshellarg($description ?: "ONU_{$sn}");
        $descEsc    = escapeshellarg($description ?: "auto-provisioned");
        $lineEsc    = escapeshellarg($ontLineprofileName ?: 'SMARTOLT-1G-UP');
        $srvEsc     = escapeshellarg($ontSrvprofileName ?: 'SMARTOLT-1G-DOWN');
        $vlan       = (int)($this->default_vlan ?? 100);

        $script = base_path('storage/Telnet/zte_provision.php');

        // Example: php storage/Telnet/zte_provision.php <host> <port> <user> <pass> <frame> <slot> <port> <onu_id> <serial> <vlan> <name> <desc>
        $cmd = escapeshellcmd("php {$script} {$this->host} {$portTelnet} {$user} {$pass} {$frame} {$slot} {$port} {$ontId} {$snEsc} {$vlan} {$nameEsc} {$descEsc}");

        // --- Run Telnet provisioning
        exec($cmd . " 2>&1", $output, $retCode);
        $outputText = implode("\n", $output);

        if ($retCode !== 0 || stripos($outputText, 'ERROR:') !== false) {
            $session->close();
            throw new \RuntimeException("Telnet provisioning failed: {$outputText}");
        }

        if (stripos($outputText, 'DONE') === false) {
            logger()->warning("ZTE Telnet script did not return DONE marker", ['output' => $outputText]);
        }

        // --- Telnet success: continue SNMP post-configuration
        $idxStr = "{$ponIdx}.{$ontId}";

        try {
            // Description
            if (!empty($this->mibs['zxGponOntDevMgmtOntDesc'])) {
                @$session->set("{$this->mibs['zxGponOntDevMgmtOntDesc']}.{$idxStr}", 's', $description ?: "ONU_{$sn}");
            }

            // Optional service-profile via SNMP (if supported)
            if (!empty($this->mibs['zxGponOntDevMgmtServiceProfile']) && $ontSrvprofileName) {
                @$session->set("{$this->mibs['zxGponOntDevMgmtServiceProfile']}.{$idxStr}", 's', $ontSrvprofileName);
            }

            // Optional line-profile (if writable)
            if (!empty($this->mibs['zxGponOntDevMgmtTypeName']) && $ontLineprofileName) {
                @$session->set("{$this->mibs['zxGponOntDevMgmtTypeName']}.{$idxStr}", 's', $ontLineprofileName);
            }

            // Example VLAN or GEM config (optional)
            if (!empty($this->mibs['zxGponOntVlanProfile'])) {
                @$session->set("{$this->mibs['zxGponOntVlanProfile']}.{$idxStr}", 'i', $vlan);
            }

        } catch (\Throwable $e) {
            logger()->error('ZTE SNMP post-config failed', [
                'fspon' => $ponIdx,
                'ontId' => $ontId,
                'error' => $e->getMessage(),
            ]);
        }

        $session->close();
        logger()->info("ZTE ONU created via Telnet and SNMP post-config complete", [
            'olt'   => $this->host,
            'fsp'   => $ponIdx,
            'ontId' => $ontId,
            'sn'    => $sn,
        ]);

        return $ontId;
    }


    public function removeOnt($interfaceindex, $ontId)
    {
        $host = $this->host;
        $community = $this->writeCommunity;
        $oid = "{$this->mibs['zteRemoveOnt']}.$interfaceindex.$ontId"; // zxAnGponOnuMgmtRowStatus

        logger()->info('ZTE removeOnt: start', [
            'host'            => $host,
            'community'       => $community,
            'oid'             => $oid,
            'interfaceindex'  => $interfaceindex,
            'ontId'           => $ontId,
        ]);

        $s = new SNMP(SNMP::VERSION_2C, $host, $community, 1000000, 1);
        $s->valueretrieval = SNMP_VALUE_PLAIN;
        $s->quick_print = true;
        $s->exceptions_enabled = SNMP::ERRNO_ANY;

        try {
            // --- Step 1: Read current value (if any)
            $status = null;
            try {
                $status = $s->get($oid);
                logger()->debug('ZTE removeOnt: current RowStatus value read', [
                    'oid' => $oid,
                    'value' => $status,
                ]);
            } catch (\Throwable $e) {
                logger()->warning('ZTE removeOnt: unable to read current value', [
                    'oid' => $oid,
                    'error' => $e->getMessage(),
                ]);
            }

            // --- Step 2: Attempt SNMP SET (destroy)
            logger()->info('ZTE removeOnt: sending SNMP SET destroy(6)', [
                'oid' => $oid,
                'value' => 6,
            ]);

            $result = $s->set($oid, 'i', 6);

            logger()->info('ZTE removeOnt: SNMP SET result', [
                'oid' => $oid,
                'result' => $result,
            ]);

            // --- Step 3: Verification
            usleep(300000); // wait 300ms
            try {
                $verify = $s->get($oid);
                logger()->info('ZTE removeOnt: verification read', [
                    'oid' => $oid,
                    'response' => $verify,
                ]);
            } catch (\Throwable $e) {
                logger()->warning('ZTE removeOnt: verification read failed', [
                    'oid' => $oid,
                    'error' => $e->getMessage(),
                ]);
                $verify = false;
            }

            // --- Step 4: Interpret result
            if ($verify === false || stripos($verify, 'No Such') !== false) {
                logger()->info('ZTE removeOnt: ONU deleted successfully', [
                    'interfaceindex' => $interfaceindex,
                    'ontId' => $ontId,
                ]);
            } else {
                logger()->warning('ZTE removeOnt: SNMP SET acknowledged but ONU may still exist', [
                    'interfaceindex' => $interfaceindex,
                    'ontId' => $ontId,
                    'verify' => $verify,
                ]);
            }

        } catch (\Throwable $e) {
            logger()->error('ZTE removeOnt: exception during SNMP operation', [
                'interfaceindex' => $interfaceindex,
                'ontId' => $ontId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        } finally {
            $s->close();
            logger()->debug('ZTE removeOnt: SNMP session closed', [
                'host' => $host,
            ]);
        }
    }


    public function deactivateOnt($interfaceindex, $ontId)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            @$session->set([
              "{$this->mibs['zteActivateOnt']}.$interfaceindex.$ontId",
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
              "{$this->mibs['zteActivateOnt']}.$interfaceindex.$ontId",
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

    public function addMngWanConnection($interfaceindex, $ontId, $vlan, $wanIndex = 0, $configMode = 1, $priority = 0)
    {
        $ipHostIndex = max(1, (int)$wanIndex + 1); // map legacy 0-based WAN index to ip-host numbering
        $suffix      = "{$interfaceindex}.{$ontId}.{$ipHostIndex}";
        $optionsHex  = strtoupper(dechex(0xE0));   // dhcp-enable + ping-response + traceroute-response

        $session = $this->openSnmpSession();
        try {
            try {
                $session->set(
                    ["{$this->mibs['zteRmIphostIpOptions']}.$suffix"],
                    ['x'],
                    [$optionsHex]
                );
            } catch (\Throwable $e) {
                $message = $e->getMessage() ?? '';
                $needsCreate = stripos($message, 'noCreation') !== false
                    || stripos($message, 'notWritable') !== false
                    || stripos($message, 'inconsistentName') !== false;

                if ($needsCreate && !empty($this->mibs['zteRmIphostRowStatus'])) {
                    // create the row and retry once
                    $session->set(
                        ["{$this->mibs['zteRmIphostRowStatus']}.$suffix"],
                        ['i'],
                        [4] // createAndGo
                    );

                    $session->set(
                        ["{$this->mibs['zteRmIphostIpOptions']}.$suffix"],
                        ['x'],
                        [$optionsHex]
                    );
                } else {
                    throw $e;
                }
            }

            logger()->info('ZTE SNMP: IP host options updated', [
                'ifIndex'    => $interfaceindex,
                'ontId'      => $ontId,
                'ipHost'     => $ipHostIndex,
                'optionsHex' => $optionsHex,
            ]);
        } finally {
            $session->close();
        }
    }

    public function addWanConnection($interfaceindex, $ontId, $vlan, $wanIndex = 0, $configMode = 1, $priority = 0)
    {
        $ipHostIndex = max(1, (int)$wanIndex + 1); // map legacy 0-based WAN index to ip-host numbering
        $suffix      = "{$interfaceindex}.{$ontId}.{$ipHostIndex}";
        $optionsHex  = strtoupper(dechex(0xE0));   // dhcp-enable + ping-response + traceroute-response

        $session = $this->openSnmpSession();
        try {
            try {
                $session->set(
                    ["{$this->mibs['zteRmIphostIpOptions']}.$suffix"],
                    ['x'],
                    [$optionsHex]
                );
            } catch (\Throwable $e) {
                $message = $e->getMessage() ?? '';
                $needsCreate = stripos($message, 'noCreation') !== false
                    || stripos($message, 'notWritable') !== false
                    || stripos($message, 'inconsistentName') !== false;

                if ($needsCreate && !empty($this->mibs['zteRmIphostRowStatus'])) {
                    // create the row and retry once
                    $session->set(
                        ["{$this->mibs['zteRmIphostRowStatus']}.$suffix"],
                        ['i'],
                        [4] // createAndGo
                    );

                    $session->set(
                        ["{$this->mibs['zteRmIphostIpOptions']}.$suffix"],
                        ['x'],
                        [$optionsHex]
                    );
                } else {
                    throw $e;
                }
            }

            logger()->info('ZTE SNMP: IP host options updated', [
                'ifIndex'    => $interfaceindex,
                'ontId'      => $ontId,
                'ipHost'     => $ipHostIndex,
                'optionsHex' => $optionsHex,
            ]);
        } finally {
            $session->close();
        }
    }

    private function configurePppoeAccount(int $ifIndex, int $ontId, int $pppoeIndex, ?string $username, ?string $password): void
    {
        $username = trim((string)$username);
        $password = trim((string)$password);

        if ($username === '' || $password === '' || empty($this->mibs['zteRmPppoeMode'])) {
            logger()->warning('ZTE SNMP: PPPoE credentials missing, skipping', [
                'ifIndex' => $ifIndex,
                'ontId'   => $ontId,
            ]);
            return;
        }

        $suffix   = "{$ifIndex}.{$ontId}." . max(1, $pppoeIndex);
        $modeOid  = "{$this->mibs['zteRmPppoeMode']}.$suffix";
        $userOid  = "{$this->mibs['zteRmPppoeUsername']}.$suffix";
        $passOid  = "{$this->mibs['zteRmPppoePassword']}.$suffix";
        $rowOid   = "{$this->mibs['zteRmPppoeRowStatus']}.$suffix";
        $session  = $this->openSnmpSession();

        try {
            try {
                $session->set([$modeOid, $userOid, $passOid, $rowOid], ['i', 's', 's', 'i'], [1, $username, $password, 4]);
            } catch (\Throwable $e) {
                $message = $e->getMessage() ?? '';
                $needsCreate = stripos($message, 'noCreation') !== false
                    || stripos($message, 'inconsistent') !== false
                    || stripos($message, 'notWritable') !== false;

                if (!$needsCreate) {
                    throw $e;
                }

                $session->set([$rowOid], ['i'], [5]);
                $session->set([$modeOid, $userOid, $passOid], ['i', 's', 's'], [1, $username, $password]);
                $session->set([$rowOid], ['i'], [1]);
            }

            logger()->info('ZTE SNMP: PPPoE account configured', [
                'ifIndex'  => $ifIndex,
                'ontId'    => $ontId,
                'pppoeIdx' => $pppoeIndex,
            ]);
        } finally {
            $session->close();
        }
    }

    private function configureEthUniDhcpMode(int $ifIndex, int $ontId, int $ethPort, int $mode = 2): void
    {
        if (empty($this->mibs['zteEthUniDhcpMode'])) {
            return;
        }

        $suffix  = "{$ifIndex}.{$ontId}." . max(1, $ethPort);
        $session = $this->openSnmpSession();

        try {
            $session->set(
                ["{$this->mibs['zteEthUniDhcpMode']}.$suffix"],
                ['i'],
                [$mode]
            );

            logger()->info('ZTE SNMP: DHCP source updated for ethuni', [
                'ifIndex' => $ifIndex,
                'ontId'   => $ontId,
                'ethPort' => $ethPort,
                'mode'    => $mode,
            ]);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function setDhcpModeSafe(int $ifIndex, int $ontId, int $ethPort, int $mode): void
    {
        try {
            $this->configureEthUniDhcpMode($ifIndex, $ontId, $ethPort, $mode);
        } catch (\Throwable $e) {
            logger()->warning('ZTE DHCP mode update failed', [
                'ifIndex' => $ifIndex,
                'ontId'   => $ontId,
                'ethPort' => $ethPort,
                'mode'    => $mode,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    private function resolveZteOnuIndexesFromModel($model): array
    {
        //
        // 1) Resolve ONU ID
        //
        $onuId = $model->onuindex
            ?? $model->onu_id
            ?? $model->ont_id
            ?? null;

        if (empty($onuId)) {
            // parse from strings "gpon_1/2/3:12" etc
            foreach ([
                $model->onu_name ?? null,
                $model->name ?? null,
                $model->iface_name ?? null,
                $model->gpon_onu ?? null,
                $model->interface ?? null,
                $model->description ?? null,
            ] as $s) {
                if (is_string($s) && preg_match('~:(\d+)\s*$~', $s, $m)) {
                    $onuId = (int)$m[1];
                    break;
                }
            }
        }

        if (empty($onuId)) {
            throw new \RuntimeException("Cannot resolve ZTE ONU ID from model.");
        }

        //
        // 2) Resolve interfaceindex (F/S/P → ifIndex)
        //
        $interfaceIndex = null;

        // If model already has numeric interfaceindex → try decode
        if (!empty($model->interfaceindex) && ctype_digit((string)$model->interfaceindex)) {
            $interfaceIndex = (int)$model->interfaceindex;
        }
        // Else if model has a string like gpon_1/6/10
        elseif (!empty($model->interface)) {
            // let your resolver decode it into F/S/P
            [$frame, $slot, $port] = $this->resolveFspFromInterfaceIndex($model->interface);
            $interfaceIndex = ($frame << 16) + ($slot << 8) + $port; // use packed ZTE converter
        }
        // Else try with stored shelf/board/port
        elseif (!empty($model->shelf_no) && !empty($model->board) && !empty($model->port)) {
            $interfaceIndex = ($model->shelf_no << 16) + ($model->board << 8) + $model->port;
        }

        if (empty($interfaceIndex) || $interfaceIndex <= 0) {
            throw new \RuntimeException("Cannot resolve ZTE interface index from model.");
        }

        //
        // 3) Decode F/S/P (correctness check)
        //
        $fsp = $this->decodePackedFspFromIfIndex($interfaceIndex);
        if (!$fsp) {
            throw new \RuntimeException("Cannot decode ZTE F/S/P from interface index {$interfaceIndex}");
        }

        return [(int)$interfaceIndex, (int)$onuId];
    }

    public function enableCatv($model): void
    {
        [$interfaceindex, $onuindex] = $this->resolveZteOnuIndexesFromModel($model);
        $this->setCatvAdminState($interfaceindex, $onuindex, 1);
    }

    public function disableCatv($model): void
    {
        [$interfaceindex, $onuindex] = $this->resolveZteOnuIndexesFromModel($model);
        $this->setCatvAdminState($interfaceindex, $onuindex, 2);
    }

    private function setCatvAdminState(int $interfaceindex, int $onuindex, int $state): void
    {
        if ($interfaceindex <= 0 || $onuindex <= 0) {
            throw new \InvalidArgumentException('Invalid interface or ONU index for CATV state change.');
        }

        $oidBase = $this->mibs['zteCatvAdminState'] ?? '1.3.6.1.4.1.3902.1082.500.20.2.5.2.1.1';
        $oid     = "{$oidBase}.{$interfaceindex}.{$onuindex}.1";

        $result = @snmp2_set($this->host, $this->writeCommunity, $oid, 'i', $state);
        if ($result === false) {
            $error = error_get_last();
            throw new \RuntimeException("ZTE CATV admin state set failed (state={$state}) for {$oid}: " . ($error['message'] ?? 'unknown error'));
        }
    }


    public function changeMode(array $args): void
    {
        $capability = strtolower((string)($args['capability'] ?? ''));
        $ifIndex    = (int)($args['interfaceindex'] ?? 0);
        $onuIndex   = (int)($args['onuindex'] ?? 0);
        $vlan       = (int)($args['vlan'] ?? 1);
        $ports      = array_values(array_filter(array_map('intval', $args['ethernetports'] ?? [])));

        if (!$ifIndex || !$onuIndex || empty($ports)) {
            return;
        }

        if (in_array($capability, ['trunk', 'hybrid'], true)) {
            $this->configHybrid([
                'interfaceindex' => $ifIndex,
                'onuindex'       => $onuIndex,
                'ethernetports'  => $ports,
                'vlan'           => $vlan,
                'tagged'         => $args['tagged'] ?? [],
            ]);
            return;
        }

        foreach ($ports as $uniIndex) {
            if ($capability === 'bridging') {
                // ACCESS: mode=1 + vlan in ONE PDU
                $this->setModeAndVlanAtomic($ifIndex, $onuIndex, $uniIndex, 1, $vlan);
                $dhcpMode = ($vlan === 1) ? 2 : 3; // 2=fromOnu, 3=fromNetwork
                $this->setDhcpModeSafe($ifIndex, $onuIndex, $uniIndex, $dhcpMode);
            } elseif ($capability === 'routing') {
                // LAN/Router: mode=5 (single OID set)
                $this->setModeAtomic($ifIndex, $onuIndex, $uniIndex, 5);
                $this->setDhcpModeSafe($ifIndex, $onuIndex, $uniIndex, 2); // router uses ONU source
            }
            // NOTE: 'hybrid' trajtohet nga configHybrid(), jo këtu.
        }

        $this->persistEthernetPortsState(
            $ifIndex,
            $onuIndex,
            $ports,
            $capability,
            $vlan,
            $args['tagged'] ?? []
        );
    }
    /**
    * HYBRID/TRUNK konfigurim pa prekur mode 1/5 (vetëm configHybridEthPort).
    * $args:
    *  - interfaceindex, onuindex, ethernetports[], vlan (native), tagged[] (opsionale)
    */
    public function configHybrid(array $args): void
    {
        $ifIndex  = (int)($args['interfaceindex'] ?? 0);
        $onuIndex = (int)($args['onuindex'] ?? 0);
        $ports    = array_values(array_filter(array_map('intval', $args['ethernetports'] ?? [])));
        $native   = (int)($args['vlan'] ?? 1);
        $tagged   = array_values(array_filter(array_map('intval', $args['tagged'] ?? [])));

        if (!$ifIndex || !$onuIndex || empty($ports) || $native <= 0) {
            return;
        }

        // Nëse funksioni yt pranon edhe listë VLAN-ash: native e para + tagged
        $vlans = array_values(array_unique(array_merge([$native], $tagged)));

        foreach ($ports as $uniIndex) {
            // Kjo (sipas implementimit tënd) bën MODE=2 (hybrid) + VLAN APPLY në një PDU
            $this->configHybridEthPort($ifIndex, $onuIndex, $vlans, $uniIndex);
            $this->setDhcpModeSafe($ifIndex, $onuIndex, $uniIndex, 1); // trunk/hybrid -> nospecify
        }

        $this->persistEthernetPortsState($ifIndex, $onuIndex, $ports, 'hybrid', $native, $tagged);
    }

    /**
    * Atomic set of MODE only (single-OID set).
    */
    private function setModeAtomic(int $ifIndex, int $onuIndex, int $uniIndex, int $mode): void
    {
        [$host, $comm, $timeoutUs, $retries] = $this->snmpSessionParams();

        // OIDs (63.x path you provided)
        $OID_MODE_63 = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.3';
        $idx         = "{$ifIndex}.{$onuIndex}.{$uniIndex}";

        $s = new \SNMP(\SNMP::VERSION_2C, $host, $comm, $timeoutUs, $retries);
        $s->valueretrieval = SNMP_VALUE_PLAIN;

        try {
            $ok = @$s->set("{$OID_MODE_63}.{$idx}", 'i', $mode);
            if ($ok === false) {
                $e = error_get_last();
                throw new \RuntimeException("SNMP set failed (mode={$mode}): " . ($e['message'] ?? 'unknown'));
            }
        } finally {
            @$s->close();
        }
    }

    /**
    * Atomic set of MODE + VLAN in ONE PDU (ACCESS).
    * (Exactly what you showed: ...63.1.3.<idx> i 1  AND  ...63.1.4.<idx> i <vlan>)
    */
    private function setModeAndVlanAtomic(int $ifIndex, int $onuIndex, int $uniIndex, int $mode, int $vlan): void
    {
        if ($vlan <= 0) {
            throw new \InvalidArgumentException("Invalid VLAN for ACCESS.");
        }

        [$host, $comm, $timeoutUs, $retries] = $this->snmpSessionParams();

        $OID_MODE_63 = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.3'; // mode
        $OID_VLAN_63 = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.4'; // vlan id
        $idx         = "{$ifIndex}.{$onuIndex}.{$uniIndex}";

        $s = new \SNMP(\SNMP::VERSION_2C, $host, $comm, $timeoutUs, $retries);
        $s->valueretrieval = SNMP_VALUE_PLAIN;

        try {
            if ($mode !== 5) {
                $resetOk = @$s->set("{$OID_MODE_63}.{$idx}", 'i', 5);
                if ($resetOk === false) {
                    $e = error_get_last();
                    throw new \RuntimeException("SNMP set failed (mode reset => 5): " . ($e['message'] ?? 'unknown'));
                }
            }

            $objIds = [
                "{$OID_MODE_63}.{$idx}",
                "{$OID_VLAN_63}.{$idx}",
            ];
            $types  = ['i', 'i'];
            $vals   = [$mode, $vlan];

            $ok = @$s->set($objIds, $types, $vals);
            if ($ok === false) {
                $e = error_get_last();
                throw new \RuntimeException("SNMP multi-set failed (mode={$mode}, vlan={$vlan}): " . ($e['message'] ?? 'unknown'));
            }
        } finally {
            @$s->close();
        }
    }

    /**
    * Centralizes SNMP session params from your object (host, community, timeouts, etc.)
    */
    /**
    * In App\Protocols\Zte — your existing function (kept as-is),
    * sets MODE=2 (hybrid) + VLAN APPLY atomically using 500/63 & 500/64 tables.
    */

    public function configHybridEthPort(int $ifIndex, int $onuIndex, $vlans, int $ethIndex)
    {
        // ---- Normalize / validate ----
        $uniIndex = (int)$ethIndex;
        if ($uniIndex <= 0) {
            throw new \InvalidArgumentException("Invalid Ethernet index (UNI).");
        }

        // Kthe gjithmonë në array VLAN-ash (int)
        if (is_array($vlans)) {
            $vids = array_map('intval', $vlans);
        } else {
            $vids = [(int)$vlans];
        }

        // filtro VLAN-a valide
        $vids = array_values(array_filter($vids, fn($v) => $v > 0 && $v <= 4094));
        $vids = array_values(array_unique($vids));

        if (empty($vids)) {
            throw new \InvalidArgumentException("Invalid VLAN list.");
        }

        // ---- Host:port & community ----
        $host = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));

        $comm = $this->writeCommunity;
        if (!$comm) {
            throw new \RuntimeException("Missing SNMP community.");
        }

        // ---- OIDs (1082.500 path: PON,ONU,UNI) ----
        $OID_MODE_500   = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.3'; // mode (1=access, 2=hybrid/trunk, 5=LAN)
        $OID_VID_500    = '1.3.6.1.4.1.3902.1082.500.20.2.4.64.1.2'; // vlan id
        $OID_ENABLE_500 = '1.3.6.1.4.1.3902.1082.500.20.2.4.64.1.1'; // apply(1)
        $idx = "{$ifIndex}.{$onuIndex}.{$uniIndex}";

        // ---- SNMP session ----
        $timeoutUs = $this->timeout ?? 1500000; // microseconds
        $retries   = $this->retry ?? 2;

        $s = new \SNMP(\SNMP::VERSION_2C, $host, $comm, $timeoutUs, $retries);
        $s->valueretrieval = SNMP_VALUE_PLAIN;

        $actions = [];
        $applied = [];

        try {
            // Reset mode në NONE (5)
            $resetOk = @$s->set("{$OID_MODE_500}.{$idx}", 'i', 5);
            if ($resetOk === false) {
                $e = error_get_last();
                throw new \RuntimeException("SNMP set failed (mode reset => 5): " . ($e['message'] ?? 'unknown'));
            }
            $actions[] = "RESET mode => 5 @ {$idx}";

            // Mode = 2 (trunk/hybrid)
            $ok = @$s->set("{$OID_MODE_500}.{$idx}", 'i', 2);
            if ($ok === false) {
                $e = error_get_last();
                throw new \RuntimeException("SNMP set failed (mode=2): " . ($e['message'] ?? 'unknown'));
            }
            $actions[] = "SET mode => 2 @ {$idx}";

            // VLAN-i i parë = native, të tjerët tagged
            $nativeVid = $vids[0];

            // Vendos native
            $objIds = ["{$OID_VID_500}.{$idx}", "{$OID_ENABLE_500}.{$idx}"];
            $types  = ['i', 'i'];
            $vals   = [$nativeVid, 1];

            $ok = @$s->set($objIds, $types, $vals);
            if ($ok === false) {
                $e = error_get_last();
                throw new \RuntimeException("SNMP multi-set failed (native={$nativeVid}): " . ($e['message'] ?? 'unknown'));
            }
            $actions[] = "SET/ADD native vlanId => {$nativeVid} (multi-set) @ {$idx}";
            $applied[] = $nativeVid;

            // Shto tagged ekstra (nëse ka)
            $extra = array_slice($vids, 1);
            foreach ($extra as $tagVid) {
                $objIds = ["{$OID_VID_500}.{$idx}", "{$OID_ENABLE_500}.{$idx}"];
                $types  = ['i', 'i'];
                $vals   = [$tagVid, 1];

                $ok = @$s->set($objIds, $types, $vals);
                if ($ok === false) {
                    $e = error_get_last();
                    throw new \RuntimeException("SNMP multi-set failed (add tagged={$tagVid}): " . ($e['message'] ?? 'unknown'));
                }
                $actions[] = "ADD tagged vlanId => {$tagVid} (multi-set) @ {$idx}";
                $applied[] = $tagVid;
            }

            $s->close();

            logger()->info('ZTE configHybridEthPort OK (HYBRID full rewrite)', [
                'host'     => $host,
                'ifIndex'  => $ifIndex,
                'onuIndex' => $onuIndex,
                'uniIndex' => $uniIndex,
                'input'    => $vlans,
                'applied'  => $applied,
                'actions'  => $actions,
            ]);

            // DHCP mode 1 (router side) – nëse s’do për bridge pure, thirre veç aty ku duhet
            $this->setDhcpModeSafe($ifIndex, $onuIndex, $uniIndex, 1);

            return [
                'ifIndex'  => $ifIndex,
                'onuIndex' => $onuIndex,
                'ethIndex' => $uniIndex,
                'input'    => $vlans,
                'applied'  => $applied,
                'actions'  => $actions,
                'ok'       => true,
            ];
        } catch (\Throwable $e) {
            if (isset($s) && $s instanceof \SNMP) {
                @$s->close();
            }

            logger()->error('ZTE configHybridEthPort FAILED (HYBRID full rewrite)', [
                'host'     => $host,
                'ifIndex'  => $ifIndex,
                'onuIndex' => $onuIndex,
                'uniIndex' => $uniIndex,
                'input'    => $vlans,
                'applied'  => $applied ?? [],
                'error'    => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function persistEthernetPortsState(
        int $ifIndex,
        int $onuIndex,
        array $ports,
        string $capability,
        ?int $nativeVlan = null,
        array $taggedVlans = []
    ): void {
        $onuModel = $this->model instanceof AppModel
            ? $this->model
            : ($this->onu instanceof AppModel ? $this->onu : null);

        if (!$onuModel instanceof AppModel) {
            return;
        }

        $ports = array_values(array_unique(array_filter(array_map('intval', $ports))));
        $ethernetPortsDb = [];

        try {
            $snmpPorts = $this->getZteEthernetPorts($ifIndex, $onuIndex);
            foreach ((array)$snmpPorts as $p) {
                $idx = isset($p['index']) ? (int)$p['index'] : 0;
                if ($idx < 1 || $idx > 8) {
                    continue;
                }

                $ethernetPortsDb[] = [
                    'index'        => (string)$idx,
                    'vlan_id'      => isset($p['vlan_id']) && $p['vlan_id'] !== ''
                        ? (string)$p['vlan_id']
                        : null,
                    'status'       => isset($p['status']) ? (string)$p['status'] : null,
                    'mode'         => $p['mode'] ?? null,
                    'allowedVlans' => !empty($p['allowedVlans'])
                        ? array_map('strval', array_values($p['allowedVlans']))
                        : null,
                ];
            }

            if (!empty($ethernetPortsDb)) {
                logger()->info('ZTE changeMode: ethernet ports refreshed via SNMP', [
                    'ifIndex' => $ifIndex,
                    'ontId'   => $onuIndex,
                    'count'   => count($ethernetPortsDb),
                ]);
            }
        } catch (\Throwable $e) {
            logger()->warning('ZTE changeMode: failed to fetch ethernet ports via SNMP', [
                'ifIndex' => $ifIndex,
                'ontId'   => $onuIndex,
                'error'   => $e->getMessage(),
            ]);
        }

        if (empty($ethernetPortsDb)) {
            $ethernetPortsDb = $this->buildEthernetPortsFallback(
                $onuModel,
                $ports,
                $capability,
                $nativeVlan,
                $taggedVlans
            );
        }

        if (empty($ethernetPortsDb)) {
            return;
        }

        $onuModel->fill([
            'ethernetports'     => $ethernetPortsDb,
            'ethernetportcount' => (string)count($ethernetPortsDb),
        ])->saveQuietly();

        logger()->info('ZTE changeMode: ethernet ports persisted', [
            'onu_id'  => $onuModel->id ?? null,
            'ifIndex' => $ifIndex,
            'ontId'   => $onuIndex,
            'mode'    => $capability,
            'ports'   => $ports,
        ]);
    }

    private function buildEthernetPortsFallback(
        AppModel $onuModel,
        array $ports,
        string $capability,
        ?int $nativeVlan,
        array $taggedVlans
    ): array {
        $existing = [];
        foreach ((array)($onuModel->ethernetports ?? []) as $port) {
            $idx = isset($port['index']) ? (string)$port['index'] : null;
            if (!$idx) {
                continue;
            }

            $existing[$idx] = [
                'index'        => $idx,
                'vlan_id'      => isset($port['vlan_id']) && $port['vlan_id'] !== ''
                    ? (string)$port['vlan_id']
                    : null,
                'status'       => $port['status'] ?? null,
                'mode'         => $port['mode'] ?? null,
                'allowedVlans' => $port['allowedVlans'] ?? null,
            ];
        }

        if (empty($ports) && empty($existing)) {
            return [];
        }

        $native = ($nativeVlan && $nativeVlan > 0) ? (int)$nativeVlan : null;
        $tagged = array_values(array_filter(array_map('intval', $taggedVlans), function ($v) {
            return $v > 0 && $v <= 4094;
        }));

        foreach ($ports as $portIndex) {
            $key = (string)$portIndex;
            if (!isset($existing[$key])) {
                $existing[$key] = [
                    'index'        => $key,
                    'vlan_id'      => null,
                    'status'       => null,
                    'mode'         => null,
                    'allowedVlans' => null,
                ];
            }

            switch ($capability) {
                case 'bridging':
                    $existing[$key]['vlan_id']      = $native !== null ? (string)$native : null;
                    $existing[$key]['status']       = '1';
                    $existing[$key]['mode']         = 'access';
                    $existing[$key]['allowedVlans'] = null;
                    break;

                case 'routing':
                    $existing[$key]['vlan_id']      = null;
                    $existing[$key]['status']       = '1';
                    $existing[$key]['mode']         = 'none';
                    $existing[$key]['allowedVlans'] = null;
                    break;

                default:
                    $allowed = array_values(array_unique(array_merge(
                        $native !== null ? [$native] : [],
                        $tagged
                    )));
                    $existing[$key]['vlan_id']      = $native !== null ? (string)$native : null;
                    $existing[$key]['status']       = '1';
                    $existing[$key]['mode']         = 'hybrid';
                    $existing[$key]['allowedVlans'] = !empty($allowed)
                        ? array_map('strval', $allowed)
                        : null;
                    break;
            }
        }

        ksort($existing, SORT_NUMERIC);

        return array_values($existing);
    }

    private function snmpSessionParams(): array
    {
        $host = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));

        $comm = $this->writeCommunity;
        if (!$comm) {
            throw new \RuntimeException("Missing SNMP community.");
        }

        $timeoutUs = $this->timeout ?? 1500000; // microseconds
        $retries   = $this->retry ?? 2;

        return [$host, $comm, $timeoutUs, $retries];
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
    public function configureTr069Server($interfaceindex, $ontId, $tr069ServerProfName, array $tr069Profile = [], ?int $managementVlan = null)
    {
        $resolvedProfile = $this->resolveTr069ProfilePayload($tr069ServerProfName, $tr069Profile);
        if (empty($resolvedProfile)) {
            logger()->warning('ZTE TR069: unable to resolve TR-069 profile payload', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
                'profile' => $tr069ServerProfName,
            ]);
            return;
        }

        if (!isset($this->mibs['zxAnGponRmTr069AcsUri'])) {
            logger()->warning('ZTE TR069: required TR-069 MIB entries missing, skipping configuration', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
            ]);
            return;
        }

        $this->applyTr069VeipConfig($interfaceindex, $ontId, $resolvedProfile);
        $this->applyTr069ProfileToOnu($interfaceindex, $ontId, $resolvedProfile, $managementVlan);
    }

    private function resolveTr069ProfilePayload(?string $profileName, ?array $profileData = null): ?array
    {
        $payload = $profileData ?? [];
        if (!is_array($payload)) {
            $payload = [];
        }

        $stored = $profileName ? $this->findStoredTr069ProfileByName($profileName) : null;
        if ($stored) {
            $payload = array_merge($stored, $payload);
        }

        if ($profileName) {
            $payload['profileNameTr069'] = $payload['profileNameTr069'] ?? $profileName;
        }

        return !empty($payload) ? $payload : null;
    }

    private function findStoredTr069ProfileByName(?string $profileName): ?array
    {
        if (empty($profileName)) {
            return null;
        }

        $olt = $this->olt;
        if ($olt instanceof AppModel) {
            $configurations = $olt->configurations ?? [];
        } elseif (is_array($olt) && isset($olt['configurations'])) {
            $configurations = $olt['configurations'];
        } else {
            $configurations = [];
        }

        if ($configurations instanceof \Illuminate\Support\Collection) {
            $configurations = $configurations->toArray();
        } elseif (!is_array($configurations)) {
            $configurations = (array)$configurations;
        }

        $profiles = $configurations['tr069OltProfiles'] ?? [];
        if ($profiles instanceof \Illuminate\Support\Collection) {
            $profiles = $profiles->toArray();
        } elseif (!is_array($profiles)) {
            $profiles = (array)$profiles;
        }

        foreach ($profiles as $entry) {
            if ($entry instanceof \Illuminate\Support\Collection) {
                $entry = $entry->toArray();
            } elseif (!is_array($entry)) {
                $entry = (array)$entry;
            }

            if (!empty($entry['profileNameTr069']) && $entry['profileNameTr069'] === $profileName) {
                return $entry;
            }
        }

        return null;
    }

    private function applyTr069ProfileToOnu(int $interfaceindex, int $ontId, array $profile, ?int $managementVlan = null): void
    {
        $veipIndex = (int)($profile['veip_index'] ?? $profile['veipIndex'] ?? 1);
        if ($veipIndex < 1) {
            $veipIndex = 1;
        }

        $ip     = $this->resolveTr069IpAddress($profile['ip'] ?? null);
        $acsUrl = $this->buildTr069UrlFromProfile($ip, $profile['port'] ?? null, $profile['path'] ?? null, $profile['url'] ?? null);
        if (empty($acsUrl)) {
            throw new \RuntimeException('Unable to resolve TR-069 ACS URL for ONU configuration.');
        }

        $validation = $this->resolveTr069ValidationMode($profile['validation'] ?? null);
        $username   = (string)($profile['username'] ?? '');
        $password   = (string)($profile['password'] ?? '');
        $realm      = $profile['realm'] ?? $profile['acs_realm'] ?? null;

        $priorityInput = $profile['priority'] ?? $profile['pri'] ?? null;
        $configuredVlan = $profile['vlan'] ?? null;
        $tag = $this->encodeTr069AssociatedTagValue(
            $managementVlan ?? (is_numeric($configuredVlan) ? (int)$configuredVlan : null),
            is_numeric($priorityInput) ? (int)$priorityInput : null
        );

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        $oids = [
            "{$this->mibs['zxAnGponRmTr069AcsAdminState']}.$interfaceindex.$ontId.$veipIndex",
            "{$this->mibs['zxAnGponRmTr069AcsUri']}.$interfaceindex.$ontId.$veipIndex",
            "{$this->mibs['zxAnGponRmTr069AcsValidation']}.$interfaceindex.$ontId.$veipIndex",
            "{$this->mibs['zxAnGponRmTr069AcsUsername']}.$interfaceindex.$ontId.$veipIndex",
            "{$this->mibs['zxAnGponRmTr069AcsPassword']}.$interfaceindex.$ontId.$veipIndex",
        ];
        $types = ['i', 's', 'i', 's', 's'];
        $values = [1, $acsUrl, $validation, $username, $password];

        if (!empty($realm)) {
            $oids[]   = "{$this->mibs['zxAnGponRmTr069AcsRealm']}.$interfaceindex.$ontId.$veipIndex";
            $types[]  = 's';
            $values[] = (string)$realm;
        }

        $oids[]   = "{$this->mibs['zxAnGponRmTr069AssociatedTag']}.$interfaceindex.$ontId.$veipIndex";
        $types[]  = 'i';
        $values[] = $tag;

        logger()->info('ZTE TR069: applying ACS profile to ONU', [
            'ifIndex' => $interfaceindex,
            'ontId'   => $ontId,
            'veip'    => $veipIndex,
            'uri'     => $acsUrl,
        ]);

        try {
            $session->set($oids, $types, $values);
            logger()->info('ZTE TR069: ACS profile applied', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
                'veip'    => $veipIndex,
            ]);
        } catch (\Throwable $e) {
            logger()->error('ZTE TR069: failed to apply ACS profile', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
                'veip'    => $veipIndex,
                'error'   => $e->getMessage(),
            ]);
            $session->close();
            throw $e;
        }

        $session->close();
    }

    private function resolveTr069ValidationMode($validation): int
    {
        if (is_numeric($validation)) {
            $mode = (int)$validation;
            if ($mode >= 1 && $mode <= 3) {
                return $mode;
            }
        }

        $mapped = 3;
        switch (strtolower((string)$validation)) {
            case 'disabled':
            case 'none':
                $mapped = 1;
                break;
            case 'md5':
                $mapped = 2;
                break;
            case 'basic':
            default:
                $mapped = 3;
                break;
        }

        return $mapped;
    }

    private function encodeTr069AssociatedTagValue(?int $vlanId, ?int $priority = null): int
    {
        if ($vlanId === null || $vlanId < 1 || $vlanId > 4094) {
            return 0xFFFF;
        }

        $priority = $priority ?? 2;
        if ($priority < 0) {
            $priority = 0;
        } elseif ($priority > 7) {
            $priority = 7;
        }

        return (($priority & 0x7) << 13) | ($vlanId & 0x0FFF);
    }

    private function applyTr069VeipConfig(int $interfaceindex, int $ontId, array $profile): void
    {
        if (!isset($this->mibs['zxAnGponRmVeipAdminState'])) {
            return;
        }

        $veipIndex = (int)($profile['veip_index'] ?? $profile['veipIndex'] ?? 1);
        if ($veipIndex < 1) {
            $veipIndex = 1;
        }

        $protocolRaw = strtolower((string)($profile['veip_protocol'] ?? $profile['veipProtocol'] ?? $profile['protocol'] ?? 'udp'));
        $protocol = $protocolRaw === 'tcp' ? 1 : 2;

        $udpPort = (int)($profile['veip_port'] ?? $profile['udp_port'] ?? 1232);
        if ($udpPort <= 0 || $udpPort > 65535) {
            $udpPort = 1232;
        }

        //$hostId = (int)($profile['veip_host'] ?? $profile['host'] ?? 1);
        //if ($hostId < 1 || $hostId > 255) {
        //    $hostId = 1;
        //}
        $hostId = 1;

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        logger()->info('ZTE TR069: configuring VEIP parameters', [
            'ifIndex'  => $interfaceindex,
            'ontId'    => $ontId,
            'veip'     => $veipIndex,
            'protocol' => $protocol === 1 ? 'tcp' : 'udp',
            'port'     => $udpPort,
            'hostId'   => $hostId,
        ]);

        try {
            $session->set([
                "{$this->mibs['zxAnGponRmVeipAdminState']}.$interfaceindex.$ontId.$veipIndex",
                "{$this->mibs['zxAnGponRmVeipIsPortAssigned']}.$interfaceindex.$ontId.$veipIndex",
                "{$this->mibs['zxAnGponRmVeipProtoType']}.$interfaceindex.$ontId.$veipIndex",
                "{$this->mibs['zxAnGponRmVeipAssignedPort']}.$interfaceindex.$ontId.$veipIndex",
                "{$this->mibs['zxAnGponRmVeipHostId']}.$interfaceindex.$ontId.$veipIndex",
            ], [
                'i',
                'i',
                'i',
                'i',
                'i',
            ], [
                1,
                1,
                $protocol,
                $udpPort,
                $hostId,
            ]);

            logger()->info('ZTE TR069: VEIP configured', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
                'veip'    => $veipIndex,
            ]);
        } catch (\Throwable $e) {
            logger()->error('ZTE TR069: failed to configure VEIP', [
                'ifIndex' => $interfaceindex,
                'ontId'   => $ontId,
                'veip'    => $veipIndex,
                'error'   => $e->getMessage(),
            ]);
            $session->close();
            throw $e;
        }

        $session->close();
    }

    // ─────────────────────────────────────────────────────────────
    // ZTE: single entrypoint (always uses the Expect telnet script)
    // ─────────────────────────────────────────────────────────────
    public function createServicePort(
        string $ponName,  // e.g. "gpon_1/8/16"
        int $ontId,
        int $vlan,
        ?int $preferredServicePortId = null,
        ?string $oltUser = null,
        ?string $oltPass = null,
        ?string $oltHost = null,
        ?int $telnetPort = null,
        array $flowHints = []
    ): array {
        return $this->createServicePortViaTelnet(
            $ponName,
            $ontId,
            $vlan,
            $preferredServicePortId,
            1,             // vport ignored by script, kept for API stability
            $oltUser,
            $oltPass,
            $oltHost,
            $telnetPort,
            $flowHints
        );
    }

    // ─────────────────────────────────────────────────────────────
    // ZTE: telnet/expect backend (parses new script output)
    // ─────────────────────────────────────────────────────────────
    public function createServicePortViaTelnet(
        string $ponName,
        int $ontId,
        int $vlan,
        ?int $preferredServicePortId = null,
        int $vport = 1,                  // ignored
        ?string $oltUser = null,
        ?string $oltPass = null,
        ?string $oltHost = null,
        ?int $telnetPort = null,
        array $flowHints = []
    ): array {
        $oltHost    = $oltHost    ?? ($this->host    ?? '');
        $oltUser    = $oltUser    ?? ($this->cliUser ?? '');
        $oltPass    = $oltPass    ?? ($this->cliPass ?? '');
        $resolvedTelnetPort = $this->telnetPort ?? ($telnetPort ?: 23);

        if (!preg_match('~^gpon(?:-olt)?_\d+/\d+/\d+$~i', $ponName)) {
            throw new \InvalidArgumentException("Invalid PON name '$ponName'. Expected like gpon_1/8/16.");
        }
        if ($oltHost === '' || $oltUser === '') {
            throw new \InvalidArgumentException("OLT host/username are required (got host='{$oltHost}', user='{$oltUser}').");
        }
        if ($ontId <= 0 || $vlan <= 0) {
            throw new \InvalidArgumentException("Invalid ontId/vlan (ontId={$ontId}, vlan={$vlan}).");
        }

        $ponArg    = preg_replace('~^gpon-olt_~i', 'gpon_', $ponName);
        $expectBin = '/usr/bin/expect';

        $script = function_exists('storage_path')
            ? storage_path('Telnet/addZTEServicePort.sh')
            : '/api/storage/Telnet/addZTEServicePort.sh';
        if (!is_file($script)) {
            $alt = '/api/storage/Telnet/addZTEServicePort.sh';
            if (is_file($alt)) $script = $alt;
            else throw new \RuntimeException("Expect script not found at: {$script} or {$alt}");
        }

        $args = [
            $expectBin,
            $script,
            (string)$oltHost,
            (string)$resolvedTelnetPort,
            (string)$oltUser,
            (string)$oltPass,
            (string)$ponArg,
            (string)$vlan,
            (string)$ontId,
        ];
        $preferredArg = '';
        if ($preferredServicePortId !== null && $preferredServicePortId > 0) {
            $preferredArg = (string)$preferredServicePortId;
        }
        $args[] = $preferredArg;

        $flowVlan     = (int)($flowHints['flow_vlan'] ?? $vlan);
        $flowIndex    = (int)($flowHints['flow_index'] ?? $flowVlan);
        $gemPort      = (int)max(1, (int)($flowHints['gemport'] ?? 1));
        $ipHostIdx    = (int)max(1, (int)($flowHints['iphost'] ?? 1));
        $vportArg     = (int)max(1, (int)($flowHints['vport'] ?? $vport));
        $flowPriority = (int)max(0, (int)($flowHints['flow_priority'] ?? 0));
        $serviceRole  = (string)($flowHints['service_role'] ?? 'data');
        $veipIndex    = (int)max(1, (int)($flowHints['veip'] ?? 1));
        $switchPort   = (string)($flowHints['switch_port'] ?? 'switch_0/1');

        $args[] = (string)$flowVlan;
        $args[] = (string)$flowIndex;
        $args[] = (string)$gemPort;
        $args[] = (string)$ipHostIdx;
        $args[] = (string)$vportArg;
        $args[] = (string)$flowPriority;
        $args[] = $serviceRole;
        $args[] = (string)$veipIndex;
        $args[] = $switchPort;

        if (function_exists('logTelnet')) {
            $oltModel = $this->olt ?? null;
            $onuModel = $this->onu ?? ($this->model ?? null);
            logTelnet(
                'createServicePort (ZTE)',
                'Service port is creating, please wait...',
                $oltModel,
                $onuModel
            );
        }

        $cmd    = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
        $result = $this->runCommandWithTimeout($cmd, 80);   // give `write` room on busy shelves
        $stdout = $result['stdout'];
        $rc     = $result['exitCode'];

        // Be tolerant: treat presence of success tokens as success
        if ($rc !== 0 && preg_match('/SERVICE_PORT_ADDED|FLOW_(ADDED|EXISTS)|GEM_FLOW_(BOUND|EXISTS)/i', $stdout)) {
            $rc = 0;
        }
        if ($rc !== 0) {
            throw new \RuntimeException("Expect script failed (rc=$rc):\n$cmd\n\nOutput:\n$stdout");
        }

        // Parse new script output
        $onuId         = null;
        $spCand        = null;
        $spAdded       = null;
        $spExists      = false;
        $flowAdded     = false;
        $flowExists    = false;
        $gemStatus     = 'unknown';
        $vlanFilter    = 'unknown';
        $vlanFilterErr = null;

        foreach (preg_split('/\R+/', $stdout) as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (preg_match('/^ONU_ID\s+(\d+)/i', $line, $m)) {
                $onuId = (int)$m[1];
            } elseif (preg_match('/^SERVICE_PORT_CANDIDATE\s+(\d+)/i', $line, $m)) {
                $spCand = (int)$m[1];
            } elseif (preg_match('/^SERVICE_PORT_ADDED\s+(\d+)\s+\d+/i', $line, $m)) {
                $spAdded = (int)$m[1];
            } elseif (preg_match('/^SERVICE_PORT_EXISTS/i', $line)) {
                $spExists = true;
            } elseif (preg_match('/^FLOW_ADDED/i', $line)) {
                $flowAdded = true;
            } elseif (preg_match('/^FLOW_EXISTS/i', $line)) {
                $flowExists = true;
            } elseif (preg_match('/^GEM_FLOW_(BOUND|EXISTS)\s+(\d+)\s+(\d+)/i', $line, $m)) {
                $gemStatus = strtolower($m[1]) === 'exists' ? 'exists' : 'added';
            } elseif (preg_match('/^VLAN_FILTER_(ADDED|EXISTS)\b/i', $line, $m)) {
                $vlanFilter = strtolower($m[1]) === 'exists' ? 'exists' : 'added';
            } elseif (preg_match('/^VLAN_FILTER_ERROR/i', $line)) {
                $vlanFilter = 'error';
                $vlanFilterErr = $line;
            }
        }

        if ($onuId === null) {
            throw new \RuntimeException("Could not parse ONU_ID from Expect output.\n$stdout");
        }

        return [
            'onu_id'             => $onuId,
            'service_port'       => ($spAdded ?? $spCand ?? null),
            'vlan'               => (int)$vlan,
            'sp_status'          => $spExists ? 'exists' : ($spAdded !== null ? 'added' : 'unknown'),
            'flow_status'        => $flowExists ? 'exists' : ($flowAdded ? 'added' : 'unknown'),
            'gem_status'         => $gemStatus,
            'vlan_filter_status' => $vlanFilter,
            'vlan_filter_error'  => $vlanFilterErr,
            'raw'                => $stdout,
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // small helper to run the expect command with timeout
    // ─────────────────────────────────────────────────────────────
    private function runCommandWithTimeout(string $cmd, int $timeoutSec = 45): array
    {
        $spec = [ 1 => ['pipe','w'], 2 => ['pipe','w'] ];
        $p = proc_open($cmd, $spec, $pipes);
        if (!is_resource($p)) {
            throw new \RuntimeException("Cannot start process: $cmd");
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start  = time();

        while (true) {
            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);

            $status = proc_get_status($p);
            if (!$status['running']) break;

            if ((time() - $start) > $timeoutSec) {
                proc_terminate($p);
                $stdout .= stream_get_contents($pipes[1]);
                $stderr .= stream_get_contents($pipes[2]);
                @fclose($pipes[1]); @fclose($pipes[2]);
                @proc_close($p);

                if (preg_match('/SERVICE_PORT_ADDED|FLOW_ADDED/i', $stdout)) {
                    return ['stdout' => $stdout, 'stderr' => $stderr, 'exitCode' => 0];
                }

                throw new \RuntimeException("Command timeout after {$timeoutSec}s: $cmd\n$stdout\n$stderr");
            }

            usleep(150000);
        }

        @fclose($pipes[1]); @fclose($pipes[2]);
        $exit = proc_close($p);
        return ['stdout' => $stdout, 'stderr' => $stderr, 'exitCode' => $exit];
    }

    /**
     * Legacy/compat wrapper if some code still calls with ifIndex like Huawei:
     *   maps ifIndex -> PON name and forwards to createServicePort()
     */
    public function createServicePortByIfIndex(
        int $interfaceindex,
        int $ontId,
        int $vlan,
        string $ingressProfileName = '',
        string $egressProfileName = '',
        int $vport = 1
    ): array {
        $ponName = $this->ifIndexToPonName($interfaceindex);
        if (!$ponName) {
            throw new \RuntimeException("ZTE: cannot map ifIndex $interfaceindex to a PON name.");
        }
        return $this->createServicePort($ponName, $ontId, $vlan, $vport);
    }

    private function ifIndexToPonName(int $ifx): ?string
    {
        static $cache = [];

        if (array_key_exists($ifx, $cache)) {
            return $cache[$ifx];
        }

        // Fast path: decode known ZTE GPON layout (frame|slot|port packed in 0..23 bits)
        $frame = ($ifx >> 16) & 0x3F;
        $slot  = ($ifx >> 8) & 0x3F;
        $port  = $ifx & 0x3F;

        if ($frame > 0 && $slot > 0 && $port > 0) {
            return $cache[$ifx] = "gpon_{$frame}/{$slot}/{$port}";
        }

        // Fallback: ask resolveFspFromInterfaceIndex (walks IF-MIB / vendor map)
        try {
            [$frame, $slot, $port] = $this->resolveFspFromInterfaceIndex((string)$ifx);
            return $cache[$ifx] = "gpon_{$frame}/{$slot}/{$port}";
        } catch (\Throwable $e) {
            logger()->debug('ZTE ifIndexToPonName: unable to resolve F/S/P', [
                'ifIndex' => $ifx,
                'error'   => $e->getMessage(),
            ]);
        }

        return $cache[$ifx] = null;
    }

    /**
    * Remove all Service Ports for a specific ONU (based on its SN).
    * Works even if only rawsn exists — auto-converts and finds correct interface/onu indexes.
    */
    public function removeServicePort($onu)
    {
        $sn = strtoupper(trim($onu->sn ?? ''));
        abort_if(empty($sn), 422, 'Missing SN for ONU; cannot locate service ports.');

        $interfaceindex = $onu->interfaceindex ?? null;
        $onuindex = $onu->onuindex ?? null;

        if (empty($interfaceindex) || empty($onuindex)) {
            try {
                [$interfaceindex, $onuindex] = $this->getOnuIndexes((object)['sn' => $sn]);
            } catch (\Throwable $e) {
                abort(422, "Couldn't determine ONU index and interface index in ZTE OLT!");
            }
        }

        $fsp = $this->resolveFspFromInterfaceIndex((string)$interfaceindex);
        if (!$fsp) {
            $fallback = [
                (int)($onu->frame ?? $onu->shelf_no ?? null),
                (int)($onu->board ?? null),
                (int)($onu->port ?? null),
            ];
            if ($fallback[0] && $fallback[1] && $fallback[2]) {
                $fsp = $fallback;
            }
        }
        abort_if(empty($fsp), 422, "Unable to resolve frame/slot/port for interface index [$interfaceindex].");
        [$frame, $slot, $port] = $fsp;

        $vlans = collect((array)($onu->service_ports ?? []))
            ->pluck('vlan')
            ->map(fn($v) => (int)$v)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $olt = null;
        if (method_exists($onu, 'getLoadedRelation')) {
            try {
                $olt = $onu->getLoadedRelation('olt', true);
            } catch (\Throwable $e) {
                $olt = null;
            }
        }
        if (!$olt && isset($onu->olt) && $onu->olt instanceof AppModel) {
            $olt = $onu->olt;
        }

        $host = $olt->olt_ip ?? $this->host ?? '';
        $telnetPort = (int)($olt->telnet_port ?? $this->telnetPort ?? 23);
        $username = $olt->telnet_username ?? $this->cliUser ?? null;
        $password = $olt->telnet_password ?? $this->cliPass ?? null;

        abort_if($host === '', 422, 'Missing OLT host for service-port removal.');
        abort_if(empty($username) || $password === null, 422, 'Missing OLT telnet credentials for service-port removal.');

        if (strpos($host, ':') !== false) {
            [$hostOnly, $maybePort] = explode(':', $host, 2);
            if (ctype_digit($maybePort ?? '')) {
                $host = $hostOnly;
                $telnetPort = (int)$maybePort;
            }
        }

        if ($telnetPort < 1 || $telnetPort > 65535) {
            throw new \RuntimeException("Invalid telnet port: {$telnetPort}");
        }

        $ponName = sprintf('gpon_%d/%d/%d', $frame, $slot, $port);
        $vlanArg = empty($vlans) ? '-' : implode(',', $vlans);

        $script = function_exists('storage_path')
            ? storage_path('Telnet/removeZTEServicePort.sh')
            : '/api/storage/Telnet/removeZTEServicePort.sh';
        if (!is_file($script)) {
            $alt = '/api/storage/Telnet/removeZTEServicePort.sh';
            if (is_file($alt)) {
                $script = $alt;
            } else {
                throw new \RuntimeException("Expect script not found at: {$script} or {$alt}");
            }
        }
        if (!is_executable($script)) {
            @chmod($script, 0755);
        }

        $argv = [
            '/usr/bin/expect',
            $script,
            (string)$host,
            (string)$telnetPort,
            (string)$username,
            (string)$password,
            (string)$ponName,
            (string)$onuindex,
            (string)$vlanArg,
        ];
        $cmd = implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1';

        $lines = [];
        $rc = 0;
        exec($cmd, $lines, $rc);
        $stdout = implode("\n", (array)$lines);

        logger()->info('ZTE removeServicePort script executed', [
            'sn'      => $sn,
            'cmd'     => $cmd,
            'exit'    => $rc,
            'stdout'  => \Illuminate\Support\Str::limit($stdout, 4000),
            'vlans'   => $vlans,
        ]);

        $removed = [];
        $flows = [];
        $hadNone = false;

        foreach (preg_split('/\R+/', $stdout) as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (preg_match('/^SERVICE_PORT_REMOVED\s+(\d+)\s+(\d+)/i', $line, $m)) {
                $removed[] = [
                    'service_port' => (int)$m[1],
                    'vlan' => (int)$m[2],
                ];
            } elseif (preg_match('/^FLOW_REMOVED\s+(\d+)/i', $line, $m)) {
                $flows[] = (int)$m[1];
            } elseif (preg_match('/^SERVICE_PORT_NONE/i', $line)) {
                $hadNone = true;
            }
        }

        if ($rc !== 0 && empty($removed) && empty($flows) && !$hadNone) {
            throw new \RuntimeException("Failed to remove ZTE service ports:\n{$stdout}");
        }

        logger()->info('ZTE removeServicePort (telnet)', [
            'sn'      => $sn,
            'host'    => $host,
            'pon'     => $ponName,
            'onu'     => $onuindex,
            'vlans'   => $vlans,
            'removed' => $removed,
            'flows'   => $flows,
            'exit'    => $rc,
        ]);

        return $removed;
    }

    public function getOltVlan()
    {
        // Q-BRIDGE-MIB::dot1qVlanStaticName.<vid> = STRING: "<name>"
        $OID_VLAN_NAME = "1.3.6.1.2.1.17.7.1.4.3.1.1";

        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->valueretrieval = SNMP_VALUE_PLAIN;

        try {
            $vlans = [];

            // Walk the VLAN name table; keys contain the VLAN ID
            $rows = @$session->walk($OID_VLAN_NAME, true);
            if ($rows === false || !is_array($rows)) {
                $session->close();
                return [];
            }

            foreach ($rows as $oid => $rawName) {
                // Extract VLAN ID from OID tail
                // e.g. ...1.3.6.1.2.1.17.7.1.4.3.1.1.141  ->  141
                $parts  = explode('.', $oid);
                $index  = (string) end($parts);

                // Clean name (remove surrounding quotes if any)
                $name = clearSNMPResult($rawName);
                $name = trim($name, "\" \t\n\r\0\x0B");
                if ($name === '' || strtoupper($name) === 'N/A') {
                    $name = "VLAN" . str_pad($index, 4, '0', STR_PAD_LEFT);
                }

                // ZTE doesn’t expose these like Huawei does; provide stable defaults
                // to keep the front-end happy/consistent.
                $vlans[] = [
                    'index'       => $index,     // VLAN ID as string
                    'description' => $name,      // Human label
                    'type'        => "7",        // mimic Huawei "service VLAN" default
                    'priority'    => "255",      // no specific priority
                    'status'      => "1",        // active
                    'attrib'      => "1",        // placeholder
                    'forwarding'  => "1",        // placeholder
                    'value'       => $name,      // many UIs use `value` for display
                    'updated_at'  => (string) now(),
                ];
            }

            $session->close();
            return $vlans;

        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }
    }

    public function showRunningConfig($onu, $olt)
    {
        // --- Resolve indices/params ---
        $onuindex       = $onu->onuindex;
        $interfaceindex = $onu->interfaceindex;

        if (!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        // Adjust these if your model uses different field names
        $shelf = $onu->shelf_no ?? $onu->frame ?? 0;
        $board = $onu->board;
        $port  = $onu->port;

        $host       = $olt->olt_ip;
        $telnetPort = $olt->telnet_port ?: 23;
        $user       = $olt->telnet_username;
        $pass       = $olt->telnet_password;

        // --- Build command robustly ---
        $args = [
            '/usr/bin/expect',
            storage_path('Telnet/zteShowRunning.sh'), // <-- your working Expect script
            $host,
            (string)$telnetPort,
            $user,
            $pass,
            (string)$shelf,
            (string)$board,
            (string)$port,
            (string)$onuindex,
        ];
        $cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';

        // --- Execute ---
        $lines = [];
        $rc    = 0;
        exec($cmd, $lines, $rc);

    // --- tolerate timeout or non-zero rc if success tokens exist ---
    if ($rc !== 0) {
        $stdout = implode("\r\n", $lines);
        $hasSuccess = preg_match('/SERVICE_PORT_ADDED/i', $stdout) || preg_match('/SERVICE_PORT_EXISTS/i', $stdout);
        if ($hasSuccess) {
            // consider success even if process was killed by timeout
            $rc = 0;
        } else {
            throw new \RuntimeException("Expect script failed (rc=$rc):\n$cmd\n\nOutput:\n$stdout");
        }
    }


        $text = implode("\n", (array)$lines);

        // --- Extract exactly the two blocks you need ---

        // 1) OLT interface block: prefer from the echoed command to the next prompt.
        $oltCmd = 'show running-config interface gpon-olt_' . $shelf . '/' . $board . '/' . $port;
        $oltBlock = null;

        // Try: from command echo up to next device prompt (e.g., NOC-PRISHTINE-C300#)
        $reOlt1 = '~^' . preg_quote($oltCmd, '~') . '\R([\s\S]*?)(?=^[A-Za-z0-9][\w\-]*#\s*$)~m';
        if (preg_match($reOlt1, $text, $m)) {
            $oltBlock = $oltCmd . "\n" . rtrim($m[1]);
        } else {
            // Fallback: from "interface gpon-olt_..." to "!" or "end"
            $reOlt2 = '~^interface\s+gpon-olt_' . preg_quote("$shelf/$board/$port", '~') . '\R([\s\S]*?)(?:^\!$|^end$)~m';
            if (preg_match($reOlt2, $text, $m)) {
                $oltBlock = $oltCmd . "\n" . "Building configuration...\n" . "interface gpon-olt_{$shelf}/{$board}/{$port}\n" . rtrim($m[1]);
            }
        }

        // 2) ONU block: same idea
        $onuCmd = 'show onu running config gpon-onu_' . $shelf . '/' . $board . '/' . $port . ':' . $onuindex;
        $onuBlock = null;

        $reOnu1 = '~^' . preg_quote($onuCmd, '~') . '\R([\s\S]*?)(?=^[A-Za-z0-9][\w\-]*#\s*$)~m';
        if (preg_match($reOnu1, $text, $m)) {
            $onuBlock = $onuCmd . "\n" . rtrim($m[1]);
        } else {
            // Fallback: from "pon-onu-mng ..." to "!"
            $reOnu2 = '~^pon-onu-mng\s+gpon-onu_' . preg_quote("$shelf/$board/$port:$onuindex", '~') . '\R([\s\S]*?)^\!$~m';
            if (preg_match($reOnu2, $text, $m)) {
                $onuBlock = $onuCmd . "\n" . "pon-onu-mng gpon-onu_{$shelf}/{$board}/{$port}:{$onuindex}\n" . rtrim($m[1]) . "\n!";
            }
        }

        // If parsing failed for any block, return the full raw output so you still see something
        if (!$oltBlock && !$onuBlock) {
            return $text;
        }

        // Join the two blocks (only those that were found)
        $parts = array_values(array_filter([$oltBlock, $onuBlock]));
        return implode("\n", $parts);
    }

    public function createOltVlan($index, $description = null)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $description = $description ?: "ALBISMART-VLAN-{$index}";

        try {
            // ZTE VLAN RowStatus: 4 = createAndGo
            @$session->set("{$this->mibs['zteVlanRowStatus']}.$index", 'i', 4);

            // Set VLAN description (if supported by ZTE MIB)
            @$session->set("{$this->mibs['zteVlanDescription']}.$index", 's', $description);

            // NOTE: ZTE does not expose type/priority/attrib/forwarding MIBs like Huawei
            // If the frontend expects them, we should return dummy values to keep schema aligned
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return [
            'index'       => (string) $index,
            'description' => $description,
            'type'        => "7",     // dummy
            'priority'    => "255",   // dummy
            'status'      => "1",     // dummy active
            'attrib'      => "1",     // dummy
            'forwarding'  => "1",     // dummy
            "updated_at"  => (string) now()
        ];
    }

    public function readuplinks()
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $res = [];

        try {
            // zxAnVlanIfConfTaggedVlanList
            $vlans = @$session->walk("1.3.6.1.4.1.3902.1082.40.50.2.1.4.1.7", true);
        } catch (\Throwable $th) {
            $session->close();
            return [];
        }

        $session->close();
        $vlans = is_array($vlans) ? $vlans : [];

        foreach ($vlans as $oid => $value) {
            // Example OID: ...7.<ifIndex>.<subIndex>
            $parts   = explode('.', $oid);
            $ifIndex = $parts[count($parts) - 2] ?? null;
            if (empty($ifIndex)) continue;

            $str = trim($value, " \t\n\r\0\x0B\"'");
            if ($str === '' || $str === '-') continue;

            // Parse VLANs including ranges
            $expanded = [];
            foreach (explode(',', $str) as $v) {
                $v = trim($v);
                if ($v === '') continue;

                if (preg_match('/^(\d+)-(\d+)$/', $v, $m)) {
                    // Expand ranges like 263-266
                    $expanded = array_merge($expanded, range((int)$m[1], (int)$m[2]));
                } elseif (ctype_digit($v)) {
                    $expanded[] = (int)$v;
                }
            }

            if (!empty($expanded)) {
                // Reset array keys to ensure sequential JSON arrays
                $res[$ifIndex] = array_values($expanded);
            }
        }

        return $res;
    }

    /// add vlan in uplink and resolve and adopt for zte

    private function resolveIfIndexZte($session, int $frame, int $slot, int $port): array
    {
        // Tables
        $ifNameTbl = @$session->walk('1.3.6.1.2.1.31.1.1.1.1', true) ?: []; // ifName
        $ifDescrTbl = @$session->walk('1.3.6.1.2.1.2.2.1.2', true) ?: [];    // ifDescr

        // Merge, prefer ifName value when both exist
        $all = $ifNameTbl + $ifDescrTbl;

        $needles = [
            "xgei_{$frame}/{$slot}/{$port}",
            "gei_{$frame}/{$slot}/{$port}",
            "xgei-{$frame}/{$slot}/{$port}",
            "gei-{$frame}/{$slot}/{$port}",
            "xgei {$frame}/{$slot}/{$port}",
            "gei {$frame}/{$slot}/{$port}",
            // Some ZTE cards also expose two-level names; keep as fallback only:
            "xgei_{$slot}/{$port}",
            "gei_{$slot}/{$port}",
            "xgei-{$slot}/{$port}",
            "gei-{$slot}/{$port}",
        ];
        $tuple = "{$frame}/{$slot}/{$port}";
        $tupleRegex = "/(^|[^0-9])" . preg_quote($tuple, '/') . "([^0-9]|$)/i";

        $hits = [];

        foreach ($all as $oid => $val) {
            $valNorm = strtolower(trim((string)$val));
            foreach ($needles as $n) {
                if (strpos($valNorm, strtolower($n)) !== false) {
                    $parts = explode('.', $oid);
                    $idx = (int)end($parts);
                    $hits[$idx] = $val; // de-dupe by idx
                    continue 2;
                }
            }
            // Generic 1/4/3 tuple match (catch odd prefixes like "ethernet1/4/3")
            if (preg_match($tupleRegex, $valNorm)) {
                $parts = explode('.', $oid);
                $idx = (int)end($parts);
                $hits[$idx] = $val;
            }
        }

        if (count($hits) === 1) {
            $ifIndex = (int)array_key_first($hits);
            return [$ifIndex, $hits[$ifIndex]];
        }

        if (count($hits) > 1) {
            // Multiple candidates – return the first but include the list for logging
            $ifIndex = (int)array_key_first($hits);
            return [$ifIndex, $hits[$ifIndex]];
        }

        return [null, null];
    }

    public function configureUplink(int $vlan, int $frame, int $slot, int $port): array
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->valueretrieval = SNMP_VALUE_PLAIN;

        // 1) Resolve ifIndex from frame/slot/port (robust match)
        [$ifIndex, $ifLabel] = $this->resolveIfIndexZte($session, $frame, $slot, $port);
        if ($ifIndex === null) {
            $session->close();
            throw new \RuntimeException("ZTE ifIndex not found for frame={$frame} slot={$slot} port={$port}. Check ifName/ifDescr on the box.");
        }

        // 2) ZTE VLAN-IfConf OIDs: <base>.<ifIndex>.<subIndex>
        //    subIndex=0 → tagged list ops on most ZTE builds
        $subIndex = 0;
        $cmd      = 1; // 1 = add tagged VLAN

        $baseList = $this->mibs['zteVlanIfConfVlanList'] ?? '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.2';
        $baseCmd  = $this->mibs['zteVlanIfConfVlanCmd']  ?? '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.1';

        $oidList = "{$baseList}.{$ifIndex}.{$subIndex}";
        $oidCmd  = "{$baseCmd}.{$ifIndex}.{$subIndex}";

        // 3) Apply (same order/types as your working CLI)
        try {
            $ok = @$session->set(
                [$oidList, $oidCmd],
                ['s', 'i'],
                [(string)$vlan, $cmd]
            );
        } finally {
            $session->close();
        }

        return [
            'ifIndex' => $ifIndex,
            'ifLabel' => $ifLabel,
            'vlan'    => (string)$vlan,
            'cmd'     => $cmd,
            'status'  => $ok ? 'success' : 'failed',
            'note'    => 'Matched via ifName/ifDescr with multiple ZTE naming variants.',
        ];
    }

    /// delete vlan in uplink

    public function undoUplink(int $vlan, int $frame, int $slot, int $port): array
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
        $session->valueretrieval = SNMP_VALUE_PLAIN;

        // 1) Resolve ifIndex exactly like in configureUplink()
        [$ifIndex, $ifLabel] = $this->resolveIfIndexZte($session, $frame, $slot, $port);
        if ($ifIndex === null) {
            $session->close();
            throw new \RuntimeException("ZTE ifIndex not found for frame={$frame} slot={$slot} port={$port}.");
        }

        // 2) Base OIDs (same table as add), tagged list = subIndex 0
        $subIndex = 0;
        $baseList = $this->mibs['zteVlanIfConfVlanList'] ?? '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.2';
        $baseCmd  = $this->mibs['zteVlanIfConfVlanCmd']  ?? '1.3.6.1.4.1.3902.1082.40.50.2.1.5.1.1';
        $oidList  = "{$baseList}.{$ifIndex}.{$subIndex}";
        $oidCmd   = "{$baseCmd}.{$ifIndex}.{$subIndex}";

        $vlanInt = (int)$vlan;
        $vlanStr = (string)$vlanInt;

        try {
            // 3) If VLAN is PVID/native, change PVID first (ZTE blocks delete otherwise)
            $bridgePort = null;
            $map = @$session->walk('1.3.6.1.2.1.17.1.4.1.2', true); // dot1dBasePortIfIndex.<bp>=ifIndex
            if (is_array($map)) {
                foreach ($map as $oid => $val) {
                    if ((int)$val === $ifIndex) { $parts = explode('.', $oid); $bridgePort = (int)end($parts); break; }
                }
            }
            if ($bridgePort) {
                $pvid = @$session->get("1.3.6.1.2.1.17.7.1.4.5.1.1.$bridgePort");
                if ($pvid !== false && (int)$pvid === $vlanInt) {

                    @$session->set(["1.3.6.1.2.1.17.7.1.4.5.1.1.$bridgePort"], ['i'], [1]);
                    usleep(150 * 1000);
                }
            }


            $ok = @$session->set([$oidList, $oidCmd], ['s','i'], [$vlanStr, 2]);
            if (!$ok) { $ok = @$session->set([$oidList, $oidCmd], ['i','i'], [$vlanInt, 2]); }
            if (!$ok) { $ok = @$session->set([$oidList, $oidCmd], ['s','i'], [$vlanStr, 3])
                                ?: @$session->set([$oidList, $oidCmd], ['i','i'], [$vlanInt, 3]); }

        } finally {
            $session->close();
        }

        return [
            'ifIndex' => $ifIndex,
            'ifLabel' => $ifLabel,
            'vlan'    => (string)$vlanInt,
            'cmdTried'=> $ok ? 'done' : '2/3 with s/i',
            'status'  => $ok ? 'success' : 'failed',
        ];
    }

    public function removeOltVlan($index)
    {
        $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);

        try {
            // ZTE VLAN RowStatus: 6 = destroy
            @$session->set("{$this->mibs['zteVlanRowStatus']}.$index", 'i', 6);
        } catch (\Throwable $e) {
            $session->close();
            throw $e;
        }

        $session->close();

        return true;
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
     * Safely fetch and normalise a single SNMP value.
     */
    protected function snmpGetValue($host, $community, $oid, $timeout, $retry)
    {
        try {
            $value = @snmp2_get($host, $community, $oid, $timeout, $retry);
        } catch (\Throwable $e) {
            return null;
        }

        if ($value === false) {
            return null;
        }

        if (is_string($value) && stripos($value, 'No Such') !== false) {
            return null;
        }

        $clean = clearSNMPResult($value);
        if (is_string($clean) && stripos($clean, 'No Such') !== false) {
            return null;
        }

        return $clean;
    }

    /**
     * Extract the first numeric portion from mixed SNMP output.
     */
    protected function normalizeNumeric($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float)$value;
        }

        if (is_string($value) && preg_match('/-?\d+(?:\.\d+)?/', $value, $matches)) {
            return (float)$matches[0];
        }

        return null;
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
        // Local UTF-8 sanitizer to avoid Mongo/JSON errors on odd OctetStrings
        $sanitizeUtf8 = static function ($s): string {
            if ($s === null) return '';
            $s = is_string($s) ? $s : (string)$s;
            // strip control chars except \n\r\t
            $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
            $x = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
            if ($x === false) {
                $x = @mb_convert_encoding($s, 'UTF-8', 'UTF-8,ISO-8859-1,Windows-1252');
                if ($x === false) $x = '';
            }
            return $x;
        };

        try {
            $onuindex       = $onu->onuindex ?? null;
            $interfaceindex = $onu->interfaceindex ?? null;

            if (!isset($onuindex) || !isset($interfaceindex)) {
                [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
            }

            if (!isset($onuindex) || !isset($interfaceindex)) {
                return [
                    "status"            => 0,
                    "lastdowncause"     => 0,
                    "lastDyingGaspTime" => '',
                    "cattv"             => 0,
                    "rxoltsignal"       => null,
                    "rxontsignal"       => null,
                    "cattvpower"        => null
                ];
            }

            snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
            snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

            // Short timeouts so reboots don’t hang the request
            $TO = 300000; // 0.3s
            $RT = 0;      // no retries

            // ---------------- helpers ----------------
            $stripTypeLabel = static function ($v) {
                if (!is_string($v)) return $v;
                if (preg_match('~^\s*(INTEGER|Counter|Gauge|Gauge32|Timeticks|Opaque|STRING):\s*(.+)$~i', $v, $m)) {
                    return $m[2];
                }
                return $v;
            };
            $isNoSuch = static function ($v): bool {
                return is_string($v) && (stripos($v, 'No Such') !== false);
            };
            $getPlain = function (string $oid) use ($TO, $RT, $stripTypeLabel, $isNoSuch) {
                try {
                    $r = @snmp2_get($this->host, $this->writeCommunity, $oid, $TO, $RT);
                } catch (\Throwable $e) {
                    return null;
                }
                if ($r === false || $r === null) return null;
                $r = $stripTypeLabel($r);
                if ($isNoSuch($r)) return null;
                return $r;
            };
            $getStr = function (string $oid) use ($getPlain): string {
                try {
                    $r = $getPlain($oid);
                    if ($r === null) return '';
                    if (is_numeric($r)) return (string)$r;
                    return trim((string)$r);
                } catch (\Throwable $e) {
                    return '';
                }
            };
            $getNum = function (string $oid) use ($getPlain): ?float {
                try {
                    $r = $getPlain($oid);
                    return is_numeric($r) ? (float)$r : null;
                } catch (\Throwable $e) {
                    return null;
                }
            };
            // -------------- end helpers -------------

            // Defaults
            $status            = 0;
            $rxOntSignal       = null; // dBm*100
            $rxOltSignal       = null; // dBm*100
            $catTVPower        = null; // dBm
            $cattv             = 0;
            $lastDyingGaspTime = '';
            $ont_down_cause    = 0;

            // ZTE ONU phase: "4" means online
            $ztePhase = $getStr(".1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.$interfaceindex.$onuindex");

            if ($ztePhase === '4') {
                $status = 1;

                // ONT RX (downstream) — signed 16-bit in 0.002 dB, offset -30 dB
                $rawOnt = $getNum(".1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$interfaceindex.$onuindex.1");
                if ($rawOnt !== null && $rawOnt != 2147483647) {
                    $v = (int)$rawOnt;
                    if ($v >= 32768 && $v <= 65535) $v -= 65536; // 16-bit signed
                    $dbmHundredths = (int)round((($v * 0.002) - 30.0) * 100);
                    // No extra range filtering: return what device gives
                    $rxOntSignal = $dbmHundredths;
                } else {
                    $rxOntSignal = null;
                }

                // OLT RX (upstream) — restore your previous mapping (hundredths of dBm)
                $rawOlt = $getNum(".1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2.$interfaceindex.$onuindex");
                if ($rawOlt !== null && $rawOlt != 2147483647) {
                    // Example: raw=28492 → floor(28492/10)=2849 → 10000-2849=7151
                    $rxOltSignal = 10000 - (int)floor($rawOlt / -10.0);
                } else {
                    $rxOltSignal = null;
                }

                // ---------------- CATV capability logic ----------------
                $adminState = (int) $getNum("1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.1.$interfaceindex.$onuindex");
                $operState  = (int) $getNum("1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.2.$interfaceindex.$onuindex");
                $sigCap     = (int) $getNum("1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.7.$interfaceindex.$onuindex");

                // CATV = 1 only when Admin=1 (unlocked), Oper=1 (enabled), SigCap in {2,4,6,8}
                if ($adminState === 1 && $operState === 1 && in_array($sigCap, [2, 4, 6, 8], true)) {
                    $cattv = 1;

                    // CATV Power — convert from dBuW to dBm (×100)
                    $rawCat = $getNum("1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.8.$interfaceindex.$onuindex");
                    if ($rawCat !== null && $rawCat != 2147483647) {
                        $catTVPower = (int) round(($rawCat - 30) * 100); // e.g. 23 → -700
                    }
                } else {
                    $cattv = 0;
                    $catTVPower = null;
                }

            } else {
                // OFFLINE / other phases
                $lastDyingGaspTime = $getStr(".1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.6.$interfaceindex.$onuindex");
                $lastDyingGaspTime = $sanitizeUtf8($lastDyingGaspTime);

                $causeStr = $getStr(".1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.7.$interfaceindex.$onuindex");
                if ($causeStr !== '' && preg_match('~^-?\d+$~', $causeStr)) {
                    $ont_down_cause = (int)$causeStr;
                } else {
                    $ont_down_cause = 0;
                }
            }

            // Final sanitize (string only)
            $lastDyingGaspTime = $sanitizeUtf8($lastDyingGaspTime);

            return [
                "status"            => (int)$status,
                "lastdowncause"     => (int)$ont_down_cause,
                "lastDyingGaspTime" => $lastDyingGaspTime,
                "cattv"             => (int)$cattv,
                "rxoltsignal"       => $rxOltSignal,  // e.g. 7304
                "rxontsignal"       => $rxOntSignal,  // e.g. -2292
                "cattvpower"        => $catTVPower    // e.g. -2696.4
            ];
        } catch (\Throwable $e) {
            try { snmp_set_valueretrieval(SNMP_VALUE_LIBRARY); } catch (\Throwable $ignored) {}
            return [
                "status"            => 0,
                "lastdowncause"     => 0,
                "lastDyingGaspTime" => '',
                "cattv"             => 0,
                "rxoltsignal"       => null,
                "rxontsignal"       => null,
                "cattvpower"        => null
            ];
        }
    }

    public function readStatus($onu, $olt)
    {
        $data = [];

        $onuindex = $onu->onuindex;
        $board = $onu->board;
        $port = $onu->port;

        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        //[$servicePort1, $servicePort2] = collect($onu->service_ports ?? [])->pluck('service_port')->pad(2, 2500)->all();
        $file = storage_path('Telnet/zteGetStatus.sh');
        $cmd = implode(' ', array_map('escapeshellarg', [
            $file,
            $olt->olt_ip,
            $telnetPort,
            $olt->telnet_username,
            $olt->telnet_password,
            1,
            $board,
            $port,
            $onuindex,
        ]));
        exec($cmd, $data);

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

        $newData['optical-info'] = $a('*show pon power attenuation *', '*show gpon onu detail-info *');
        $newData['info'] = $a('*show gpon onu detail-info *', '*show gpon remote-onu interface video-ani *');
        $newData['ps-cat-port'] = $a('*show gpon remote-onu interface video-ani *', '*show gpon remote-onu interface eth *');
        $newData['ps-eth-port'] = $a('*show gpon remote-onu interface eth *', '*show gpon onu baseinfo *');
        $newData['register-info'] = $a('*show gpon onu baseinfo *', 'Total*', true);
        $newData['mac-address'] = $a('*show mac gpon onu *', '*show gpon remote-onu ip-host *');
        $newData['wan-info'] = $a('*show gpon remote-onu ip-host *', null);

        return $newData;
    }

    public function readSWInfo($onu)
    {
        // Local UTF-8 sanitizer
        $sanitizeUtf8 = static function ($s): string {
            if ($s === null) return '';
            $s = is_string($s) ? $s : (string)$s;
            $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
            $x = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
            if ($x === false) {
                $x = @mb_convert_encoding($s, 'UTF-8', 'UTF-8,ISO-8859-1,Windows-1252');
                if ($x === false) $x = '';
            }
            return $x;
        };
        $onuindex = $onu->onuindex ?? null;
        $interfaceindex = $onu->interfaceindex ?? null;

        if (!$onuindex || !$interfaceindex) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        $hostParts = explode(':', $this->host);
        $host = $hostParts[0];
        $port = $hostParts[1] ?? 161;
        $hostWithPort = "{$host}:{$port}";
        $readCommunity = $this->writeCommunity;

        // === SNMP queries ===
        $equipmentid = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.8.$interfaceindex.$onuindex"
        ));

        $ontversionrunningimg = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.2.$interfaceindex.$onuindex"
        ));

        $ontversionstandbyimg = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.2.$interfaceindex.$onuindex"
        ));

        $ontdesc = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2.$interfaceindex.$onuindex"
        ));

        $ontversion = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.15.$interfaceindex.$onuindex"
        ));

        $ethportnr = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.30.1.9.$interfaceindex.$onuindex"
        ));

        $potnr = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.30.1.13.$interfaceindex.$onuindex"
        ));

        $cattvnr = clearSNMPResult(@snmp2_get($hostWithPort, $readCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.30.1.14.$interfaceindex.$onuindex"
        ));

        return [
            "equipmentid"          => $sanitizeUtf8($equipmentid),
            "ontversionrunningimg" => $sanitizeUtf8($ontversionrunningimg),
            "ontversionstandbyimg" => $sanitizeUtf8($ontversionstandbyimg),
            "ontdesc"              => $sanitizeUtf8($ontdesc),
            "ontversion"           => $sanitizeUtf8($ontversion),
            "ethportnr"            => $ethportnr,
            "potnr"                => $potnr,
            "cattvnr"              => $cattvnr
        ];

    }

    public function readLiveTraffic($onu)
    {
        // --- Resolve indices ---
        $onuindex       = isset($onu->onuindex)        ? (int)$onu->onuindex        : null;
        $interfaceindex = isset($onu->interfaceindex)  ? (int)$onu->interfaceindex  : null;

        if (!$onuindex) {
            // allow your helper to derive indexes if missing
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
            $onuindex = (int)$onuindex;
        }

        // --- Target & community ---
        $host      = (string)$this->host;  // "IP" or "IP:PORT"
        $community = ($this->readCommunity ?? null) ?? ($this->writeCommunity ?? null);

        // --- OIDs (bytes counters per ONU index) ---
        // Rx bytes (downstream) / Tx bytes (upstream):
        $oid_rx_bytes = "1.3.6.1.4.1.3902.1015.1010.5.5.1.2.$onuindex";
        $oid_tx_bytes = "1.3.6.1.4.1.3902.1015.1010.5.5.1.17.$onuindex";
        // sysUpTime (Timeticks)
        $oid_uptime   = "1.3.6.1.2.1.1.3.0";

        // --- helpers ---
        $parseNumber = function ($v) {
            // Accept "Counter64: 123", "Gauge32: 351", "INTEGER: 42", or plain digits
            if ($v === null || $v === false) return null;
            if (is_numeric($v)) return (string)(int)$v;
            if (preg_match('/(-?\d+)/', (string)$v, $m)) return (string)$m[1];
            return null;
        };
        $parseTimeticksRaw = function ($v) {
            // "Timeticks: (1789549849) 207 days  2:19:09.49" => "1789549849"
            if ($v === null || $v === false) return null;
            if (preg_match('/\((\d+)\)/', (string)$v, $m)) return (string)$m[1];
            // fallback: any first integer we see
            if (preg_match('/(\d+)/', (string)$v, $m)) return (string)$m[1];
            return null;
        };

        $ok = true;
        $err = null;
        try {
            $rx_raw     = @snmp2_get($host, $community, $oid_rx_bytes);
            $tx_raw     = @snmp2_get($host, $community, $oid_tx_bytes);
            $uptime_raw = @snmp2_get($host, $community, $oid_uptime);

            $rx = $parseNumber($rx_raw);
            $tx = $parseNumber($tx_raw);
            $up = $parseTimeticksRaw($uptime_raw);

            if ($rx === null || $tx === null || $up === null) {
                $ok  = false;
                $err = "SNMP read/parse failed";
            }

            return [
                    "download" => $rx ?? "0", // bytes as string
                    "upload"   => $tx ?? "0", // bytes as string
                    "uptime"   => $up ?? "0"  // timeticks (1/100s) as string
                // optional debug if you want:
                // "debug"   => ["rx_raw"=>$rx_raw, "tx_raw"=>$tx_raw, "uptime_raw"=>$uptime_raw, "err"=>$err]
            ];
        } catch (\Throwable $e) {
            return [
                "download" => "0",
                "upload"   => "0",
                "uptime"   => "0"
                // "error" => $e->getMessage()
            ];
        }
    }

    protected function snToRawZte($sn)
    {
        // First 4 chars = ASCII vendor ID → hex
        $rawsn = bin2hex(substr($sn, 0, 4));
        // Remaining chars (serial) → keep as ASCII/hex string
        $rawsn .= substr($sn, 4);

        // Return continuous uppercase hex string (same as Huawei)
        return strtoupper($rawsn);
    }
    protected function getOnuIndexes($onu)
    {
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // Use zxAnGponRmOnuSerialNum from ZTE-AN-GPON-REMOTE-ONU-MIB
        $result = @snmp2_real_walk(
            $this->host,
            $this->writeCommunity,
            ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3", // ONU Serial Numbers
            100000,
            2
        );

        if (empty($result)) {
            abort(422, "No ONUs found in ZTE OLT!");
        }

        $targetSn = strtoupper(trim($onu->sn)); // e.g. "ZTEGC08C355F"

        foreach ($result as $oid => $hexString) {
            $decodedSn = $this->decodeZteHexSerial($hexString);

            //if (strtoupper($decodedSn) === $targetSn) {
            if (strcasecmp(trim($decodedSn), trim($targetSn)) === 0) {
                $parts = explode('.', $oid);
                $onuIndex = (int)array_pop($parts);
                $interfaceIndex = (int)array_pop($parts);
                return [$interfaceIndex, $onuIndex];
            }
        }

        abort(422, "Couldn't find ONU index and interface index in ZTE OLT!");
    }
    /**
    * Decode ZTE ONU serial from SNMP Hex-STRING into readable ASCII+hex form.
    * Example: "5A 54 45 47 C0 8C 35 5F" → "ZTEGC08C355F"
    */
    protected function decodeZteHexSerial($value)
    {
        if (!$value) return null;

        // Clean up common formatting
        $val = trim(str_replace(['"', "\n", "\r"], '', $value));
        $val = trim(str_ireplace('Hex-STRING:', '', $val));

        // Case 1: Looks like hex bytes (e.g. "5A 54 45 47 C6 99 8D 9D")
        if (preg_match('/^([0-9A-Fa-f]{2}\s+){3,}[0-9A-Fa-f]{2}$/', $val)) {
            $parts = preg_split('/\s+/', $val);
            $bytes = '';
            foreach ($parts as $byte) {
                $bytes .= chr(hexdec($byte));
            }

            $vendor = substr($bytes, 0, 4);                      // e.g. "ZTEG"
            $serial = strtoupper(bin2hex(substr($bytes, 4)));    // e.g. "C6998D9D"
            return $vendor . $serial;                            // → "ZTEGC6998D9D"
        }

        // Case 2: Raw binary (rare, but handle)
        if (preg_match('/[[:cntrl:]]/', $val)) {
            $hex = strtoupper(bin2hex($val));
            $vendor = hex2bin(substr($hex, 0, 8));
            $serial = strtoupper(substr($hex, 8));
            return $vendor . $serial;
        }

        // Case 3: Already ASCII serial like ZTEGC6998D9D
        return strtoupper($val);
    }

    /**
    * Parse ZTE SNMP DateAndTime (Hex-STRING: YY YY MM DD hh mm ss …).
    */
    protected function parseZteDateTime($hex)
    {
        if (empty($hex)) return null;
        $bytes = preg_split('/\s+/', trim(str_replace('Hex-STRING:', '', $hex)));
        if (count($bytes) < 7) return null;

        $year   = hexdec($bytes[0]) * 256 + hexdec($bytes[1]);
        $month  = hexdec($bytes[2]);
        $day    = hexdec($bytes[3]);
        $hour   = hexdec($bytes[4]);
        $minute = hexdec($bytes[5]);
        $second = hexdec($bytes[6]);

        return sprintf("%04d-%02d-%02d %02d:%02d:%02d",
            $year, $month, $day, $hour, $minute, $second
        );
    }

    protected function getZteDisabledSnList()
    {
        $snOid = "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.6"; // ONU SN
        $stOid = "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.1"; // Admin status

        $snWalk = @snmp2_real_walk($this->host, $this->writeCommunity, $snOid);
        $stWalk = @snmp2_real_walk($this->host, $this->writeCommunity, $stOid);

        if (empty($snWalk) || empty($stWalk)) return [];

        // Build map: [ifIndex.onuIndex => status]
        $statusMap = [];
        foreach ($stWalk as $oid => $val) {
            $cleanVal = preg_replace('/[^0-9]/', '', $val);
            $status = (int)$cleanVal;
            if ($status !== 2) continue; // Only disabled

            $parts = explode('.', $oid);
            $onuIndex = array_pop($parts);
            $ifIndex  = array_pop($parts);
            $statusMap["$ifIndex.$onuIndex"] = 2;
        }

        $disabledSns = [];
        foreach ($snWalk as $oid => $val) {
            $parts = explode('.', $oid);
            $onuIndex = array_pop($parts);
            $ifIndex  = array_pop($parts);
            $key = "$ifIndex.$onuIndex";

            if (!isset($statusMap[$key])) continue;

            $decoded = strtoupper(trim($this->decodeZteHexSerial($val)));
            if (!empty($decoded)) {
                $disabledSns[] = $decoded;
            }
        }

        return $disabledSns;
    }

    /**
    * Read all unconfigured ONUs from ZTE OLT.
    */
    public function readUnconfiguredOnu($olt)
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        $data = [];

        // --- Quick OLT reachability check
        $result = clearSNMPResult(@snmp2_get(
            $this->host,
            $this->writeCommunity,
            ".1.3.6.1.2.1.1.3.0", // sysUpTime
            1000000,
            1
        ));
        if (empty($result)) return [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // ------------------------------------------------------------------
        // Build ifIndex → ifName mapping (strip STRING: if present)
        // ------------------------------------------------------------------
        $ifNames = @snmp2_real_walk(
            $this->host,
            $this->writeCommunity,
            "1.3.6.1.2.1.31.1.1.1.1" // ifName
        );

        $ifMap = [];
        if (!empty($ifNames)) {
            foreach ($ifNames as $k => $v) {
                $idx = $this->arrayLastElement($k);
                $v = trim(preg_replace('/^STRING:\s*/i', '', str_replace('"', '', $v)));
                $ifMap[$idx] = $v;
            }
        }

        // ------------------------------------------------------------------
        // Load list of disabled ONU serial numbers (cross-table correlation)
        // ------------------------------------------------------------------
        $disabledSnList = $this->getZteDisabledSnList();

        // ------------------------------------------------------------------
        // 1. Walk Unconfigured ONU serials
        // ------------------------------------------------------------------
        try {
            $result = snmp2_real_walk(
                $this->host,
                $this->writeCommunity,
                "1.3.6.1.4.1.3902.1082.500.10.2.2.5.1.2" // zxAnGponSrvUnConfOnuSn
            );
        } catch (\Throwable $e) {
            return [];
        }

        if (empty($result)) return [];

        // ------------------------------------------------------------------
        // 2. Iterate each ONU and decode properly
        // ------------------------------------------------------------------
        foreach ($result as $key => $value) {
            // Extract indexes
            $parts = explode('.', $key);
            $onuIndex = (int)end($parts);
            $interfaceIndex = (int)prev($parts);

            // Decode SN
            $decodedSn = strtoupper(trim($this->decodeZteHexSerial($value)));

            // Skip if ONU SN is disabled (provisioned but disabled)
            if (in_array($decodedSn, $disabledSnList, true)) {
                continue;
            }

            // Clean raw hex string
            $clean = trim(str_replace(['Hex-STRING:', '"', "\n", "\r"], '', $value));
            $clean = preg_replace('/\s+/', ' ', $clean);
            $rawsn = strtoupper(str_replace(' ', '', $clean));

            $interfaceName = $ifMap[$interfaceIndex] ?? "ifIndex-$interfaceIndex";

            // Parse shelf/board/port from gpon_ string
            $shelf_no = $board = $port = null;
            if (preg_match('/gpon_(\d+)\/(\d+)\/(\d+)/', $interfaceName, $m)) {
                $shelf_no = '0';
                $board    = (int)$m[2];
                $port     = (int)$m[3];
            }

            // Interface alias
            $interfaceAlias = clearSNMPResult(@snmp2_get(
                $this->host,
                $this->writeCommunity,
                "1.3.6.1.2.1.31.1.1.1.18.$interfaceIndex"
            ));

            // ONU type
            $type = clearSNMPResult(@snmp2_get(
                $this->host,
                $this->writeCommunity,
                "1.3.6.1.4.1.3902.1082.500.10.2.2.5.1.7.$interfaceIndex.$onuIndex"
            ));

            // Software version
            $sv = clearSNMPResult(@snmp2_get(
                $this->host,
                $this->writeCommunity,
                "1.3.6.1.4.1.3902.1082.500.10.2.2.5.1.8.$interfaceIndex.$onuIndex"
            ));

            // Online time
            $onlineTimeRaw = @snmp2_get(
                $this->host,
                $this->writeCommunity,
                "1.3.6.1.4.1.3902.1082.500.10.2.2.5.1.9.$interfaceIndex.$onuIndex"
            );
            $onlineTime = $this->parseZteDateTime($onlineTimeRaw);

            $data[] = [
                "sn"              => $decodedSn,
                "rawsn"           => $rawsn,
                "interfaceindex"  => $interfaceIndex,
                "interfacename"   => $interfaceName,
                "interfacealias"  => $interfaceAlias,
                "shelf_no"        => $shelf_no,
                "board"           => $board,
                "port"            => $port,
                "type"            => $type,
                "softwareversion" => $sv,
                "hwmodel"         => $type ?: 'Unknown',
                "onlinetime"      => $onlineTime,
                "olt" => [
                    "from"  => "backbone/olts",
                    "name"  => $olt->name,
                    "value" => $olt->id,
                ]
            ];
        }

        return $data;
    }

    protected function getZteMacCount($ifIndex, $onuIndex)
    {
        // zxAnPonOnuMacAddrLearnedCount.<ifIndex>.<onuIndex>.<uniIndex>
        // We sum across all UNI indices
        $baseOid = "1.3.6.1.4.1.3902.1082.500.20.2.4.15.1.10";
        $macWalk = @snmp2_real_walk(
            $this->host,
            $this->writeCommunity,
            "{$baseOid}.{$ifIndex}.{$onuIndex}",
            10000000,
            2
        );

        $total = 0;
        if ($macWalk !== false && count($macWalk) > 0) {
            foreach ($macWalk as $key => $val) {
                $v = clearSNMPResult($val);
                if (is_numeric($v)) $total += (int)$v;
            }
        }
        return $total;
    }

    protected function getZteOnuCount($theindex)
    {
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // zxAnGponRmOnuSerialNum table (indexed by ifIndex)
        $oid = ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.$theindex";

        try {
            $entries = @snmp2_real_walk(
                $this->host,
                $this->writeCommunity,
                $oid,
                5000000,
                1
            );

            if ($entries !== false && is_array($entries) && count($entries) > 0) {
                return count($entries);
            }

            // Fallback: use the interface ONU counter OID if the SN table walk returned nothing
            $fallbackOid = ".1.3.6.1.4.1.3902.1082.500.20.1.2.7.1.6.$theindex";
            $value = @snmp2_get($this->host, $this->writeCommunity, $fallbackOid, 5000000, 1);

            $count = clearSNMPResult($value);
            return is_numeric($count) ? (int)$count : 0;
        } catch (\Throwable $e) {
            logger()->error("ZTE SNMP getZteOnuCount error: " . $e->getMessage());
            return 0;
        }
    }


    public function readOnuSnmp($onu){
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $onuindex = $onu->onuindex ?? null;
        $theindex = $onu->interfaceindex ?? null;
        if (!isset($onuindex) || !isset($theindex)) {
            [$theindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        // ---- Host/comm/timeout ----
        $host = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));
        $commRead  = $this->writeCommunity;
        $timeoutUs = $this->timeoutRead  ?? 800000; // 0.8s
        $retries   = $this->retryRead    ?? 1;

        // ---- Helpers të përgjithshëm ----
        $clean = static function ($v) {
            if ($v === false || $v === null) return null;
            if (is_string($v)) {
                $v = preg_replace('/^\s*(?:INTEGER|Gauge32|Counter(?:32|64)?|STRING|OCTET STRING|IpAddress|Timeticks):\s*/i', '', $v);
                $v = trim($v, "\" \t\r\n");
            }
            return $v;
        };
        $readableSeconds = function (int $ticks) {
            return readableSeconds($ticks);
        };

        // ---- Llogarit rack/board/port identike si më parë ----
        $shelf_no = ( $theindex & bindec('00000001111110000000000000000000') ) >> 19 ;
        $board    = ( $theindex & bindec('00000000000001111110000000000000') ) >> 13 ;
        $port     = ( $theindex & bindec('00000000000000000001111100000000') ) >> 8;

        // ---- Seanca OO + multi-GET (fast-path) ----
        $s = new \SNMP(\SNMP::VERSION_2C, $host, $commRead, $timeoutUs, $retries);
        $s->valueretrieval = SNMP_VALUE_PLAIN;

        $txBase = isset($this->mibs['zteTxpower'])
            ? ($this->mibs['zteTxpower'] . "." . $theindex)
            : "1.3.6.1.4.1.3902.1082.500.10.1.1.2.1.6.$theindex";

        $oids = [
            "1.3.6.1.2.1.1.3.0",                                        // 0 olt_uptime
            "1.3.6.1.2.1.31.1.1.1.1.$theindex",                         // 1 ifName
            "1.3.6.1.2.1.31.1.1.1.18.$theindex",                        // 2 ifAlias (ops.)
            $txBase,                                                    // 3 txpowerRaw
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.$theindex.$onuindex", // 4 SN
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2.$theindex.$onuindex", // 5 ont_description
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.15.$theindex.$onuindex",// 6 ont_type
            "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$onuindex.1", // 7 rxOntRaw
            "1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2.$theindex.$onuindex",    // 8 rxOltRaw
            "1.3.6.1.4.1.3902.1082.500.10.2.3.10.1.2.$theindex.$onuindex",  // 9 dist1
            "1.3.6.1.4.1.3902.1082.500.20.2.3.10.1.2.$theindex.$onuindex",  // 10 dist2
            "1.3.6.1.4.1.3902.1082.30.40.2.4.1.8.$theindex",                // 11 portTemp m°C
            "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$onuindex.1",// 12 voltRaw
            "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.14.$theindex.$onuindex.0",// 13 down1
            "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.17.$theindex.$onuindex.0",// 14 down2
            "1.3.6.1.2.1.2.2.1.9.$theindex",                                 // 15 pon ifUptime
        ];

        $resp = @$s->get($oids);
        $rawMap = [];
        if (is_array($resp)) {
            foreach ($oids as $i => $oid) $rawMap[$oid] = $resp[$i] ?? null;
        }

        // Nëse s’erdhi SN → kalo në rrugën e vjetër (walk-first) POSHTË
        $snProbe = $rawMap[$oids[4]] ?? null;
        $fastPathOk = !( $snProbe === null || $snProbe === false || $snProbe === '' || $snProbe === '""' );

        $data = [];
        $ethernetportsTop = null;
        $onu_data = [];
        $ont_logs = [];

        // ---------------- FAST PATH ----------------
        if ($fastPathOk) {
            $g = function(string $oid) use ($rawMap, $clean) {
                return $clean($rawMap[$oid] ?? null);
            };
            $mapDowncause = function($n) {
                $n = is_numeric($n) ? (int)$n : null;
                return match ($n) {
                    2 => "LOS",
                    3 => "Off or Power failure",
                    255,1,0,null => "Online",
                    default => "Other/Unknown",
                };
            };

            $olt_uptime = $g($oids[0]);
            $ifName     = $g($oids[1]);
            $description= $ifName;
            $type       = Str::before((string)$ifName, " ");

            $txpowerRaw = $g($oids[3]);
            $txpower    = (is_numeric($txpowerRaw) && (int)$txpowerRaw !== 2147483647)
                            ? round(((float)$txpowerRaw)/1000, 3) : null;

            $sn    = normalizeSnmp($g($oids[4]));
            $rawsn = snToRawSN($sn);
            $ont_description = $g($oids[5]);
            $ont_type        = $g($oids[6]);

            $rxOntSignal_dbm = null;
            $rxOntRaw = $g($oids[7]);
            if (is_numeric($rxOntRaw)) {
                $v = (int)$rxOntRaw; if ($v >= 32768) $v -= 65536;
                $rxOntSignal_dbm = round(($v * 0.002) - 30.0, 2);
            }

            $rxOltSignal_dbm = null;
            $rxOltRaw = $g($oids[8]);
            if (is_numeric($rxOltRaw)) {
                $hund = 10000 - intval(((int)$rxOltRaw)/10);
                $rxOltSignal_dbm = round($hund / 100, 2);
                if ($rxOltSignal_dbm > 10 || $rxOltSignal_dbm < -60) $rxOltSignal_dbm = null;
            }

            $ont_distance = null;
            $d1 = $g($oids[9]); $d2 = $g($oids[10]);
            if (is_numeric($d1) && (int)$d1>0 && (int)$d1<2147483647) $ont_distance=(string)(int)$d1;
            elseif (is_numeric($d2) && (int)$d2>0 && (int)$d2<2147483647) $ont_distance=(string)(int)$d2;

            $tRaw = $g($oids[11]);
            $ont_temperature = (is_numeric($tRaw) && (int)$tRaw !== 2147483647) ? round(((float)$tRaw)/1000, 3) : null;

            $OntOpticalDdmVoltage = null;
            $vRaw = $g($oids[12]);
            if (is_numeric($vRaw)) {
                $vr = (int)$vRaw;
                if ($vr > 0 && $vr != 2147483647) $OntOpticalDdmVoltage = round($vr / 100, 2);
            }

            $dc = $g($oids[13]); if ($dc === null || $dc === "" || $dc === "\"\"") $dc = $g($oids[14]);
            $downcauseText = $mapDowncause($dc);
            $ont_logs[] = ['log_index'=>'0','uptime'=>'','downtime'=>'','downcause'=>$downcauseText];

            $ponuptime = $readableSeconds((int)($g($oids[15]) ?? 0));

            $s->close();

            $onu_qty_in_interface = $this->getZteOnuCount($theindex);
            $macAddresses         = $this->getZteMacCount($theindex, $onuindex);
            $ports = $this->getZteEthernetPorts($theindex, $onuindex);

            // Injekto emrin e portit "eth_0/x" direkt këtu
            if (!empty($ports)) {
                foreach ($ports as &$p) {
                    $idx = isset($p['index']) ? (int)$p['index'] : null;
                    if ($idx !== null && $idx > 0) {
                        $p['port'] = $p['port'] ?? ("eth_0/" . $idx);
                    }
                }
                unset($p);
            }

            if (!empty($ports)) {
                $ethernetportsTop = array_map(function ($p) {
                    return [
                        'index'    => (string)($p['index'] ?? ''),
                        'vlan_id'  => (string)($p['vlan_id'] ?? ''),
                        'status'   => (string)($p['status'] ?? ''),
                        'mode'     => $p['mode'] ?? null,
                        'allowedVlans' => $p['allowedVlans'] ?? null,
                        'ethernetNegotiationMode' => $p['ethernetNegotiationMode'] ?? null,
                        'ethPortType'             => $p['ethPortType'] ?? null,
                        'ethSpeed'                => $p['ethSpeed'] ?? null,
                        'ethOnlineState'          => $p['ethOnlineState'] ?? null,
                    ];
                }, $ports);
            }

            $data[] = [
                "description" => $description,
                "type" => $type,
                'olt_uptime' => $olt_uptime,
                "index" => $theindex,
                "shelf_no" => $shelf_no,
                "board" => $board,
                "port" => $port,
                "ponuptime" => $ponuptime,
                "rangemin" => 0,
                "rangemax" => 20,
                "adminstatus" => "1",
                "status" => "1",
                "txpower" => $txpower,
                "onu_qty_in_interface" => $onu_qty_in_interface,
                "ont_registered_in_interface" => [[
                    'interfaceindex' => $theindex,
                    'onuindex'       => (string)$onuindex,
                    'sn'             => (string)$sn,
                    'rawsn'          => (string)$rawsn,
                    'ont_description'=> $ont_description,
                    'ont_type'       => $ont_type,
                    'ont_profile'    => '-',
                    'ethernetports'  => $ports,
                    'ipConfigInfo'   => null,
                    'ont_temperature'=> $ont_temperature,
                    'ont_distance'   => $ont_distance,
                    'rxontsignal'    => $rxOntSignal_dbm,
                    'rxoltsignal'    => $rxOltSignal_dbm,
                    'macAddresses'   => $macAddresses,
                    'OntOpticalDdmVoltage' => $OntOpticalDdmVoltage,
                    'uptime' => '0h 0m 0s',
                    'outage_score' => '99%',
                    'cpu_usage' => '1%',
                    'throu' => '1%',
                    'memory_usage' => '1%',
                    'throughput_rx' => '1.66 kbps',
                    'throughput_tx' => '2.66 kbps',
                    'experience' => '100%',
                ]],
                "ont_logs" => $ont_logs,
                "ethernetports" => $ethernetportsTop,
                "updated_at" => (string)now()
            ];

            return $data;
        }

        // ---------------- SLOW PATH (optimizuar me të njëjtët timeout/retry) ----------------

        $olt_uptime = $clean(@snmp2_get($host, $commRead, ".1.3.6.1.2.1.1.3.0", $timeoutUs, $retries));
        $type       = $clean(@snmp2_get($host, $commRead, "1.3.6.1.2.1.31.1.1.1.1.".$theindex, $timeoutUs, $retries));
        $description = $type;
        $type = Str::before($type, " ");

        $adminstatus = "1";
        $ponstatus   = "1";
        $rangemin    = 0;
        $rangemax    = 20;

        $txpowerRaw = $clean(@snmp2_get(
            $host,
            $commRead,
            (isset($this->mibs['zteTxpower']) ? $this->mibs['zteTxpower'] : ".1.3.6.1.4.1.3902.1082.500.10.1.1.2.1.6").".".$theindex,
            $timeoutUs, $retries
        ));
        $txpower = (is_numeric($txpowerRaw) && (int)$txpowerRaw !== 2147483647) ? round(((float)$txpowerRaw)/1000, 3) : null;

        $onu_qty_in_interface = $this->getZteOnuCount($theindex);

        $decodeDateAndTime = function($s) {
            if ($s === null) return "";
            $t = trim((string)$s);
            if ($t === "" || $t === "\"\"") return "";
            $hex = null;
            if (preg_match('/0x([0-9A-Fa-f]+)/', $t, $m)) {
                $hex = $m[1];
            } elseif (stripos($t, 'Hex-STRING:') !== false) {
                $bytes = trim(str_ireplace('Hex-STRING:', '', $t));
                $hex = preg_replace('/\s+/', '', $bytes);
            } else {
                $t = trim($t, '"');
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $t)) return $t;
                $bin = $t;
                if ($bin === '') return '';
                $hex = bin2hex($bin);
            }
            if ($hex === null || strlen($hex) < 14) return "";
            $y=hexdec(substr($hex,0,4)); $mo=hexdec(substr($hex,4,2)); $d=hexdec(substr($hex,6,2));
            $h=hexdec(substr($hex,8,2)); $mi=hexdec(substr($hex,10,2)); $s2=hexdec(substr($hex,12,2));
            if ($y===0||$mo===0||$d===0) return "";
            return sprintf("%04d-%02d-%02d %02d:%02d:%02d",$y,$mo,$d,$h,$mi,$s2);
        };
        $isZeroBlob = function($s) {
            $t = trim((string)$s);
            return (bool)preg_match('/^(?:"?)(?:00\\s*){4,}"?$/', $t);
        };
        $mapDowncause = function($n) {
            $n = is_numeric($n) ? (int)$n : null;
            if ($n === 2) return "LOS";
            if ($n === 3) return "Off or Power failure";
            if ($n === 255 || $n === 1 || $n === 0 || $n === null) return "Online";
            return "Other/Unknown";
        };

        $getPortTempC = function($ifIndex) use ($host, $commRead, $timeoutUs, $retries) {
            $base = "1.3.6.1.4.1.3902.1082.30.40.2.4.1.8";
            $v = @snmp2_get($host, $commRead, $base.".".$ifIndex, $timeoutUs, $retries);
            $v = clearSNMPResult($v);
            if (is_numeric($v) && (int)$v !== 2147483647) {
                return round(((float)$v)/1000, 3);
            }
            $walk = @snmp2_real_walk($host, $commRead, $base, min($timeoutUs, 3000000), 1);
            if ($walk !== false) {
                foreach ($walk as $k => $val) {
                    if (substr($k, -strlen(".$ifIndex")) === ".".$ifIndex) {
                        $n = clearSNMPResult($val);
                        if (is_numeric($n) && (int)$n !== 2147483647) {
                            return round(((float)$n)/1000, 3);
                        }
                    }
                }
            }
            return null;
        };

        $ont_logs = [];
        $onu_data = [];
        $ethernetportsTop = null;
        $onuWalkOid = ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.".$theindex;

        $walk = @snmp2_real_walk($host, $commRead, $onuWalkOid, $timeoutUs, $retries);

        if ($walk !== false && count($walk) > 0) {
            foreach ($walk as $key => $rawValue) {
                $rawStr = (string)$rawValue;
                if (stripos($rawStr, "Hex-STRING") === false) continue;

                $currOnuIndex = arrayLastElement($key);
                if ((string)$currOnuIndex !== (string)$onuindex) continue;

                $sn    = normalizeSnmp($rawValue);
                $rawsn = snToRawSN($sn);

                $ont_description = clearSNMPResult(@snmp2_get($host,$commRead,
                    ".1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2.$theindex.$currOnuIndex", $timeoutUs,$retries));
                $ont_type = clearSNMPResult(@snmp2_get($host,$commRead,
                    ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.15.$theindex.$currOnuIndex", $timeoutUs,$retries));

                $ont_distance   = null;
                $ont_temperature= $getPortTempC($theindex);
                $rxOntSignal_dbm= null;
                $rxOltSignal_dbm= null;

                $rxOntRaw = @snmp2_get($host,$commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$currOnuIndex.1", $timeoutUs,$retries);
                $rxOntRaw = clearSNMPResult($rxOntRaw);
                if (is_numeric($rxOntRaw)) {
                    $v = (int)$rxOntRaw; if ($v >= 32768 && $v <= 65535) $v -= 65536;
                    $rxOntSignal_dbm = round(($v * 0.002) - 30.0, 2);
                }

                $rxOltRaw = @snmp2_get($host,$commRead,
                    "1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2.$theindex.$currOnuIndex", $timeoutUs,$retries);
                $rxOltRaw = clearSNMPResult($rxOltRaw);
                if (is_numeric($rxOltRaw)) {
                    $hund = 10000 - intval(((int)$rxOltRaw)/10);
                    $rxOltSignal_dbm = round($hund / 100, 2);
                    if ($rxOltSignal_dbm > 10 || $rxOltSignal_dbm < -60) $rxOltSignal_dbm = null;
                }

                $dist1 = @snmp2_get($host,$commRead,
                    "1.3.6.1.4.1.3902.1082.500.10.2.3.10.1.2.$theindex.$currOnuIndex", $timeoutUs,$retries);
                $dist1 = clearSNMPResult($dist1);
                if (is_numeric($dist1) && (int)$dist1 > 0 && (int)$dist1 < 2147483647) {
                    $ont_distance = (string)(int)$dist1;
                } else {
                    $dist2 = @snmp2_get($host,$commRead,
                        "1.3.6.1.4.1.3902.1082.500.20.2.3.10.1.2.$theindex.$currOnuIndex", $timeoutUs,$retries);
                    $dist2 = clearSNMPResult($dist2);
                    if (is_numeric($dist2) && (int)$dist2 > 0 && (int)$dist2 < 2147483647) {
                        $ont_distance = (string)(int)$dist2;
                    }
                }

                $OntOpticalDdmVoltage = null;
                $voltRaw = @snmp2_get(
                    $host, $commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$currOnuIndex.1",
                    $timeoutUs, $retries
                );
                $voltRaw = clearSNMPResult($voltRaw);
                if (is_numeric($voltRaw)) {
                    $vr = (int)$voltRaw;
                    if ($vr > 0 && $vr != 2147483647) $OntOpticalDdmVoltage = round($vr / 100, 2);
                }

                // current-state ont_logs
                $ont_logs = [];
                snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
                $secsRaw = @snmp2_get(
                    $host,
                    $commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$currOnuIndex.1",
                    $timeoutUs, $retries
                );
                $secs = is_numeric($secsRaw) ? (int)$secsRaw : 0;
                $sinceUtc = "";
                if ($secs > 0 && $secs < 2147483647) $sinceUtc = gmdate('Y-m-d H:i:s\Z', time() - $secs);
                $tryCause = function($host,$comm,$base,$timeoutUs,$retries) {
                    $val = @snmp2_get($host,$comm,$base.".0",$timeoutUs,$retries);
                    if ($val === false || $val === "" || $val === "\"\"") $val = @snmp2_get($host,$comm,$base.".1",$timeoutUs,$retries);
                    return $val;
                };
                $dc = $tryCause($host, $commRead, "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.14.$theindex.$currOnuIndex", $timeoutUs,$retries);
                if ($dc === false || $dc === "" || $dc === "\"\"") {
                    $dc = $tryCause($host, $commRead, "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.17.$theindex.$currOnuIndex", $timeoutUs,$retries);
                }
                snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
                $downcauseText = $mapDowncause($dc);

                $ont_logs[] = [
                    'log_index' => '0',
                    'uptime'    => $sinceUtc,
                    'downtime'  => '',
                    'downcause' => $downcauseText,
                ];

                $macAddresses = $this->getZteMacCount($theindex, $currOnuIndex);

                $ports = $this->getZteEthernetPorts($theindex, $currOnuIndex);

                // Injekto emrin e portit "eth_0/x" – njëjtë si te fast-path
                if (!empty($ports)) {
                    foreach ($ports as &$p) {
                        $idx = isset($p['index']) ? (int)$p['index'] : null;
                        if ($idx !== null && $idx > 0) {
                            $p['port'] = $p['port'] ?? ("eth_0/" . $idx);
                        }
                    }
                    unset($p);
                }

                $onu_data[] = [
                    'interfaceindex' => $theindex,
                    'onuindex' => (string)$currOnuIndex,
                    'sn' => (string)$sn,
                    'rawsn' => (string)$rawsn,
                    'ont_description' => $ont_description,
                    'ont_type' => $ont_type,
                    'ont_profile' => '-',
                    'ethernetports' => $ports,
                    'ipConfigInfo' => null,
                    'ont_temperature' => $ont_temperature,
                    'ont_distance' => $ont_distance,
                    'rxontsignal' => $rxOntSignal_dbm,
                    'rxoltsignal' => $rxOltSignal_dbm,
                    'macAddresses' => $macAddresses,
                    'OntOpticalDdmVoltage' => $OntOpticalDdmVoltage,
                    'uptime' => '0h 0m 0s',
                    'outage_score' => '99%',
                    'cpu_usage' => '1%',
                    'throu' => '1%',
                    'memory_usage' => '1%',
                    'throughput_rx' => '1.66 kbps',
                    'throughput_tx' => '2.66 kbps',
                    'experience' => '100%',
                ];

                if (!empty($ports)) {
                    $ethernetportsTop = array_map(function ($p) {
                        return [
                            'index'    => (string)($p['index'] ?? ''),
                            'vlan_id'  => (string)($p['vlan_id'] ?? ''),
                            'status'   => (string)($p['status'] ?? ''),
                            'mode'     => $p['mode'] ?? null,
                            'allowedVlans' => $p['allowedVlans'] ?? null,
                            'ethernetNegotiationMode' => $p['ethernetNegotiationMode'] ?? null,
                            'ethPortType'             => $p['ethPortType'] ?? null,
                            'ethSpeed'                => $p['ethSpeed'] ?? null,
                            'ethOnlineState'          => $p['ethOnlineState'] ?? null,
                        ];
                    }, $ports);
                }

                break; // only target ONU
            }
        }

        if (empty($onu_data) && isset($onuindex)) {
            $singleSnRaw = @snmp2_get($host,$commRead,
                ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.$theindex.$onuindex", $timeoutUs,$retries);
            if ($singleSnRaw !== false) {
                $sn    = normalizeSnmp($singleSnRaw);
                $rawsn = snToRawSN($sn);

                $ont_description = clearSNMPResult(@snmp2_get($host,$commRead,
                    ".1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2.$theindex.$onuindex", $timeoutUs,$retries));
                $ont_type = clearSNMPResult(@snmp2_get($host,$commRead,
                    ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.15.$theindex.$onuindex", $timeoutUs,$retries));

                $rxOntSignal_dbm = null;
                $rxOltSignal_dbm = null;

                $rxOntRaw = clearSNMPResult(@snmp2_get($host,$commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$onuindex.1", $timeoutUs,$retries));
                if (is_numeric($rxOntRaw)) {
                    $v = (int)$rxOntRaw; if ($v >= 32768 && $v <= 65535) $v -= 65536;
                    $rxOntSignal_dbm = round(($v * 0.002) - 30.0, 2);
                }

                $rxOltRaw = clearSNMPResult(@snmp2_get($host,$commRead,
                    "1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2.$theindex.$onuindex", $timeoutUs,$retries));
                if (is_numeric($rxOltRaw)) {
                    $hund = 10000 - intval(((int)$rxOltRaw)/10);
                    $rxOltSignal_dbm = round($hund / 100, 2);
                    if ($rxOltSignal_dbm > 10 || $rxOltSignal_dbm < -60) $rxOltSignal_dbm = null;
                }

                $ont_temperature = $getPortTempC($theindex);

                $OntOpticalDdmVoltage = null;
                $voltRaw = clearSNMPResult(@snmp2_get(
                    $host, $commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$theindex.$onuindex.1",
                    $timeoutUs, $retries
                ));
                if (is_numeric($voltRaw)) {
                    $vr = (int)$voltRaw;
                    if ($vr > 0 && $vr != 2147483647) $OntOpticalDdmVoltage = round($vr / 1000, 2);
                }

                $macAddresses = $this->getZteMacCount($theindex, $onuindex);

                $ont_logs = [];
                $ontRegisterInfoUpTime = @snmp2_real_walk(
                    $host,
                    $commRead,
                    "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.15.$theindex.$onuindex",
                    $timeoutUs, $retries
                );
                if ($ontRegisterInfoUpTime !== false) {
                    foreach ($ontRegisterInfoUpTime as $lkey => $lval) {
                        $log_index = arrayLastElement($lkey);
                        if ($lval == "\"\"" || $log_index === null || $log_index === '') continue;

                        $downtimeRaw = @snmp2_get($host,$commRead,
                            "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.13.$theindex.$onuindex.$log_index", $timeoutUs,$retries);
                        $downtime = $decodeDateAndTime($downtimeRaw);
                        if ($downtime === "") {
                            $downtimeRaw = @snmp2_get($host,$commRead,
                                "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.16.$theindex.$onuindex.$log_index", $timeoutUs,$retries);
                            $downtime = $decodeDateAndTime($downtimeRaw);
                        }

                        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
                        $downcauseNum = @snmp2_get($host,$commRead,
                            "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.14.$theindex.$onuindex.$log_index", $timeoutUs,$retries);
                        if ($downcauseNum === false || $downcauseNum === "" || $downcauseNum === "\"\"") {
                            $downcauseNum = @snmp2_get($host,$commRead,
                                "1.3.6.1.4.1.3902.1082.500.20.2.9.2.1.17.$theindex.$onuindex.$log_index", $timeoutUs,$retries);
                        }
                        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
                        $downcauseText = $mapDowncause($downcauseNum);

                        $uptimeMarker = clearSNMPResult($lval);
                        if ($isZeroBlob($uptimeMarker)) $uptimeMarker = "";

                        if ($uptimeMarker === "" && $downtime === "" && $downcauseText === "Online") {
                            continue;
                        }

                        $ont_logs[] = [
                            'log_index' => (string)$log_index,
                            'uptime'    => $uptimeMarker,
                            'downtime'  => $downtime,
                            'downcause' => $downcauseText,
                        ];
                    }
                }

                $ports = $this->getZteEthernetPorts($theindex, $onuindex);
                $onu_data[] = [
                    'interfaceindex' => $theindex,
                    'onuindex' => (string)$onuindex,
                    'sn' => (string)$sn,
                    'rawsn' => (string)$rawsn,
                    'ont_description' => $ont_description,
                    'ont_type' => $ont_type,
                    'ont_profile' => '-',
                    'ethernetports' => $ports,
                    'ipConfigInfo' => null,
                    'ont_temperature' => $ont_temperature,
                    'ont_distance' => null,
                    'rxontsignal' => $rxOntSignal_dbm,
                    'rxoltsignal' => $rxOltSignal_dbm,
                    'macAddresses' => $macAddresses,
                    'OntOpticalDdmVoltage' => $OntOpticalDdmVoltage ?? 0,
                    'uptime' => '0h 0m 0s',
                    'outage_score' => '99%',
                    'cpu_usage' => '1%',
                    'throu' => '1%',
                    'memory_usage' => '1%',
                    'throughput_rx' => '1.66 kbps',
                    'throughput_tx' => '2.66 kbps',
                    'experience' => '100%',
                ];

                if (!empty($ports)) {
                    $ethernetportsTop = array_map(function ($p) {
                        return [
                            'index'    => (string)($p['index'] ?? ''),
                            'vlan_id'  => (string)($p['vlan_id'] ?? ''),
                            'status'   => (string)($p['status'] ?? ''),
                            'mode'     => $p['mode'] ?? null,
                            'allowedVlans' => $p['allowedVlans'] ?? null,
                            'ethernetNegotiationMode' => $p['ethernetNegotiationMode'] ?? null,
                            'ethPortType'             => $p['ethPortType'] ?? null,
                            'ethSpeed'                => $p['ethSpeed'] ?? null,
                            'ethOnlineState'          => $p['ethOnlineState'] ?? null,
                        ];
                    }, $ports);
                }
            }
        }

        $ponuptime = $clean(@snmp2_get($host, $commRead, "1.3.6.1.2.1.2.2.1.9.".$theindex, $timeoutUs, $retries));
        $ponuptime = $readableSeconds((int)$ponuptime);

        $data[] = [
            "description" => $description,
            "type" => $type,
            'olt_uptime' => $olt_uptime,
            "index" => $theindex,
            "shelf_no" => $shelf_no,
            "board" => $board,
            "port" => $port,
            "ponuptime" => $ponuptime,
            "rangemin" => $rangemin ?? 0,
            "rangemax" => $rangemax ?? 20,
            "adminstatus" => $adminstatus ?? "1",
            "status" => $ponstatus ?? "1",
            "txpower" => $txpower,
            "onu_qty_in_interface" => $onu_qty_in_interface ?? null,
            "ont_registered_in_interface" => $onu_data ?: null,
            "ont_logs" => $ont_logs ?? [],
            "ethernetports" => $ethernetportsTop,
            "updated_at" => (string)now()
        ];

        return $data;
    }

    /**
    * ZTE variant i checkNewOnu – kthen të njëjtin format si Huawei.
    */
    protected function checkNewOnuZte()
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // Host + community + timeout njësoj si Huawei
        $host = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));

        // Mund të përdorim readCommunity si Huawei
        $commRead  = $this->olt->snmp_readonly_community;

        $timeout   = $this->snmptimeout ?? 800000;
        $retries   = $this->retry ?? 1;

        $data = [];

        // Info bazë për OLT
        $olt_ip    = $this->model->olt_ip;
        $olt_model = $this->model->model;
        $olt_name  = $this->model->name;

        try {
            /**
            * Walk mbi ifName (standard MIB) për të marrë emrin e portave:
            * 1.3.6.1.2.1.31.1.1.1.1.<ifIndex>  -> "GPON 0/1/0", "GPON 0/1/1", ...
            *
            * Pastaj filtrojmë vetëm ato që janë GPON (ose EPON nëse do më vonë).
            */
            $result = snmp2_real_walk(
                $host,
                $commRead,
                "1.3.6.1.2.1.31.1.1.1.1", // ifName
                $timeout,
                $retries
            );
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        if ($result === false) {
            return [];
        }

        // Pastrim i përgjigjeve SNMP (heq "STRING:", quotes, etj.)
        $result = clearSNMPResult($result);

        foreach ($result as $key => $ifNameRaw) {
            // index-i i interface-it (ifIndex)
            $theindex = $this->arrayLastElement($key);

            $ifName = clearSNMPResult($ifNameRaw);
            if ($ifName === null || $ifName === '') {
                continue;
            }

            // p.sh. "GPON 0/1/0" -> type = "GPON"
            $type = Str::before($ifName, " ");

            // Filtro vetëm PON porta (GPON); nëse do edhe EPON, shto në regex.
            if (!preg_match('/^(gpon)/i', $type)) {
                continue;
            }

            $description = $ifName;

            // ifAlias (mund të jetë bosh)
            $alias = @snmp2_get(
                $host,
                $commRead,
                "1.3.6.1.2.1.31.1.1.1.18.$theindex", // ifAlias
                $timeout,
                $retries
            );
            $alias = clearSNMPResult($alias);

            // Numri i ONUs në këtë PON – ke helper getZteOnuCount()
            $onu_qty_in_interface = $this->getZteOnuCount($theindex);
            if ($onu_qty_in_interface === null || $onu_qty_in_interface === false) {
                $onu_qty_in_interface = 0;
            }

            $onu_data = null;

            // Nëse ka ONUs, lexojmë SN për secilën (njësoj si Huawei)
            if ((int)$onu_qty_in_interface > 0) {
                $onu_data = [];
                /**
                * Për indeksim:
                * - shumë ZTE fillojnë ONU index nga 1
                * - nëse te ti fillon nga 0, lirisht ktheje në for ($i = 0; $i <= $onu_qty_in_interface; $i++)
                */
                for ($i = 1; $i <= (int)$onu_qty_in_interface; $i++) {
                    $snmp_sn = @snmp2_get(
                        $host,
                        $commRead,
                        "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.$theindex.$i", // SN OID nga readOnuSnmp()
                        $timeout,
                        $retries
                    );

                    if ($snmp_sn === false || $snmp_sn === null || $snmp_sn === "\"\"") {
                        continue;
                    }

                    $onuindex = $i;
                    $sn    = (string) normalizeSnmp($snmp_sn);
                    $rawsn = snToRawSN($sn);

                    // Pastrim i ONUs të vjetra në të njëjtin index (njësoj si Huawei)
                    $others = model('internet/onu')
                        ->caseInsensitive()
                        ->where('sn', '!=', $sn)
                        ->where('interfaceindex', $theindex)
                        ->where('onuindex', $onuindex)
                        ->where('olt.value', $this->model->id)
                        ->get();

                    foreach ($others as $item) {
                        $item->fill(['onuindex' => null])->saveRelations();
                        if (empty($item->customer)) {
                            $item->delete();
                        }
                    }

                    // Dispatch importOnu – njësoj si Huawei
                    Action::dispatch('ManageOlt', [
                        'model' => $this->model->id,
                        'data'  => [
                            'interfaceindex' => $theindex,
                            'onuindex'       => $onuindex,
                        ],
                        'action' => 'importOnu',
                    ]);

                    $onu_data[] = [
                        'interfaceindex' => $theindex,
                        'onuindex'       => $onuindex,
                        'sn'             => (string)$sn,
                        'rawsn'          => (string)$rawsn,
                    ];
                }

                if (empty($onu_data)) {
                    $onu_data = null;
                }
            }

            // Llogaritje e shelf/board/port – e njëjta formulë si Huawei + readOnuSnmp()
            $shelf_no = ( $theindex & bindec('00000001111110000000000000000000') ) >> 19;
            $board    = ( $theindex & bindec('00000000000001111110000000000000') ) >> 13;
            $port     = ( $theindex & bindec('00000000000000000001111100000000') ) >> 8;

            $data[] = [
                "olt_name"                    => $olt_name,
                "olt_model"                   => $olt_model,
                "olt_ip"                      => $olt_ip,
                "description"                 => $description,               // p.sh. "GPON 0/1/0"
                "alias"                       => $alias ?: "",
                "type"                        => $type,                      // "GPON"
                "index"                       => (string)$theindex,
                "shelf_no"                    => $shelf_no,
                "board"                       => $board,
                "port"                        => $port,
                "onu_qty_in_interface"        => (string)$onu_qty_in_interface,
                "ont_registered_in_interface" => $onu_data,                  // null ose array si te Huawei
                "updated_at"                  => (string)now(),
            ];
        }

        return $data;
    }

    private function getZteEthernetPorts(int $ifIndex, int $onuIndex, array $unis = [], array $bridgePortByUni = []): array
    {
        // === OIDs (UNI/VLAN) ===
        $base = '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1'; // UNI table
        $leaf = [
            'neg'  => $base . '.6',
            'oper' => $base . '.2',
            'type' => $base . '.4',
            'link' => $base . '.8',
        ];

        $oidAdminState  = '1.3.6.1.4.1.3902.1082.500.20.2.3.2.1.5';
        $oidOperState   = '1.3.6.1.4.1.3902.1082.500.20.2.3.2.1.6';
        $oidSpeedStatus = '1.3.6.1.4.1.3902.1082.500.20.2.3.2.1.7';
        $oidVlanMode    = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.3';
        $oidPvid        = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.4';
        $oidPermitList  = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.6'; // opsionale
        $DOT1Q_EGRESS   = '1.3.6.1.2.1.17.7.1.4.2.1.4';

        $comm = $this->readCommunity ?? $this->writeCommunity;
        $snmpHost = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // helpers
        $clean = static function ($v) {
            if ($v === false || $v === null || $v === '') return null;
            if (is_string($v)) {
                $v = preg_replace('/^\s*(?:INTEGER|Gauge32|Counter(?:32|64)?|STRING|OCTET STRING|IpAddress|Timeticks):\s*/i', '', $v);
                $v = trim($v, "\" \t\r\n");
            }
            return $v;
        };
        $get = function (string $oid) use ($snmpHost, $comm, $clean) {
            $v = @snmp2_get($snmpHost, $comm, $oid, 800000, 1);
            return $clean($v);
        };
        $walk = function (string $oidPrefix, int $toutUs = 2000000, int $ret = 1) use ($snmpHost, $comm) {
            $rows = @snmp2_real_walk($snmpHost, $comm, $oidPrefix, $toutUs, $ret);
            return $rows !== false ? $rows : [];
        };
        $arrLast = static function (string $key) { $p = explode('.', $key); return (int)end($p); };
        $normUni = static function (int $raw): int {
            if ($raw <= 65535) return $raw;
            $phys = $raw % 16777216;
            return $phys > 0 ? $phys : ($raw & 0xFF);
        };
        $fmtNeg = static function ($v) {
            $m=['1'=>'half(1)','2'=>'full(2)','3'=>'autoneg(3)','4'=>'autohalf(4)','5'=>'autofull(5)'];
            return $m[(string)$v]??'';
        };
        $fmtType = static function ($v) {
            $m=['24'=>'FE','34'=>'GE','47'=>'ETH','50'=>'IPHOST','48'=>'GE'];
            return $m[(string)$v]??'';
        };
        $fmtLink = static function ($v) {
            $m=['1'=>'LinkUp','2'=>'LinkDown','-1'=>'Invalid','65535'=>'NotPresent'];
            return $m[(string)$v]??'';
        };
        $fmtSpeedHuawei = static function ($s) {
            $s = (string)$s;
            return match ($s) {
                '1' => 'autoneg(4)',
                '2','3' => 'speed10M(1)',
                '4','5' => 'speed100M(2)',
                '6' => 'speed1000M(3)',
                '7' => 'speed10000M(8)',
                '65535' => '',
                default => '',
            };
        };
        $fmtModeWord = static function ($v) {
            $m=['1'=>'access','2'=>'trunk','3'=>'hybrid','4'=>'transparent','5'=>'none'];
            return $m[(string)$v]??'';
        };
        $fmtModeVerbose = static function ($v) {
            $m=['1'=>'access(1)','2'=>'trunk(2)','3'=>'hybrid(3)','4'=>'transparent(4)','5'=>'none(5)'];
            return $m[(string)$v]??'';
        };
        $normVlan = static function ($v) {
            if ($v === null || $v === '') return '';
            $n=(int)$v; return ($n>=1 && $n<=4094) ? (string)$n : '';
        };
        $expandVlanCsv = static function (?string $csv): array {
            if ($csv === null || $csv === '') return [];
            $csv = str_replace(' ', '', $csv);
            $out = [];
            foreach (explode(',', $csv) as $tok) {
                if ($tok === '') continue;
                if (strpos($tok, '-') !== false) {
                    [$a,$b] = array_map('intval', explode('-', $tok, 2));
                    if ($a>0 && $b>0 && $a<=4094 && $b<=4094) {
                        if ($a <= $b) { for ($i=$a;$i<=$b;$i++) $out[]=$i; }
                        else          { for ($i=$b;$i<=$a;$i++) $out[]=$i; }
                    }
                } else {
                    $v = (int)$tok;
                    if ($v>=1 && $v<=4094) $out[] = $v;
                }
            }
            $out = array_values(array_unique($out));
            sort($out, SORT_NUMERIC);
            return array_map('strval', $out);
        };

        // ---- Grumbullo tabelat me një raund për ONU ----
        $speedBy = $operRmBy = $typeBy = $pvidBy = $modeBy = $adminBy = [];

        foreach ($walk("$oidSpeedStatus.$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = (string)$clean($val);
            if ($v !== '' && $v !== '65535' && !isset($speedBy[$u])) $speedBy[$u] = $v;
        }
        foreach ($walk("$oidAdminState.$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = (string)$clean($val);
            if ($v !== '' && !isset($adminBy[$u])) $adminBy[$u] = $v;
        }
        foreach ($walk("$oidOperState.$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = (string)$clean($val);
            if ($v !== '' && !isset($operRmBy[$u])) $operRmBy[$u] = $v;
        }
        foreach ($walk($leaf['type'].".$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = (string)$clean($val);
            if ($v !== '' && !isset($typeBy[$u])) $typeBy[$u] = $v;
        }
        foreach ($walk("$oidPvid.$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = $normVlan($clean($val));
            if ($v !== '' && !isset($pvidBy[$u])) $pvidBy[$u] = $v;
        }
        foreach ($walk("$oidVlanMode.$ifIndex.$onuIndex") as $oid=>$val) {
            $u = $normUni($arrLast($oid)); $v = (string)$clean($val);
            if ($v !== '' && !isset($modeBy[$u])) $modeBy[$u] = $v;
        }

        // Kandidatë UNI 1..64
        $cand = [];
        foreach ([$speedBy,$operRmBy,$typeBy,$pvidBy,$modeBy,$adminBy] as $m) foreach (array_keys($m) as $u) $cand[$u]=true;
        foreach ($unis as $u) $cand[(int)$u]=true;
        $indices = array_values(array_filter(array_keys($cand), fn($u)=>$u>=1 && $u<=64));
        sort($indices, SORT_NUMERIC);

        // A ka GE?
        $onuHasGe = false;
        foreach ($typeBy as $tv) if ($tv !== '' && $fmtType($tv)==='GE') { $onuHasGe=true; break; }
        $deriveTypeFromSpeed = static function (?string $speedRaw, bool $onuHasGe) {
            if ($onuHasGe) return 'GE';
            return match ((string)$speedRaw) {
                '6','7' => 'GE',
                '4','5' => 'FE',
                '2','3','1' => 'ETH',
                default => '',
            };
        };

        // Q-BRIDGE e lexojmë vetëm nëse kemi bridgePortByUni (përndryshe do të përdorim permit-list)
        $qbridgeEgress = $bridgePortByUni ? $walk($DOT1Q_EGRESS, 2500000, 1) : [];

        $bitmapHasPort = static function (?string $octets, int $bridgePort): bool {
            if ($octets === null || $octets === '' || $octets === '""') return false;
            $t = trim($octets, "\"");
            if (stripos($t, 'Hex-STRING:') !== false) {
                $hex = preg_replace('/\s+/', '', str_ireplace('Hex-STRING:', '', $t));
                $bytes = @hex2bin($hex);
            } else {
                $bytes = $t;
                if (preg_match('/^([0-9A-Fa-f]{2}\s*)+$/', $t)) $bytes = @hex2bin(preg_replace('/\s+/', '', $t));
            }
            if ($bytes === false || $bytes === null) return false;
            $p = $bridgePort - 1;
            $byteIndex = intdiv($p, 8);
            $bitIndex  = 7 - ($p % 8);
            $b = ord($bytes[$byteIndex] ?? "\x00");
            return (($b >> $bitIndex) & 0x01) === 1;
        };

        $rows = [];
        foreach ($indices as $uni) {
            $neg  = $get("{$leaf['neg']}.{$ifIndex}.{$onuIndex}.{$uni}");
            $oper = $get("{$leaf['oper']}.{$ifIndex}.{$onuIndex}.{$uni}");
            $type = $typeBy[$uni] ?? $get("{$leaf['type']}.{$ifIndex}.{$onuIndex}.{$uni}");
            $link = $get("{$leaf['link']}.{$ifIndex}.{$onuIndex}.{$uni}");

            $speedS = $speedBy[$uni] ?? $get("{$oidSpeedStatus}.{$ifIndex}.{$onuIndex}.{$uni}");
            $rmOper = $operRmBy[$uni] ?? $get("{$oidOperState}.{$ifIndex}.{$onuIndex}.{$uni}");
            $adminRaw = $adminBy[$uni] ?? $get("{$oidAdminState}.{$ifIndex}.{$onuIndex}.{$uni}");

            $pvidRaw = $pvidBy[$uni] ?? $get("{$oidPvid}.{$ifIndex}.{$onuIndex}.{$uni}");
            $modeRaw = $modeBy[$uni] ?? $get("{$oidVlanMode}.{$ifIndex}.{$onuIndex}.{$uni}");
            $modeWord = $modeRaw !== null && $modeRaw !== '' ? $fmtModeWord($modeRaw) : '';

            // Skip UNI fantom
            $eq65535 = static fn($x)=> $x !== null && (string)$x === '65535';
            $ghost65535 = $eq65535($speedS) || $eq65535($rmOper) || $eq65535($oper) || $eq65535($link);
            $modeNone   = ($modeRaw === null || $modeRaw === '' || (string)$modeRaw === '5');
            $noSolid    = (($type===null || $type==='') && ($neg===null || $neg==='') && ($link===null || $link===''));
            if ($ghost65535 && $modeNone && $noSolid) continue;

            $finalType = ($type!==null && $type!=='') ? $fmtType($type) : $deriveTypeFromSpeed($speedS, $onuHasGe);
            $finalNeg  = ($neg !==null && $neg!=='') ? $fmtNeg($neg)
                        : ((string)$speedS==='1' ? 'autoneg(4)'
                        : (((string)$speedS==='6' || (string)$speedS==='7') ? 'autofull(5)'
                        : (($speedS===null||$speedS==='') ? '' : 'full(2)')));

            $linkFmt = function ($val) use ($fmtLink) {
                if ($val === null || $val === '') return '';
                if ((string)$val === '4') {
                    return 'LinkDown';
                }
                return $fmtLink($val);
            };
            $finalLink = '';
            if ($rmOper !== null && $rmOper !== '') {
                $finalLink = $linkFmt($rmOper);
            }
            if ($finalLink === '' && $link !== null && $link !== '') {
                $finalLink = $linkFmt($link);
            }
            if ($finalLink === '' && $oper !== null && $oper !== '') {
                $finalLink = $linkFmt($oper);
            }

            $pvid = $normVlan($pvidRaw);

            // Allowed VLANs si array
            $allowedVlansArr = null;
            if ($modeWord && $modeWord !== 'access') {
                $vlans = [];
                if (isset($bridgePortByUni[$uni]) && ($bp = (int)$bridgePortByUni[$uni]) > 0 && $qbridgeEgress) {
                    foreach ($qbridgeEgress as $k => $oct) {
                        $vid = (int)$arrLast($k);
                        if ($vid < 1 || $vid > 4094) continue;
                        if ($bitmapHasPort($oct, $bp)) $vlans[] = $vid;
                    }
                }
                if ($vlans) {
                    sort($vlans, SORT_NUMERIC);
                    $allowedVlansArr = array_map('strval', array_values(array_unique($vlans)));
                } else {
                    $permitCsv = $get("$oidPermitList.$ifIndex.$onuIndex.$uni");
                    if ($permitCsv !== null && $permitCsv !== '') {
                        $permitCsv = str_replace(' ', '', trim($permitCsv, "\""));
                        if (preg_match('/^[0-9,\-]+$/', $permitCsv)) {
                            $allowedVlansArr = $expandVlanCsv($permitCsv);
                        }
                    }
                }
                if ($allowedVlansArr === null || $allowedVlansArr === []) {
                    $allowedVlansArr = ($pvid !== '' ? [ (string)$pvid ] : []);
                }
            } else {
                $allowedVlansArr = null;
            }

            // ---- Label & text për customer_references ----
            $modeLabel   = 'Mode:';
            $modeVlansCsv = '';
            if ($modeWord === 'trunk' || $modeWord === 'hybrid') {
                $modeLabel = 'Trunk VLANs:';
                $modeVlansCsv = $allowedVlansArr ? implode(',', $allowedVlansArr) : ($pvid !== '' ? $pvid : '');
            } elseif ($modeWord === 'access') {
                $modeLabel = 'Access VLAN:';
                $modeVlansCsv = $pvid;
            } else {
                // LAN / none
                $modeLabel = 'LAN';
                $modeVlansCsv = ($pvid !== '' ? $pvid : '-');
            }

            // *** KY ËSHTË FIX-i: VLAN-i që kthehet në 'vlan_id' ***
            $displayVlan = $pvid;
            if (($modeWord === 'trunk' || $modeWord === 'hybrid') && !empty($allowedVlansArr)) {
                // nëse PVID është 0/"" ose 1 (default), por allowedVlans kanë vlere tjetër (p.sh. 20),
                // atëherë për UI shfaq VLAN-in e parë real nga allowedVlans.
                if ($displayVlan === '' || $displayVlan === '1') {
                    if (!in_array('1', $allowedVlansArr, true)) {
                        $displayVlan = $allowedVlansArr[0];
                    }
                }
            }
            // *** FUND FIX-it ***

            $adminStateRaw = ($adminRaw !== null && $adminRaw !== '') ? (string)$adminRaw : null;
            $statusValue = $adminStateRaw !== null ? (string)$adminStateRaw : '';

            $row = [
                'index'                   => (string)$uni,
                'vlan_id'                 => $displayVlan,          // <-- përdor displayVlan
                'status'                  => $statusValue,
                'ethernetNegotiationMode' => $finalNeg,
                'ethPortType'             => $finalType,
                'ethSpeed'                => $fmtSpeedHuawei($speedS),
                'ethOnlineState'          => $finalLink,
                'mode'                    => $modeWord ?: null,
                'allowedVlans'            => $allowedVlansArr,
                'customer_references'     => [[
                    'key'   => 'mode',
                    'label' => $modeLabel,
                    'value' => $modeVlansCsv,
                    'text'  => $modeLabel . $modeVlansCsv,
                ]],
            ];
            if ($modeRaw !== null && $modeRaw!=='') {
                $row['vlanPortMode'] = $fmtModeVerbose($modeRaw);
            }
            $rows[] = $row;
        }

        usort($rows, fn($a,$b)=>(int)$a['index'] <=> (int)$b['index']);
        return $rows;
    }

    private function getZteIpConfigInfo(int $ifIndex, int $onuIndex): array
    {
    // VENDOSI leaf-ët që i gjete (placeholder janë këtu)
    $m = $this->mibs + [
        'ip.base'   => '1.3.6.1.4.1.3902.1082.500.3',

        // zëvendëso <Lx> me LEAF numrat realë:
        'ip.addr'   => '1.3.6.1.4.1.3902.1082.500.3.<L_ip>',     // IpAddress/STRING
        'ip.mask'   => '1.3.6.1.4.1.3902.1082.500.3.<L_mask>',   // Subnet mask
        'ip.gw'     => '1.3.6.1.4.1.3902.1082.500.3.<L_gw>',     // Default gateway
        'ip.dns'    => '1.3.6.1.4.1.3902.1082.500.3.<L_dns>',    // DNS listë apo një nga1
        'ip.name'   => '1.3.6.1.4.1.3902.1082.500.3.<L_name>',   // p.sh. "IP_WAN"
        'ip.mode'   => '1.3.6.1.4.1.3902.1082.500.3.<L_mode>',   // enum ose 1/2
        'ip.conn'   => '1.3.6.1.4.1.3902.1082.500.3.<L_conn>',   // "Connected"/"Down"
        'ip.mac'    => '1.3.6.1.4.1.3902.1082.500.3.<L_mac>',    // OCTET STRING mac
        'ip.mtu'    => '1.3.6.1.4.1.3902.1082.500.3.<L_mtu>',    // integer
        'ip.vlan'   => '1.3.6.1.4.1.3902.1082.500.3.<L_vlan>',   // vlan id e profilit IP
    ];

    // ndihmëse: lexon .<base>.<ifIndex>.<onuIndex> dhe merr map[ipIndex] = vlerë
    $walkToMap = function (?string $base) use ($ifIndex, $onuIndex): array {
        if (empty($base)) return [];
        $map = [];
        $readCommunity = $this->olt->snmp_readonly_community;
        $walk = @snmp2_real_walk($this->host, $readCommunity, "{$base}.{$ifIndex}.{$onuIndex}", 10000000, 2);
        if ($walk !== false) {
            foreach ($walk as $k => $v) {
                // ipIndex është indeksi i fundit
                $parts = explode('.', rtrim($k, '.'));
                $idx = $parts ? end($parts) : null;
                if ($idx === null || $idx === '') continue;

                if (is_string($v)) {
                    $v = preg_replace('/^\s*(?:INTEGER|Gauge32|Counter(?:32|64)?|STRING|OCTET STRING|IpAddress|Timeticks):\s*/i', '', $v);
                    $v = trim($v, "\" \t\r\n");
                }
                $map[(string)$idx] = $v;
            }
        }
        return $map;
    };

    $addr = $walkToMap($m['ip.addr']);
    $mask = $walkToMap($m['ip.mask']);
    $gw   = $walkToMap($m['ip.gw']);
    $dns  = $walkToMap($m['ip.dns']);
    $name = $walkToMap($m['ip.name']);
    $mode = $walkToMap($m['ip.mode']);
    $conn = $walkToMap($m['ip.conn']);
    $mac  = $walkToMap($m['ip.mac']);
    $mtu  = $walkToMap($m['ip.mtu']);
    $vlan = $walkToMap($m['ip.vlan']);

    $all = array_values(array_unique(array_merge(
        array_keys($addr), array_keys($mask), array_keys($gw), array_keys($dns),
        array_keys($name), array_keys($mode), array_keys($conn), array_keys($mac),
        array_keys($mtu), array_keys($vlan)
    )));
    sort($all, SORT_NUMERIC);
    if (empty($all)) return [];

    // formatues të lehtë (dns e kthen me presje, mac e lë siç vjen)
    $normDns = static function (?string $s): string {
        if ($s === null) return '';
        $s = trim($s);
        // disa ZTE e japin DNS në lista me hapësira; i kthejmë në presje
        $s = preg_replace('/\s+/', ',', $s);
        return $s;
    };

    $rows = [];
    foreach ($all as $ix) {
        $rows[] = [
            'ipIndex'           => (string)$ix,
            'ipConfigMode'      => $mode[$ix] ?? '1',
            'ipAddress'         => $addr[$ix] ?? '0.0.0.0',
            'name'              => $name[$ix] ?? 'IP_WAN',
            'connection_Status' => $conn[$ix] ?? 'Connected',
            'uptime'            => '0h 0m 0s',
            'nat_enabled'       => false,
            'vlan_id'           => $vlan[$ix] ?? '1',
            'subnet_mask'       => $mask[$ix] ?? '255.255.255.0',
            'default_gateway'   => $gw[$ix]   ?? '0.0.0.0',
            'dns_servers'       => $normDns($dns[$ix] ?? '1.1.1.1,8.8.8.8'),
            'mac_address'       => $mac[$ix]  ?? '00:00:00:00:00:00',
            'max_mtu'           => $mtu[$ix]  ?? '1500',
            'ipv6Address'       => '0.0.0.0',
        ];
    }
    return $rows;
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
        // Resolve indices
        $onuindex     = $onu->onuindex ?? null;
        $interfaceindex = $onu->interfaceindex ?? null;

        if (!isset($onuindex) || !isset($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        }

        // ZTE GPON MIB: zxAnGponRmOnuReboot
        // OID format: ...10.1.1.<ifIndex>.<onuIndex> = INTEGER: 1 (reboot)
        $oidReboot = "1.3.6.1.4.1.3902.1082.500.20.2.1.10.1.1.$interfaceindex.$onuindex";

        try {
            // fire-and-forget set; ZTE expects an INTEGER with value 1
            $ok = @snmp2_set($this->host, $this->writeCommunity, $oidReboot, "i", 1);
            if ($ok === false) {
                // Optional: fetch last error if your SNMP lib exposes it
                abort(422, "Could not reboot the ONU (SET failed on ZTE OID)!");
            }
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
            $interfaceName = clearSNMPResult(snmp2_set($this->host, $this->writeCommunity, "1.3.6.1.4.1.3902.1082.500.20.2.1.10.1.4.$interfaceindex.$onuindex", "i", 1));
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
    * Accepts "1/6/12" or "gpon-olt_1/6/12" and returns [frame, slot, port].
    */
    private function parseFrameSlotPort(string $name): ?array
    {
        $name = trim((string)$name);
        if ($name === '') return null;

        // Accept: "gpon_1/6/10", "gpon-olt_1/6/10", "1/6/10"
        if (preg_match('~(?:^|[_-])(?:gpon(?:-olt)?)?[_-]?(\d+)\s*/\s*(\d+)\s*/\s*(\d+)~i', $name, $m)
        || preg_match('~^(\d+)\s*/\s*(\d+)\s*/\s*(\d+)$~', $name, $m)) {
            $f = (int)$m[1]; $s = (int)$m[2]; $p = (int)$m[3];
            if ($f && $s && $p) return [$f, $s, $p];
        }
        return null;
    }

    private function resolveFspFromInterfaceIndex(string $interfaceIndex): array
    {
        // 1) Best case: already in a parseable string form like "gpon_1/6/10" or "1/6/10"
        if ($fsp = $this->parseFrameSlotPort($interfaceIndex)) {
            return $fsp; // [frame, slot, port]
        }

        $raw = trim((string)$interfaceIndex);

        // 2) Numeric ifIndex -> first try ZTE packed format, else fall back to IF-MIB lookup
        if (ctype_digit($raw)) {
            $ifIndex = (int)$raw;

            if ($fsp = $this->decodePackedFspFromIfIndex($ifIndex)) {
                return $fsp;
            }

            // use READ community if available, else write community
            $comm = $this->readCommunity ?? $this->writeCommunity;
            $s = new \SNMP(\SNMP::VERSION_2C, $this->host, $comm);
            $s->exceptions_enabled = \SNMP::ERRNO_ANY;
            snmp_set_quick_print(true);
            snmp_set_valueretrieval(\SNMP_VALUE_PLAIN);

            $ifName = '';
            try {
                // IF-MIB::ifName.<ifIndex>
                $ifName = (string)$s->get('.1.3.6.1.2.1.31.1.1.1.1.' . $ifIndex);
            } catch (\Throwable $e) {
                // ignore; we'll try ifDescr next
            }

            if ($ifName === '' || $ifName === '""') {
                try {
                    // IF-MIB::ifDescr.<ifIndex>
                    $ifName = (string)$s->get('.1.3.6.1.2.1.2.2.1.2.' . $ifIndex);
                } catch (\Throwable $e) {
                    // ignore; we'll try vendor map next
                }
            }

            $s->close();

            if ($ifName !== '' && $ifName !== '""') {
                if ($fsp = $this->parseFrameSlotPort($ifName)) {
                    return $fsp;
                }
            }

            // 3) Optional vendor mapping: if you have a table keyed by F.S.P whose value is the ifIndex,
            //    set $this->mibs['ponIfIndexByFsp'] to that base OID and we will derive F/S/P from the instance tail.
            if (!empty($this->mibs['ponIfIndexByFsp'])) {
                $s2 = new \SNMP(\SNMP::VERSION_2C, $this->host, $comm);
                $s2->exceptions_enabled = \SNMP::ERRNO_ANY;
                snmp_set_quick_print(true);
                snmp_set_valueretrieval(\SNMP_VALUE_PLAIN);

                try {
                    $map = $s2->walk($this->mibs['ponIfIndexByFsp']); // returns [ "<oid>.<f>.<s>.<p>" => "<ifIndex>" ]
                    foreach ($map as $inst => $val) {
                        if ((int)$val === $ifIndex && preg_match('~(\d+)\.(\d+)\.(\d+)$~', $inst, $m)) {
                            $s2->close();
                            return [(int)$m[1], (int)$m[2], (int)$m[3]];
                        }
                    }
                } catch (\Throwable $e) {
                    // ignore; we'll fall through to error
                }
                $s2->close();
            }
        }

        // 4) Give a clear error if we still can't resolve
        throw new \RuntimeException(
            "Cannot resolve Frame/Slot/Port from interfaceindex='{$interfaceIndex}'. " .
            "Either pass values like 'gpon_1/6/10' or '1/6/10', or ensure IF-MIB ifName/ifDescr contains a " .
            "parseable name (e.g. 'gpon-olt_1/6/10'), or set \$this->mibs['ponIfIndexByFsp'] to a vendor map."
        );
    }

    /**
    * ZTE packs GPON Frame/Slot/Port as 0xFFSSPP??.
    * Example: 0x11 0x01 0x06 0x0a => frame=0x11, slot=0x01, port=0x06.
    */
    private function decodePackedFspFromIfIndex(int $ifIndex): ?array
    {
        $byte1 = ($ifIndex >> 24) & 0xFF; // high byte (sometimes subrack info)
        $byte2 = ($ifIndex >> 16) & 0xFF; // frame in most ZTE deployments
        $byte3 = ($ifIndex >> 8)  & 0xFF; // slot / board
        $byte4 = $ifIndex & 0xFF;         // port

        // Preferred mapping observed on ZTE C3x/C6x series
        if ($byte2 > 0 && $byte3 > 0 && $byte4 > 0) {
            return [$byte2, $byte3, $byte4];
        }

        // Fallback to legacy packing (slot/port sitting in byte3/byte2 respectively)
        $slot = ($ifIndex >> 16) & 0xFF;
        $port = ($ifIndex >> 8) & 0xFF;
        if ($slot === 0 || $port === 0) {
            return null;
        }

        $frameByte = $byte1;
        if ($frameByte === 0) {
            $frame = ($ifIndex & bindec('00000001111110000000000000000000')) >> 19;
        } else {
            $hi = ($frameByte & 0xF0) >> 4;
            $lo = $frameByte & 0x0F;
            if ($hi < 10 && $lo < 10) {
                $frame = $hi * 10 + $lo;
            } else {
                $frame = $frameByte;
            }
        }

        return [$frame, $slot, $port];
    }

    /**
    * Calls /api/storage/Telnet/zte_provision.php to confirm/provision the ONU.
    * Supports auto ONT-ID allocation and returns the assigned ONT-ID.
    */
/* 	private function runZteAddOnuScript(AppModel $olt, AppModel $onu, int $ontId, string $ontType, string $serial): array
    {
        $host       = (string)($olt->olt_ip ?? $olt->host ?? '');
        $telnetPort = (int)($olt->telnet_port ?? 23);
        $user       = (string)($olt->telnet_username ?? $olt->username ?? '');
        $pass       = (string)($olt->telnet_password ?? $olt->password ?? '');
        if ($host === '' || $user === '' || $pass === '') {
            throw new \RuntimeException("Missing OLT access parameters (host/user/pass).");
        }
        if ($telnetPort < 1 || $telnetPort > 65535) {
            throw new \RuntimeException("Invalid telnet port: {$telnetPort}");
        }

        $iface = (string)($onu->interfaceindex ?? '');
        try {
            [$frame, $slot, $portNo] = $this->resolveFspFromInterfaceIndex($iface);
        } catch (\Throwable $e) {
            $clean = preg_replace('~^[a-zA-Z_-]*_?~', '', trim($iface));
            [$frame, $slot, $portNo] = array_map('intval', array_pad(explode('/', $clean), 3, 0));
            if ($frame <= 0 || $slot <= 0 || $portNo <= 0) {
                throw new \RuntimeException("Cannot resolve F/S/P from interfaceindex '{$iface}': ".$e->getMessage());
            }
        }

        $ontType = trim($ontType);
        if ($ontType === '') {
            throw new \RuntimeException("Missing ONU type for Telnet registration.");
        }
        if ($serial === '') {
            throw new \RuntimeException("Missing serial for Telnet registration.");
        }

        $script = storage_path('Telnet/zte_add_onu.sh');
        if (!is_file($script)) {
            $script = '/api/storage/Telnet/zte_add_onu.sh';
        }
        if (!is_file($script) || !is_readable($script)) {
            throw new \RuntimeException("Add-ONU script not found (expected storage/Telnet/zte_add_onu.sh).");
        }
        if (!is_executable($script)) {
            @chmod($script, 0755);
        }

        $argv = [
            '/usr/bin/expect',
            $script,
            (string)$host,
            (string)$telnetPort,
            (string)$user,
            (string)$pass,
            (string)$frame,
            (string)$slot,
            (string)$portNo,
            (string)$ontId,
            (string)$ontType,
            (string)$serial,
        ];

        $argvMasked = $argv;
        if (isset($argvMasked[5])) {
            $argvMasked[5] = '******';
        }

        $cmd       = implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1';
        $cmdMasked = implode(' ', array_map('escapeshellarg', $argvMasked)) . ' 2>&1';

        $lines = [];
        $rc    = 0;
        exec($cmd, $lines, $rc);

        $stdout = implode("\n", (array)$lines);
        $stderr = '';
        $exit   = (int)$rc;

        logger()->info('ZTE add-onu script executed', [
            'cmd'       => $cmdMasked,
            'exitCode'  => $exit,
            'stdout'    => \Illuminate\Support\Str::limit($stdout, 2000),
            'fsp'       => "{$frame}/{$slot}/{$portNo}",
            'ontId'     => $ontId,
            'ontType'   => $ontType,
            'serial'    => $serial,
        ]);

        if ($exit !== 0) {
            throw new \RuntimeException("Add-ONU script failed (rc={$exit}). Output:\n".$stdout);
        }

        if (!preg_match('~^OK:\s+ONU\s+(\d+)\b~m', $stdout)) {
            logger()->warning('ZTE add-onu script did not emit OK marker', ['stdout' => $stdout]);
        }

        return [
            'exit_code' => $exit,
            'stdout'    => $stdout,
            'stderr'    => $stderr,
        ];
    }
     */
    private function configureOnuAttributesViaSnmp(AppModel $olt, AppModel $onu, int $ontId, string $name, string $description, ?string $omccProfile = null): array
    {
        $ponIndex = (int)($onu->interfaceindex ?? 0);
        if ($ponIndex <= 0) {
            throw new \RuntimeException("Invalid PON index for ONU attribute configuration.");
        }

        $session = $this->openSnmpSession();
        $suffix  = "{$ponIndex}.{$ontId}";

        $name    = substr(trim($name), 0, 127);
        $description = substr(trim($description), 0, 128);
        $applied = [];
        $errors  = [];

        $setWithCatch = static function (\SNMP $snmp, string $oid, string $type, $value) use (&$applied, &$errors) {
            try {
                $snmp->set([$oid], [$type], [$value]);
                $applied[$oid] = $value;
            } catch (\Throwable $e) {
                $errors[$oid] = $e->getMessage();
            }
        };

        $setWithCatch($session, "{$this->mibs['zteOnuMgmtName']}.$suffix", 's', $name);
        $setWithCatch($session, "{$this->mibs['zteOnuMgmtDesc']}.$suffix", 's', $description);
        $setWithCatch($session, "{$this->mibs['zteOnuMgmtTargetStatus']}.$suffix", 'i', 2);
        $setWithCatch($session, "{$this->mibs['zteOnuMgmtVportMode']}.$suffix", 'i', 1);

        $session->close();

        if (isset($errors["{$this->mibs['zteOnuMgmtName']}.$suffix"]) || isset($errors["{$this->mibs['zteOnuMgmtDesc']}.$suffix"])) {
            throw new \RuntimeException("Failed to push ONU name/description via SNMP: ".json_encode($errors));
        }

        return [
            'pon_index' => $ponIndex,
            'ont_id'    => $ontId,
            'applied'   => $applied,
            'errors'    => $errors,
        ];
    }

/* 	private function runZteProvisionScript(AppModel $olt, AppModel $onu, ?int $ontId, int $vlan, string $name, string $desc): array
    {
        if ($vlan < 1 || $vlan > 4094) {
            throw new \InvalidArgumentException("Invalid VLAN: {$vlan}");
        }

        // 1) OLT creds
        $host       = (string)($olt->olt_ip ?? $olt->host ?? '');
        $telnetPort = (int)($olt->telnet_port ?? 23);
        $user       = (string)($olt->telnet_username ?? $olt->username ?? '');
        $pass       = (string)($olt->telnet_password ?? $olt->password ?? '');
        if ($host === '' || $user === '' || $pass === '') {
            throw new \RuntimeException("Missing OLT access parameters (host/user/pass).");
        }
        if ($telnetPort < 1 || $telnetPort > 65535) {
            throw new \RuntimeException("Invalid telnet port: {$telnetPort}");
        }

        // 2) Resolve F/S/P
        $iface = (string)($onu->interfaceindex ?? '');
        try {
            [$frame, $slot, $portNo] = $this->resolveFspFromInterfaceIndex($iface);
        } catch (\Throwable $e) {
            $clean = preg_replace('~^[a-zA-Z_-]*_?~', '', trim($iface));
            [$frame, $slot, $portNo] = array_map('intval', array_pad(explode('/', $clean), 3, 0));
            if ($frame <= 0 || $slot <= 0 || $portNo <= 0) {
                throw new \RuntimeException("Cannot resolve F/S/P from interfaceindex '{$iface}': ".$e->getMessage());
            }
        }

        // 3) PON index & ONU-ID
        $ponIndex = (int)$onu->interfaceindex;
        if ($ponIndex <= 0) {
            throw new \RuntimeException("Invalid or missing PON interface index for ONU '{$onu->sn}'.");
        }
        if ($ontId === null) {
            $free = $this->findNextFreeOnuId($ponIndex);
            if ($free === null) {
                throw new \RuntimeException("No free ONU-ID found on PON index {$ponIndex}");
            }
            $ontId = $free;
        }

        // 4) Serial (keep your ZTE serial normalization)
        $serial = (string)($onu->rawsn ?: $onu->sn);
        if ($serial === '') {
            throw new \RuntimeException("ONU serial missing (rawsn/sn).");
        }
        $serial = $this->normalizeZteSerial($serial);

        // 5) ONT type: PASS-THROUGH (no transform)
        // precedence: ont_type -> type -> model ; only trim whitespace
        $ontType = trim((string)(
            $onu->ont_type
            ?? $onu->type
            ?? $onu->model
            ?? ''
        ));
        // If you want to require it, uncomment next 3 lines:
        // if ($ontType === '') {
        //     throw new \RuntimeException("Missing ont_type/type/model for provisioning.");
        // }

        // 6) Expect script path
        $script = storage_path('Telnet/provisionZteOnu.sh');
        if (!is_file($script)) {
            $script = '/api/storage/Telnet/provisionZteOnu.sh';
        }
        if (!is_file($script) || !is_readable($script)) {
            throw new \RuntimeException(
                "Provision script not found. Tried: "
                . storage_path('Telnet/provisionZteOnu.sh')
                . " and /api/storage/Telnet/provisionZteOnu.sh"
            );
        }
        if (!is_executable($script)) {
            @chmod($script, 0755);
        }

        // 7) Tunables
        $sleepMs   = (int)($olt->telnet_sleep_ms   ?? 600);
        $rwTimeout = (int)($olt->telnet_rw_timeout ?? 25);

        // 8) Build command (type is LAST arg; script also supports legacy order)
        $argv = [
            '/usr/bin/expect',
            $script,
            (string)$host,
            (string)$telnetPort,
            (string)$user,
            (string)$pass,
            (string)$frame,
            (string)$slot,
            (string)$portNo,
            (string)$ontId,
            (string)$serial,
            (string)$vlan,
            (string)$name,
            (string)$desc,
            (string)$sleepMs,
            (string)$rwTimeout,
        ];
        if ($ontType !== '') {
            $argv[] = $ontType; // pass through raw, e.g. "HW123", "ZTE-F660", "F601CV1.3"
        }

        // 9) Exec
        $argvMasked = $argv;
        if (isset($argvMasked[5])) $argvMasked[5] = '******';
        $cmd       = implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1';
        $cmdMasked = implode(' ', array_map('escapeshellarg', $argvMasked)) . ' 2>&1';

        $lines = [];
        $rc    = 0;
        exec($cmd, $lines, $rc);
        $stdout = implode("\n", (array)$lines);
        $stderr = '';
        $exit   = (int)$rc;

        \Illuminate\Support\Facadeslogger()->info('ZTE provision .sh executed', [
            'cmd'       => $cmdMasked,
            'exitCode'  => $exit,
            'stdout'    => \Illuminate\Support\Str::limit($stdout, 2000),
            'fsp'       => "{$frame}/{$slot}/{$portNo}",
            'iface_raw' => $iface,
            'ponIndex'  => $ponIndex,
            'ontId'     => $ontId,
            'serial'    => $serial,
            'ontType'   => $ontType, // raw value you passed
        ]);

        if ($exit !== 0) {
            throw new \RuntimeException("Provision shell failed (rc={$exit}). Output:\n".$stdout);
        }

        // 10) Assigned ONT-ID
        $assignedId = null;
        if (preg_match('~^OK:\s+PROVISIONED\s+ONT-ID=(\d+)\b~m', $stdout, $m)) {
            $assignedId = (int)$m[1];
        } elseif (preg_match('~(?:ONT[- ]?ID|ONU\s*ID|Assigned\s*ONT|ontid)\s*[:= ]\s*(\d{1,3})~i', $stdout, $m)) {
            $assignedId = (int)$m[1];
        } else {
            $assignedId = $ontId;
        }
        if ($assignedId < 1) {
            throw new \RuntimeException("Script did not return a valid ONT-ID. Output:\n".$stdout);
        }

        return [
            'exit_code'      => $exit,
            'stdout'         => $stdout,
            'stderr'         => $stderr,
            'assigned_ontid' => $assignedId,
            'ont_type'       => $ontType,
        ];
    }
 */
    /**
    * ZTE serial normalizer:
    * - If given raw hex like "5A544547C51E2C29" -> "ZTEGC51E2C29"
    *   (first 4 bytes ASCII vendor, remaining bytes HEX uppercase)
    * - If already like "ZTEGC51E2C29", returns as-is.
    */
    private function normalizeZteSerial(string $s): string
    {
        $s = strtoupper(trim($s));

        // Raw hex input?
        if (preg_match('/^[0-9A-F]+$/', $s) && (strlen($s) % 2 === 0)) {
            $bin = @hex2bin($s);
            if ($bin !== false && strlen($bin) >= 4) {
                $vendor = substr($bin, 0, 4);                // ASCII
                $tail   = substr($bin, 4);                   // binary → hex
                return strtoupper($vendor) . strtoupper(bin2hex($tail));
            }
        }

        // Already vendor+hex format?
        if (preg_match('/^[A-Z]{4}[0-9A-F]{4,}$/', $s)) {
            return $s;
        }

        // Last-resort cleanup (avoid spaces/quotes)
        return preg_replace('/[^A-Z0-9]/', '', $s);
    }


    /**
    * SNMP-walks ONU state table to find the next available ONU-ID.
    */
    private function findNextFreeOnuId(int $ponIndex): ?int
    {
        $oid = "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$ponIndex}";
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $community = $this->readCommunity ?? $this->writeCommunity;
        $walk = @snmp2_real_walk($this->host, $community, $oid, 100000, 2);

        if (empty($walk)) {
            // No ONUs yet, start with ID 1
            return 1;
        }

        $used = [];
        foreach (array_keys($walk) as $key) {
            $parts = explode('.', $key);
            $used[] = (int)end($parts);
        }

        sort($used);
        for ($i = 1; $i <= 128; $i++) {
            if (!in_array($i, $used, true)) {
                return $i;
            }
        }
        return null;
    }

    public function provision(AppModel $olt, AppModel $onu, $data = [])
    {
        logger()->info('ZTE::provision ENTER', [
            'olt'    => $olt->name ?? null,
            'onu_sn' => $onu->sn ?? null,
        ]);

        $payload = $data['data'] ?? $data;

        // === 1. Required relations ===
        $customer     = $onu->getLoadedRelation("customer", true);
        $subscription = $onu->getLoadedRelation("subscription", true);
        $deposit      = $onu->getLoadedRelation("deposit", true);

        abort_if(empty($customer), 422, "Customer not found!");
        abort_if(empty($subscription), 422, "Subscription not found!");
        abort_if(empty($deposit), 422, "Deposit not found!");

        $service = model("crm/services")->find($subscription->content[0]['snapshot']['id'] ?? null);
        abort_if(empty($service), 422, "Service not found!");

        // === 2. PPPoE credentials ===
        $username = $subscription->fresh()->readonly['pppoe']['user'] ?? null;
        $password = $subscription->fresh()->readonly['pppoe']['pass'] ?? null;

        // === 3. VLAN selections ===
        $vlans = collect($olt->configurations['vlan'] ?? []);
        $type  = $customer->getCollectionName() === 'crm/residentials' ? 'residentials' : 'businesses';

        $defaultDataVlan = $vlans->where('default_vlan', true)
            ->whereIn('data_customer_type', [$type, 'all', null])
            ->first()['index'] ?? null;

        $defaultVoipVlan = $vlans->firstWhere('default_for_voip', true)['index'] ?? null;
        $defaultMngVlan  = $vlans->firstWhere('default_for_mgmt', true)['index'] ?? null;
        $defaultIPTV     = $vlans->firstWhere('default_for_iptv', true)['index'] ?? null;

        abort_if(empty($defaultDataVlan), 422, "There is no default Data Vlan configured in this OLT!");
        abort_if(empty($defaultMngVlan), 422, "There is no default MNG Vlan configured in this OLT!");

        $onu->fill([
            'pppoe_username'  => $username ?? null,
            'pppoe_password'  => $password ?? null,
            'vlans'           => [$defaultDataVlan],
            'provisionConfig' => [
                'defaultvoipvlan' => $defaultVoipVlan ?? null,
                'defaultDataVlan' => $defaultDataVlan ?? null,
                'defaultIPTV'     => $defaultIPTV,
                'defaultmngvlan'  => $defaultMngVlan,
            ],
        ])->saveQuietly();

        // === 4. Product & ONU model info ===
        $product = $this->findProduct($deposit, $onu->type);

        $onuTypeData = collect($olt->configurations['srvProfileOnt'] ?? [])
            ->firstWhere('model', $product->model);

        if (empty($onuTypeData) || empty($onuTypeData['capability'])) {
            \App\Repositories\Action::dispatchNow("warehouseproductcreated", [
                "model" => $product,
                "olt"   => $olt,
            ]);

            $olt        = $olt->fresh();
            $onuTypeData = collect($olt->configurations['srvProfileOnt'] ?? [])
                ->firstWhere('model', $product->model);
        }

        abort_if(empty($onuTypeData), 422, "Could not fetch ONU Type data from OLT!");

        // === 5. Config method / capability ===
        $config_method = $onu->config_method ?: 'omci';

        if ($onu->config_method === null && $product->model === 'EG8145V5') {
            $config_method = 'tr069';
        }

        if ($onu->config_method === null && strtolower($product->model) === 'innboxg92') {
            $config_method = 'tr069';
        }

        /**
         * Respect API payload: data['configure_as'] has priority,
         * then fall back to $onu->configured_as, then product/OLT defaults.
         */
        $configureAs = $payload['configure_as'] ?? $onu->configured_as ?? null;

        // Optionally persist mode on the model
        if ($configureAs && $onu->configured_as !== $configureAs) {
            $onu->configured_as = $configureAs;
            $onu->saveQuietly();
        }

        // pick a base capability
        $capabilitySource = $configureAs;
        if (!$capabilitySource) {
            $capabilitySource = \Illuminate\Support\Arr::get(
                $product,
                'integrations.internet.onu_type.capability'
            );
        }
        if (!$capabilitySource) {
            $capabilitySource = $onuTypeData['capability'] ?? null;
        }

        // normalize capability (Huawei-style)
        switch (strtolower((string)$capabilitySource)) {
            case 'router':
            case 'bridging/routing':
                $capability = 'bridging/routing'; // CPE router / mixed mode
                break;

            case 'bridge':
            case 'bridging':
                $capability = 'bridging';         // pure bridge
                break;

            default:
                $capability = $capabilitySource ?: 'bridging/routing';
                break;
        }

        // Flag for later logic
        $isBridgeOnly = ($capability === 'bridging');

        logger()->info('ZTE provision: capability resolved', [
            'configureAs' => $configureAs,
            'capability'  => $capability,
            'isBridgeOnly'=> $isBridgeOnly,
        ]);

        // === 6. Prepare ONU name & line profile ===
        $neighbourhoods = getCustomersCoverage($customer, false)['neighbourhoods'] ?? '';
        $name           = $customer->index . "_" .
            str_replace(" ", "_", getFullName($customer)) . '_' .
            str_replace(" ", "_", $neighbourhoods);

        if (!empty($onu->ontLineprofileName)) {
            $ontLineprofileName = $onu->ontLineprofileName;
        } elseif (($product->integrations['internet']['onu_type']['allow_custom_profile'] ?? false)
            && !empty($product->integrations['internet']['onu_type']['custom_line_profile_name'])) {
            $ontLineprofileName = $product->integrations['internet']['onu_type']['custom_line_profile_name'];
        } else {
            $ontLineprofileName = $olt['configurations']['ontLineProfile'][0]['name'] ?? '';
        }

        $typeVal = $onu->type;

        if (requestFor()->id == '63c54151e7cf4a19887fa249' && $typeVal == 'HG8242') {
            $typeVal = $customer->getCollectionName() == 'crm/businesses'
                ? 'BUSINESS_HG8242'
                : 'RESIDENTIAL_HG8242';
        }

        if (requestFor()->id == '6500fff0e7cf4a780036c964' &&
            ($typeVal == 'WIR005ACRF' || $typeVal == 'WIR001XRF')) {
            $typeVal = 'srv-profile_default_0';
        }

        // === 7. Provision ONU (SNMP first, Telnet fallback) ===
        $desc     = 'zone_' . \Illuminate\Support\Str::slug($neighbourhoods ?: 'auto', '_')
            . '_' . now()->format('Ymd_His');
        $ponIndex = (int)($onu->interfaceindex ?? 0);

        abort_if($ponIndex <= 0, 422, "Invalid interface index for this ONU.");

        $isResyncRequest    = (bool)($payload['resync'] ?? false);
        $existingOntId      = (int)($onu->onuindex ?? 0);
        $existingIfIndex    = (int)($onu->interfaceindex ?? 0);
        $shouldRecreateSnmp = !$isResyncRequest;

        if ($isResyncRequest) {
            if ($existingOntId > 0 && $existingIfIndex > 0) {
                $shouldRecreateSnmp = false;

                logger()->info('ZTE::provision resync: reusing existing ONU context', [
                    'sn'        => $onu->sn,
                    'ifIndex'   => $existingIfIndex,
                    'ontId'     => $existingOntId,
                    'ponIndex'  => $ponIndex,
                ]);

                if ($existingIfIndex !== $ponIndex) {
                    logger()->warning('ZTE::provision resync: model interface index differs from target PON', [
                        'sn'          => $onu->sn,
                        'model_if'    => $existingIfIndex,
                        'requested'   => $ponIndex,
                    ]);
                }
            } else {
                logger()->warning('ZTE::provision resync: missing stored ONU index/interface, falling back to recreate', [
                    'sn'       => $onu->sn,
                    'ontId'    => $existingOntId,
                    'ifIndex'  => $existingIfIndex,
                ]);
                $shouldRecreateSnmp = true;
            }
        }

        $serialNormalized = $this->normalizeZteSerial((string)($onu->rawsn ?: $onu->sn ?? ''));
        $ontId            = $shouldRecreateSnmp ? null : $existingOntId;

        if ($ontId === null) {
            $ontId = $this->findNextFreeOnuId($ponIndex);
            abort_if($ontId === null, 422, "No free ONU-ID available on this PON.");
        }

        $stdoutPayload      = [];
        $stderrPayload      = '';
        $provisioningMethod = $shouldRecreateSnmp ? 'snmp' : 'resync';

        $ontTypeResolved = (string)($typeVal ?? $product->model ?? $onu->type ?? 'UNKNOWN');

        if ($shouldRecreateSnmp) {
            try {
                $snmpCreate = $this->createOnuViaSnmp(
                    $olt,
                    $onu,
                    (string)$ontTypeResolved,
                    (string)$name,
                    (string)$desc,
                    $ontId,
                    $ontLineprofileName ?: null
                );

                $ontId = (int)($snmpCreate['ont_id'] ?? $ontId);
                if ($ontId <= 0) {
                    throw new \RuntimeException('SNMP provisioning did not return a valid ONT-ID.');
                }

                $stdoutPayload['snmp_create'] = $snmpCreate;
            } catch (\Throwable $snmpFailure) {
                logger()->error('ZTE SNMP ONU create failed', [
                    'sn'      => $onu->sn,
                    'olt'     => $olt->name ?? null,
                    'message' => $snmpFailure->getMessage(),
                ]);

                throw $snmpFailure;
            }
        }

        try {
            $this->ensureSnmpTcontGem((int)$onu->interfaceindex, (int)$ontId);
        } catch (\Throwable $bootstrapError) {
            logger()->warning('ZTE SNMP bootstrap (TCONT/GEM) failed', [
                'sn'    => $onu->sn,
                'olt'   => $olt->name ?? null,
                'error' => $bootstrapError->getMessage(),
            ]);

            $stderrPayload = trim(
                $stderrPayload . "\nSNMP bootstrap failed: " . $bootstrapError->getMessage()
            );
        }

        try {
            $snmpAttributes = $this->configureOnuAttributesViaSnmp(
                $olt,
                $onu,
                $ontId,
                (string)$name,
                (string)$desc,
                $ontLineprofileName ?: null
            );

            $stdoutPayload['snmp_attributes'] = $snmpAttributes;
        } catch (\Throwable $snmpFailure) {
            $stderrPayload = trim(
                $stderrPayload . "\nSNMP post-config failed: " . $snmpFailure->getMessage()
            );

            logger()->warning('ZTE SNMP attribute configuration failed', [
                'sn'      => $onu->sn,
                'olt'     => $olt->name ?? null,
                'message' => $snmpFailure->getMessage(),
            ]);
        }

        $stdoutEncoded = json_encode($stdoutPayload, JSON_UNESCAPED_SLASHES);
        if ($stdoutEncoded === false) {
            $stdoutEncoded = var_export($stdoutPayload, true);
        }

        $zteResult = [
            'method'         => $provisioningMethod,
            'exit_code'      => 0,
            'stdout'         => $stdoutEncoded,
            'stderr'         => $stderrPayload,
            'assigned_ontid' => $ontId,
        ];

        $onu->fill([
            'onuindex' => $ontId,
        ])->saveQuietly();

        logger()->info('ZTE :: ONU provisioned', [
            'sn'       => $onu->sn,
            'ponIndex' => $onu->interfaceindex,
            'ontId'    => $ontId,
            'method'   => $provisioningMethod,
        ]);

        // === 8. Traffic profile selection ===
        [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($olt, $service, null, $data);
        $trafficProfiles           = $this->resolveTrafficProfiles($dlSelected, $ulSelected);

        $serviceDLIndex = $trafficProfiles['default']['download']['index'] ?? null;
        $serviceULIndex = $trafficProfiles['default']['upload']['index'] ?? null;

        // === 9. Service Ports ===
        $service_ports        = [];
        $existingServicePorts = $isResyncRequest
            ? collect($onu->service_ports ?? [])->filter(fn($sp) => !empty($sp['vlan']))
            : collect();

        if ($isResyncRequest && $existingServicePorts->isNotEmpty()) {
            logger()->info('ZTE service-port: resync reuse existing entries', [
                'count' => $existingServicePorts->count(),
                'ontId' => $ontId,
            ]);

            $profileMap = [
                'mng'  => 'mng',
                'data' => 'default',
                'iptv' => 'default',
                'voip' => 'default',
            ];

            foreach ($existingServicePorts as $existingPort) {
                $serviceType = strtolower($existingPort['service_type'] ?? 'data');
                $profileKey  = $profileMap[$serviceType] ?? 'default';

                $downloadProfile = $trafficProfiles[$profileKey]['download']
                    ?? $trafficProfiles['default']['download'];
                $uploadProfile = $trafficProfiles[$profileKey]['upload']
                    ?? $trafficProfiles['default']['upload'];

                $preferredSpId = isset($existingPort['service_port'])
                    ? (int)$existingPort['service_port']
                    : null;
                $gemOverride = (int)($existingPort['gemport'] ?? 0);

                $service_ports[] = $this->createServicePortForVlan(
                    $olt,
                    $serviceType,
                    $onu->interfaceindex,
                    $ontId,
                    (int)$existingPort['vlan'],
                    $downloadProfile,
                    $uploadProfile,
                    $gemOverride > 0 ? $gemOverride : ($profileKey === 'mng' ? 1 : 2),
                    $preferredSpId
                );
            }
        } else {
            if ($onu->type != 'srv-profile_default_0') {
                logger()->info('ZTE service-port: scheduling management port', [
                    'ontId' => $ontId,
                    'vlan'  => $defaultMngVlan,
                ]);

                $service_ports[] = $this->createServicePortForVlan(
                    $olt,
                    'mng',
                    $onu->interfaceindex,
                    $ontId,
                    $defaultMngVlan,
                    $trafficProfiles['mng']['download'],
                    $trafficProfiles['mng']['upload']
                );
            }

            if (($onu->service_port_configs['data_service'] ?? true)) {
                logger()->info('ZTE service-port: scheduling data port', [
                    'ontId' => $ontId,
                    'vlan'  => $defaultDataVlan,
                ]);

                $service_ports[] = $this->createServicePortForVlan(
                    $olt,
                    'data',
                    $onu->interfaceindex,
                    $ontId,
                    $defaultDataVlan,
                    $trafficProfiles['default']['download'],
                    $trafficProfiles['default']['upload']
                );
            }

            $vlansToCreate = collect([
                ($onu->service_port_configs['ethernet1'] ?? null),
                ($onu->service_port_configs['ethernet2'] ?? null),
                ($onu->service_port_configs['ethernet3'] ?? null),
                ($onu->service_port_configs['ethernet4'] ?? null),
            ])->unique()->filter()->values()->all();

            foreach ($vlansToCreate as $newVlanFromAPI) {
                $service_ports[] = $this->createServicePortForVlan(
                    $olt,
                    'data',
                    $onu->interfaceindex,
                    $ontId,
                    $newVlanFromAPI,
                    $trafficProfiles['default']['download'],
                    $trafficProfiles['default']['upload']
                );
            }
        }

        // === 10. Post-provision configurations ===
        if ($typeVal !== 'srv-profile_default_0' && $typeVal !== 'Fast5655v2AC') {
            $this->addMngWanConnection($onu->interfaceindex, $ontId, $defaultMngVlan);
        }

        $isPppoe = in_array("PPPOE", ($deposit->content[0]['snapshot']['tags'] ?? []));

        // PPPoE / data WAN vetëm nëse NUK është pure bridge
        if (!$isBridgeOnly) {
            if ($isPppoe) {
                try {
                    $this->configurePppoeAccount($onu->interfaceindex, $ontId, 2, $username, $password);
                } catch (\Throwable $e) {
                    logger()->warning('ZTE SNMP: PPPoE credentials provisioning failed', [
                        'sn'    => $onu->sn,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                try {
                    $this->addWanConnection($onu->interfaceindex, $ontId, $defaultDataVlan, 1, 1, 0);
                } catch (\Throwable $e) {
                    logger()->warning('ZTE addWanConnection data failed', [
                        'sn'    => $onu->sn,
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($config_method === 'omci') {
                    //
                    // try {
                    //     $this->configurePolicyRouteProfile($onu->interfaceindex, $ontId, "albismart");
                    // } catch (\Throwable $e) {
                    //     logger()->debug('ZTE policy route profile failed', ['error' => $e->getMessage()]);
                    // }

                    try {
                        $this->configureOntInternetConfig($onu->interfaceindex, $ontId, 1);
                    } catch (\Throwable $e) {
                        logger()->debug('ZTE ont internet config failed', ['error' => $e->getMessage()]);
                    }

                    try {
                        $this->configureWanConfig($onu->interfaceindex, $ontId, "albismart");
                    } catch (\Throwable $e) {
                        logger()->debug('ZTE configureWanConfig failed', ['error' => $e->getMessage()]);
                    }
                }
            }
        } else {
            logger()->info('ZTE provision: skipping PPPoE/WAN config in pure bridge mode', [
                'sn'         => $onu->sn,
                'ontId'      => $ontId,
                'capability' => $capability,
            ]);
        }

        // === 11. TR-069 Server config ===
        $tr069Profiles      = $olt['configurations']['tr069OltProfiles'] ?? [];
        $activeTr069Profile = is_array($tr069Profiles) ? ($tr069Profiles[0] ?? null) : null;

        $profileNameTr069 = is_array($activeTr069Profile)
            ? ($activeTr069Profile['profileNameTr069'] ?? '')
            : (is_string($activeTr069Profile) ? $activeTr069Profile : '');

        if ($profileNameTr069 && $typeVal !== 'srv-profile_default_0' && $typeVal !== 'Fast5655v2AC') {
            logger()->info('ZTE provision (resync block): queue TR069 config', [
                'olt'       => $olt->name ?? null,
                'onu'       => $onu->sn ?? null,
                'profile'   => $profileNameTr069,
                'ifIndex'   => $onu->interfaceindex,
                'ontId'     => $ontId,
                'delay_sec' => 15,
            ]);

            \App\Repositories\Action::dispatch('manageonu', [
                'model'          => $onu->id,
                'action'         => 'configureTr069',
                'profileName'    => $profileNameTr069,
                'profileData'    => is_array($activeTr069Profile) ? $activeTr069Profile : null,
                'managementVlan' => $defaultMngVlan,
            ])->delay(15);
        }


        // === 12. Ethernet VLAN setup & DHCP mode (SNMP config) ===
        $eth = (int)(
            \Illuminate\Support\Arr::get($onuTypeData, 'ethernetPorts') ??
            \Illuminate\Support\Arr::get($product, 'integrations.internet.onu_type.ethernet_ports') ??
            \Illuminate\Support\Arr::get($product, 'integrations.internet.onu_type.ethernetPorts') ??
            4
        );
        if ($eth < 1) { $eth = 1; }
        if ($eth > 8) { $eth = 8; }

        if (!\Illuminate\Support\Arr::has($onuTypeData, 'ethernetPorts')) {
            logger()->warning('ZTE provision: ethernetPorts not found in srvProfileOnt; using fallback', [
                'model'     => $product->model ?? null,
                'fallback'  => $eth,
                'customer'  => $customer->index ?? null,
                'olt'       => $olt->name ?? null,
            ]);
        }

        if ($isBridgeOnly) {
            // 👉 Bridge mode:
            //  - UNI portat në ACCESS (mode = 1)
            //  - PVID / default VLAN = defaultDataVlan (p.sh. 20, untagged)
            //  - DHCP "from interface" (mode = 2)

            logger()->info('ZTE provision: bridge mode - set UNI ports ACCESS (pvid=default data VLAN) + enable DHCP from interface', [
                'ontId'        => $ontId,
                'eth_ports'    => $eth,
                'default_vlan' => $defaultDataVlan,
            ]);

            for ($i = 1; $i <= $eth; $i++) {
                // 1) MODE = 1 (ACCESS) + PVID = defaultDataVlan (p.sh. 20)
                try {
                    $this->configureBridgeEthUniPortMode(
                        (int)$onu->interfaceindex, // ifIndex (PON)
                        (int)$ontId,               // ontId
                        $i,                        // ethPort (UNI)
                        1,                         // mode = 1 (access)
                        (int)$defaultDataVlan      // pvid (default VLAN, untagged)
                    );
                } catch (\Throwable $e) {
                    logger()->debug('ZTE configureBridgeEthUniPortMode failed (bridge mode)', [
                        'port'  => $i,
                        'vlan'  => $defaultDataVlan,
                        'error' => $e->getMessage(),
                    ]);
                }

                // 2) DHCP FROM INTERFACE (mode = 2)
                try {
                    $this->configureEthUniDhcpMode(
                        (int)$onu->interfaceindex,
                        (int)$ontId,
                        $i,
                        3   // 3 = from-int (dhcp-ip ethuni eth_0/x from-int)
                    );
                } catch (\Throwable $e) {
                    logger()->debug('ZTE ethuni DHCP mode failed (bridge mode)', [
                        'port'  => $i,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            logger()->info('ZTE provision: bridge mode - ACCESS PVID + DHCP configured on UNI ports', [
                'ontId'        => $ontId,
                'default_vlan' => $defaultDataVlan,
            ]);

        } else
        {
            // Router / mixed: mbaje logjikën që e ke për createVlanOnEth + DHCP mode
            for ($i = 1; $i <= $eth; $i++) {
                if ($newEthVlan = ($onu->service_port_configs["ethernet{$i}"] ?? null)) {
                    try {
                        $this->createVlanOnEth($onu->interfaceindex, $ontId, $newEthVlan, $i);
                    } catch (\Throwable $e) {
                        logger()->debug('ZTE createVlanOnEth failed', [
                            'port'  => $i,
                            'vlan'  => $newEthVlan,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            for ($i = 1; $i <= $eth; $i++) {
                try {
                    $dhcpMode = ($capability === 'bridging/routing') ? 2 : 3; // 2=from ONU (router), 3=from interface (bridge)
                    $this->configureEthUniDhcpMode($onu->interfaceindex, $ontId, $i, $dhcpMode);
                } catch (\Throwable $e) {
                    logger()->debug('ZTE ethuni DHCP mode failed', [
                        'port'  => $i,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            }



        // === 13. Normalize service_ports array ===
        $service_ports = collect($service_ports)
            ->map(function (array $sp) {
                return [
                    'vlan'                        => $sp['vlan'] ?? null,
                    'service_port'                => $sp['service_port'] ?? null,
                    'service_type'                => $sp['service_type'] ?? null,
                    'service_port_download'       => $sp['service_port_download'] ?? null,
                    'service_port_upload'         => $sp['service_port_upload'] ?? null,
                    'service_port_download_index' => $sp['service_port_download_index'] ?? null,
                    'service_port_upload_index'   => $sp['service_port_upload_index'] ?? null,
                    'gemport'                     => $sp['gemport'] ?? null,
                ];
            })
            ->values()
            ->all();

        logger()->info('ZTE service-port: aggregated results', [
            'ontId'   => $ontId,
            'entries' => $service_ports,
        ]);

        // === 14. Persist ethernet UNI snapshot like Huawei does ===
        $ethernetPortsDb = [];

        try {
            $snmpPorts = $this->getZteEthernetPorts((int)$onu->interfaceindex, (int)$ontId);

            if (is_array($snmpPorts) && count($snmpPorts) > 0) {
                foreach ($snmpPorts as $p) {
                    $idx = isset($p['index']) ? (int)$p['index'] : 0;
                    if ($idx < 1 || $idx > 8) {
                        continue;
                    }

                    $ethernetPortsDb[] = [
                        'index'        => (string)$idx,
                        'vlan_id'      => isset($p['vlan_id']) && $p['vlan_id'] !== ''
                            ? (string)$p['vlan_id']
                            : null,
                        'status'       => isset($p['status']) ? (string)$p['status'] : null,
                        'mode'         => $p['mode'] ?? null,
                        'allowedVlans' => !empty($p['allowedVlans'])
                            ? array_values($p['allowedVlans'])
                            : null,
                    ];
                }

                logger()->info('ZTE provision: ethernet ports from SNMP', [
                    'ontId'   => $ontId,
                    'count'   => count($ethernetPortsDb),
                    'indices' => array_column($ethernetPortsDb, 'index'),
                ]);
            } else {
                throw new \RuntimeException('SNMP returned empty ethernet ports');
            }
        } catch (\Throwable $e) {
            logger()->warning('ZTE provision: getZteEthernetPorts failed or empty, using fallback ethernetports', [
                'sn'    => $onu->sn,
                'ontId' => $ontId,
                'error' => $e->getMessage(),
            ]);
        }

        if (empty($ethernetPortsDb)) {
            $portCount = $eth;
            if ($portCount < 1) { $portCount = 1; }
            if ($portCount > 8) { $portCount = 8; }

            for ($i = 1; $i <= $portCount; $i++) {
                $configuredVlan = $onu->service_port_configs["ethernet{$i}"] ?? null;

                $effectiveVlan = $configuredVlan ?: (
                    $capability === 'bridging/routing'
                        ? null
                        : $defaultDataVlan
                );

                $ethernetPortsDb[] = [
                    'index'        => (string)$i,
                    'vlan_id'      => $effectiveVlan !== null ? (string)$effectiveVlan : null,
                    'status'       => $effectiveVlan !== null ? '1' : null,
                    'mode'         => $effectiveVlan !== null ? 'access' : null,
                    'allowedVlans' => null,
                ];
            }
        }

        logger()->info('ZTE provision: ethernet ports final snapshot', [
            'ontId'   => $ontId,
            'count'   => count($ethernetPortsDb),
            'indices' => array_column($ethernetPortsDb, 'index'),
        ]);

        $onu->fill([
            'service_ports'     => $service_ports,
            'ethernetports'     => $ethernetPortsDb,
            'ethernetportcount' => (string)count($ethernetPortsDb),
        ])->saveQuietly();

        logger()->info('ZTE service-port: model after save', [
            'id'                => $onu->id,
            'service_ports_cnt' => count($service_ports),
            'ethernetports_cnt' => count($ethernetPortsDb),
        ]);

        return [
            "onuindex"       => (string)$ontId,
            "downloadindex"  => $serviceDLIndex,
            "uploadindex"    => $serviceULIndex,
            "vlans"          => [$defaultDataVlan],
            "pppoe_username" => $username ?? null,
            "pppoe_password" => $password ?? null,
            'service_ports'  => $service_ports,
            'config_method'  => $config_method,
            "provisionConfig" => [
                "capability"      => $capability,
                "trServerProfile" => $profileNameTr069,
                "defaultmngvlan"  => $defaultMngVlan ?? null,
                "defaultvoipvlan" => $defaultVoipVlan ?? null,
                "defaultDataVlan" => $defaultDataVlan ?? null,
                'defaultIPTV'     => $defaultIPTV,
                'zte_provision'   => [
                    'exit_code' => $zteResult['exit_code'],
                    'stdout'    => $zteResult['stdout'],
                    'stderr'    => $zteResult['stderr'],
                    'method'    => $zteResult['method'] ?? $provisioningMethod,
                ],
            ],
        ];
    }

/**
 * ZTE: vendos UNI port në ACCESS mode (1) pa prek VLAN listën.
 */


    /**
    * Konfiguron VLAN port mode për UNI port te ZTE ONU.
    *
    * @param int $ifIndex  PON ifIndex (p.sh. 285280007)
    * @param int $ontId    ONT-ID (p.sh. 7)
    * @param int $ethPort  UNI porti (1..4)
    * @param int $mode     1=access, 2=trunk, 3=hybrid, 4=transparent, 5=none
    *
    * @throws \InvalidArgumentException
    * @throws \RuntimeException
    */
/**
 * Bridge mode: vendos VLAN port mode + (opsionalisht) VLAN ID
 * duke përdorur zxAnGponRmVlanPortMode (63.1.3) dhe zxAnGponRmVlanPortDefaultVid (63.1.4).
 *
 * mode:
 *   1 = access
 *   2 = trunk
 *   3 = hybrid
 *   4 = transparent
 *   5 = none (fshin VLAN config, e kthen në default të brendshëm)
 *
 * vlan:
 *   - nëse >0 → shpallet si VLAN default për këtë port
 *   - nëse null/0 → ndryshon vetëm mode, pa prekur VLAN-in
 */
protected function configureBridgeEthUniPortMode(
    int $ifIndex,
    int $ontId,
    int $ethPort,
    int $mode,
    ?int $vlan = null
): void {
    if ($mode < 1 || $mode > 5) {
        throw new \InvalidArgumentException("Invalid vlan port mode: {$mode}");
    }

    // OID bazë nga MIB-i
    $OID_MODE = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.3'; // zxAnGponRmVlanPortMode
    $OID_VID  = '1.3.6.1.4.1.3902.1082.500.20.2.4.63.1.4'; // zxAnGponRmVlanPortDefaultVid (pvid)

    /**
     * Index-at supozojm:
     *   <base>.<ifIndex>.<ontId>.<ethPort>
     * p.sh.
     *   ...63.1.3.285280007.7.1
     */
    $idx   = "{$ifIndex}.{$ontId}.{$ethPort}";
    $oid   = "{$OID_MODE}.{$idx}";
    $oidVl = "{$OID_VID}.{$idx}";

    // Host:port & community
    $host = (strpos($this->host, ':') !== false)
        ? $this->host
        : ($this->host . ':' . ($this->snmpport ?? 161));

    $commWrite = $this->writeCommunity;
    $timeoutUs = $this->timeoutWrite ?? 1000000; // 1s
    $retries   = $this->retryWrite   ?? 1;

    snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
    snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
    snmp_set_quick_print(true);

    // Normalizo VLAN-in
    $vlan = ($vlan !== null && $vlan > 0) ? (int)$vlan : null;

    if ($vlan !== null) {
        // 🔹 Rast: MODE + VLAN (p.sh. trunk me VLAN default nga DB)

        // 1) Opsionale: reset në none(5) me pastru konfiget e vjetra
        $reset = @snmpset(
            $host,
            $commWrite,
            $oid,
            'i',
            5,
            $timeoutUs,
            $retries
        );

        if ($reset === false) {
            $err = error_get_last();
            $msg = $err['message'] ?? 'unknown SNMP error';
            logger()->warning('ZTE SNMP: failed to reset vlan port mode before set', [
                'ifIndex'  => $ifIndex,
                'ontId'    => $ontId,
                'ethPort'  => $ethPort,
                'mode'     => $mode,
                'vlan'     => $vlan,
                'oidMode'  => $oid,
                'error'    => $msg,
            ]);
            // vazhdojm prapë, se shpesh reset-i mund të dështoj kur nuk ka cfg paraprake
        }

        // 2) MODE + VLAN në një multi-set
        $objIds = [$oid, $oidVl];
        $types  = ['i', 'i'];
        $vals   = [$mode, $vlan];

        $ok = @snmpset(
            $host,
            $commWrite,
            $objIds,
            $types,
            $vals,
            $timeoutUs,
            $retries
        );

        if ($ok === false) {
            $err = error_get_last();
            $msg = $err['message'] ?? 'unknown SNMP error';
            logger()->warning('ZTE SNMP: failed to set vlan port mode + vlan', [
                'ifIndex'  => $ifIndex,
                'ontId'    => $ontId,
                'ethPort'  => $ethPort,
                'mode'     => $mode,
                'vlan'     => $vlan,
                'oidMode'  => $oid,
                'oidVid'   => $oidVl,
                'error'    => $msg,
            ]);
            throw new \RuntimeException("Failed to set vlan port mode+vlan on {$oid}/{$oidVl}: {$msg}");
        }

        logger()->info('ZTE SNMP: vlan port mode + vlan updated', [
            'ifIndex' => $ifIndex,
            'ontId'   => $ontId,
            'ethPort' => $ethPort,
            'mode'    => $mode,
            'vlan'    => $vlan,
            'oidMode' => $oid,
            'oidVid'  => $oidVl,
        ]);
    } else {
        // 🔹 Rast: vetëm MODE (pa prekur VLAN-in)
        $ok = @snmpset(
            $host,
            $commWrite,
            $oid,
            'i',
            $mode,
            $timeoutUs,
            $retries
        );

        if ($ok === false) {
            $err = error_get_last();
            $msg = $err['message'] ?? 'unknown SNMP error';
            logger()->warning('ZTE SNMP: failed to set vlan port mode', [
                'ifIndex'  => $ifIndex,
                'ontId'    => $ontId,
                'ethPort'  => $ethPort,
                'mode'     => $mode,
                'oidMode'  => $oid,
                'error'    => $msg,
            ]);
            throw new \RuntimeException("Failed to set vlan port mode on {$oid}: {$msg}");
        }

        logger()->info('ZTE SNMP: vlan port mode updated (mode-only)', [
            'ifIndex' => $ifIndex,
            'ontId'   => $ontId,
            'ethPort' => $ethPort,
            'mode'    => $mode,
            'oidMode' => $oid,
        ]);
    }
}


    public function createServicePortForVlan(
        $olt,
        string $service_type,
        int $interfaceindex,
        int $ontId,
        int $vlanID,
        ?array $downloadProfile = null,
        ?array $uploadProfile = null,
        int $gemport = 1
    ): array {
        logger()->info('ZTE service-port: createServicePortForVlan entry', [
            'service_type' => $service_type,
            'ifIndex'      => $interfaceindex,
            'ontId'        => $ontId,
            'vlan'         => $vlanID,
        ]);
        // Validate VLAN existence
        $vlans = $olt->configurations['vlan'] ?? [];
        abort_if(
            !empty($vlanID) && !collect($vlans)->firstWhere('index', $vlanID),
            422,
            "This VLAN [{$vlanID}] does not exist in the OLT. Please add it before assigning to this ONU."
        );

        $ponName = $this->ifIndexToPonName($interfaceindex);
        if (!$ponName) {
            throw new \RuntimeException("Cannot map ifIndex {$interfaceindex} to valid GPON name.");
        }

        $oltHost = (string)($olt->olt_ip ?? $olt->host ?? $this->host ?? '');
        $oltUser = (string)($olt->telnet_username ?? $olt->username ?? $this->cliUser ?? '');
        $oltPass = (string)($olt->telnet_password ?? $olt->password ?? $this->cliPass ?? '');
        $telnetPort = (int)($olt->telnet_port ?? $this->telnetPort ?? 23);
        abort_if($oltHost === '' || $oltUser === '' || $oltPass === '', 422, 'OLT Telnet credentials missing for service-port creation.');
        if ($telnetPort <= 0 || $telnetPort > 65535) {
            $telnetPort = 23;
        }

        $serviceProfiles = [
            'mng'  => ['gemport' => 1, 'iphost' => 1, 'vport' => 1, 'priority' => 0],
            'data' => ['gemport' => 2, 'iphost' => 2, 'vport' => 2, 'priority' => 2],
        ];
        $profile = $serviceProfiles[$service_type] ?? ['gemport' => 2, 'iphost' => 2, 'vport' => 1, 'priority' => 0];
        $flowHints = [
            'flow_vlan'      => (int)$vlanID,
            'flow_index'     => (int)$vlanID,
            'flow_priority'  => (int)$profile['priority'],
            'gemport'        => (int)$profile['gemport'],
            'iphost'         => (int)$profile['iphost'],
            'vport'          => (int)$profile['vport'],
            'service_role'   => $service_type,
            'veip'           => 1,
            'switch_port'    => 'switch_0/1',
        ];

        logger()->info('ZTE service-port: invoking Telnet helper', [
            'service_type' => $service_type,
            'ifIndex'      => $interfaceindex,
            'ponName'      => $ponName,
            'ontId'        => $ontId,
            'vlan'         => $vlanID,
            'flow'         => $flowHints,
        ]);

        $payload = $this->createServicePort(
            $ponName,
            $ontId,
            (int)$vlanID,
            (int)$vlanID,
            $oltUser,
            $oltPass,
            $oltHost,
            $telnetPort,
            $flowHints
        );

        logger()->info('ZTE service-port: Telnet payload received', [
            'vlan'         => $vlanID,
            'service_port' => $payload['service_port'] ?? null,
            'sp_status'    => $payload['sp_status'] ?? null,
            'flow_status'  => $payload['flow_status'] ?? null,
        ]);

        $selectedDownload = $this->normalizeTrafficProfileSelection(
            $downloadProfile,
            $service_type === 'mng' ? 'ALBISMART_MNG_10M' : 'ALBISMART-1G-Traffic'
        );
        $selectedUpload = $this->normalizeTrafficProfileSelection(
            $uploadProfile,
            $service_type === 'mng' ? 'ALBISMART_MNG_10M' : 'ALBISMART_TCONT_1G'
        );

        return [
            'vlan'                         => (int)$vlanID,
            'service_port'                 => $payload['service_port'] ?? null,
            'service_type'                 => $service_type,
            'service_port_download'        => $selectedDownload['name'] ?? null,
            'service_port_upload'          => $selectedUpload['name'] ?? null,
            'service_port_download_index'  => $selectedDownload['index'] ?? null,
            'service_port_upload_index'    => $selectedUpload['index'] ?? null,
            'gemport'                      => $flowHints['gemport'] ?? null,
            'sp_status'                    => $payload['sp_status'] ?? 'unknown',
            'flow_status'                  => $payload['flow_status'] ?? 'unknown',
            'raw_output'                   => $payload['raw'] ?? '',
        ];
    }


    /**
     * @param  \App\AppModel|null $service
     * @param  int
     * @return array
     */

    protected function getSelectedTraficTable($olt, $service = null, $vlanID = null, $data = [])
    {
        if (!$this->shouldFetchTrafficProfiles()) {
            logger()->info('ZTE traffic profiles: using static defaults (SNMP lookup disabled).', [
                'olt' => $olt->name ?? null,
            ]);
            return [null, null];
        }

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

    protected function shouldFetchTrafficProfiles(): bool
    {
        return $this->forceStaticTrafficProfiles === false;
    }

    /**
     * Builds the per-service traffic profile selections.
     */
    protected function resolveTrafficProfiles($dlSelected, $ulSelected): array
    {
        $defaultDownload = $this->normalizeTrafficProfileSelection($dlSelected, 'ALBISMART-1G-Traffic');
        $defaultUpload   = $this->normalizeTrafficProfileSelection($ulSelected, 'ALBISMART_TCONT_1G');

        $managementDownload = $this->normalizeTrafficProfileSelection(null, 'ALBISMART_MNG_10M');
        $managementUpload   = $this->normalizeTrafficProfileSelection(null, 'ALBISMART_MNG_10M');

        return [
            'default' => [
                'download' => $defaultDownload,
                'upload'   => $defaultUpload,
            ],
            'data' => [
                'download' => $defaultDownload,
                'upload'   => $defaultUpload,
            ],
            'mng' => [
                'download' => $managementDownload,
                'upload'   => $managementUpload,
            ],
        ];
    }

    /**
     * Ensures traffic profiles always have a name/index pair.
     */
    protected function normalizeTrafficProfileSelection($selection, string $fallbackName): array
    {
        if (is_array($selection)) {
            return [
                'name'  => $selection['name'] ?? $fallbackName,
                'index' => isset($selection['index']) ? (is_numeric($selection['index']) ? (int)$selection['index'] : $selection['index']) : null,
            ];
        }

        if (is_numeric($selection)) {
            return [
                'name'  => (string)$selection,
                'index' => (int)$selection,
            ];
        }

        if (is_string($selection) && $selection !== '') {
            return [
                'name'  => $selection,
                'index' => null,
            ];
        }

        return [
            'name'  => $fallbackName,
            'index' => null,
        ];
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

    public function unprovision($olt, $onu)
{
    $onu = $onu->fresh();

    logger()->info('ZTE unprovision: start', [
        'olt'      => $olt->name ?? null,
        'olt_ip'   => $olt->olt_ip ?? null,
        'onu_id'   => $onu->id ?? null,
        'onu_sn'   => $onu->sn ?? null,
    ]);

    // Ensure relationship
    if (method_exists($onu, 'setRelation')) {
        $onu->setRelation('olt', $olt);
    }
    if (!isset($onu->olt)) {
        $onu->olt = $olt;
    }

    // ----------------------------------------------------------------------
    // Resolve indexes
    // ----------------------------------------------------------------------
    $interfaceindex = $onu->interfaceindex;
    $onuindex       = $onu->onuindex;

    if (empty($interfaceindex) || empty($onuindex)) {
        try {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes($onu);
        } catch (\Throwable $e) {
            abort(422, "Couldn't determine ONU index and interface index in ZTE OLT!");
        }
    }

    abort_if(empty($interfaceindex) || empty($onuindex), 422,
        "Couldn't fetch required parameters from ONU for unprovision!"
    );

    logger()->info('ZTE unprovision: resolved indexes', [
        'interfaceindex' => $interfaceindex,
        'onuindex'       => $onuindex,
    ]);

    // ----------------------------------------------------------------------
    // Destroy ONU via SNMP
    // ----------------------------------------------------------------------
    $snmpDestroyed = false;
    $snmpError     = null;

    try {
        $this->removeOnt((int) $interfaceindex, (int) $onuindex);
        $snmpDestroyed = true;
        logger()->info('ZTE unprovision: ONU destroyed via SNMP', [
            'interfaceindex' => $interfaceindex,
            'onuindex'       => $onuindex,
        ]);
    } catch (\Throwable $e) {
        $snmpError = $e->getMessage();
        logger()->warning('ZTE unprovision: removeOnt failed', [
            'interfaceindex' => $interfaceindex,
            'onuindex'       => $onuindex,
            'error'          => $snmpError,
        ]);
    }

    // ----------------------------------------------------------------------
    // Cleanup ACS tags (optional)
    // ----------------------------------------------------------------------
    try {
        $genie = new GenieAcs;
        $genie->setTag($onu, 'WAN_SYNC');
        $genie->deleteTag($onu, 'Provisioned');
    } catch (\Throwable $e) {
        logger()->info('ZTE unprovision: GenieACS cleanup failed', [
            'onu'   => $onu->id ?? null,
            'error' => $e->getMessage(),
        ]);
    }

    // ----------------------------------------------------------------------
    // Reset ONU fields locally
    // ----------------------------------------------------------------------
    $onu->fill([
        'service_ports'   => [],
        'vlans'           => [],
        'onuindex'        => null,
        'interfaceindex'  => null,
    ]);
    $onu->saveQuietly();

    logger()->info('ZTE unprovision: completed', [
        'onu_id'        => $onu->id ?? null,
        'snmp_destroy'  => $snmpDestroyed,
        'snmp_error'    => $snmpError,
    ]);

    return [
        'snmp_destroy' => $snmpDestroyed,
        'snmp_error'   => $snmpError,
    ];
}

/**
     * @param  \App\AppModel $onu
     *
     * @return bool
     */
    public function verifySN($onu)
    {
        $interfaceindex = (int)($onu->interfaceindex ?? 0);
        $onuindex       = (int)($onu->onuindex ?? 0);
        $expectedRawSn  = strtoupper((string)($onu->rawsn ?? ''));

        if ($interfaceindex <= 0 || $onuindex <= 0 || $expectedRawSn === '') {
            logger()->warning('ZTE verifySN: missing metadata, allowing unprovision fallback', [
                'interfaceindex' => $interfaceindex,
                'onuindex'       => $onuindex,
                'rawsn'          => $expectedRawSn,
            ]);
            return true;
        }

        $oid = "{$this->mibs['zteGponDeviceOntSn']}.$interfaceindex.$onuindex";

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $hexSn = @snmp2_get($this->host, $this->writeCommunity, $oid, 1000000, 1);
        } catch (\Throwable $e) {
            snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
            logger()->warning('ZTE verifySN: SNMP lookup failed, allowing unprovision', [
                'interfaceindex' => $interfaceindex,
                'onuindex'       => $onuindex,
                'oid'            => $oid,
                'error'          => $e->getMessage(),
            ]);
            return true;
        }
        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        if ($hexSn === false || $hexSn === null) {
            logger()->warning('ZTE verifySN: empty response, allowing unprovision', [
                'interfaceindex' => $interfaceindex,
                'onuindex'       => $onuindex,
                'oid'            => $oid,
            ]);
            return true;
        }

        $snmpSn    = normalizeSnmp($hexSn);
        $snmpRawSn = strtoupper(snToRawSN($snmpSn));

        if ($snmpRawSn === '') {
            logger()->warning('ZTE verifySN: unable to parse SN, allowing unprovision', [
                'interfaceindex' => $interfaceindex,
                'onuindex'       => $onuindex,
                'oid'            => $oid,
                'response'       => $snmpSn,
            ]);
            return true;
        }

        $matches = $expectedRawSn === $snmpRawSn;
        if (!$matches) {
            logger()->warning('ZTE verifySN: mismatch detected', [
                'interfaceindex' => $interfaceindex,
                'onuindex'       => $onuindex,
                'expected'       => $expectedRawSn,
                'device'         => $snmpRawSn,
            ]);
        }

        return $matches;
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
        $onuSerialOid = "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3"; // zxAnGponRmOnuSerialNum
        $catvAdminOid = "1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.1"; // Admin state
        $catvOperOid  = "1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.2"; // Oper state
        $catvSigOid   = "1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.7"; // Signal capability bitmap
        $catvPowerOid = "1.3.6.1.4.1.3902.1082.500.20.2.5.3.1.8"; // Power (dBuW)

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, $onuSerialOid, $timeout, $retry);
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
                $adminState = $this->snmpGetValue($host, $readCommunity, "{$catvAdminOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
                $operState  = $this->snmpGetValue($host, $readCommunity, "{$catvOperOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
                $sigCap     = $this->snmpGetValue($host, $readCommunity, "{$catvSigOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
                $rawPower   = $this->snmpGetValue($host, $readCommunity, "{$catvPowerOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
            } catch (\Throwable $e) {
                continue;
            }

            $adminState = $this->normalizeNumeric($adminState);
            $operState  = $this->normalizeNumeric($operState);
            $sigCap     = $this->normalizeNumeric($sigCap);
            $rawPower   = $this->normalizeNumeric($rawPower);

            if ($adminState === null || $operState === null || $sigCap === null) {
                continue;
            }

            $adminState = (int)$adminState;
            $operState  = (int)$operState;
            $sigCap     = (int)$sigCap;

            $cattv = ($adminState === 1 && $operState === 1 && in_array($sigCap, [2, 4, 6, 8], true)) ? 1 : 0;
            $catTVPower = null;

            if ($cattv === 1 && $rawPower !== null && $rawPower != 2147483647) {
                // Raw value is provided in dBuW; convert to dBm (×100)
                $catTVPower = (int)round((((float)$rawPower) - 30) * 100);
            }

            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "catvstatus" => (int)$cattv,
                "cattvpower" => (int)($catTVPower ?? 0),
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
        $onuSerialOid = "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3";
        $phaseOid     = "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4";
        $reasonOid    = "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.7";

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, $onuSerialOid, $timeout, $retry);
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
            // Prefer vendor-aware resolver; fall back to legacy Huawei bit masks
            try {
                [$shelf_no, $board, $port] = $this->resolveFspFromInterfaceIndex((string)$interfaceindex);
            } catch (\Throwable $e) {
                $shelf_no = ($interfaceindex & bindec('00000001111110000000000000000000')) >> 19;
                $board    = ($interfaceindex & bindec('00000000000001111110000000000000')) >> 13;
                $port     = ($interfaceindex & bindec('00000000000000000001111100000000')) >> 8;
            }
            $interfaceName = sprintf("GPON %s/%s/%s", $shelf_no, $board, $port);

            try {
                $phase  = $this->snmpGetValue($host, $readCommunity, "{$phaseOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
                $reason = $this->snmpGetValue($host, $readCommunity, "{$reasonOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
            } catch (\Throwable $e) {
                continue;
            }

            $phaseNumeric = $this->normalizeNumeric($phase);
            $status = ($phaseNumeric !== null && (int)$phaseNumeric === 4) ? 1 : 0;
            $reasonNumeric = $this->normalizeNumeric($reason);

            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "status" => (int)$status,
                "lastdowncause" => (int)($reasonNumeric ?? 0)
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
        $onuSerialOid = "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3";
        $downCounterOid = "1.3.6.1.4.1.3902.1015.1010.5.5.1.2";
        $upCounterOid   = "1.3.6.1.4.1.3902.1015.1010.5.5.1.17";

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, $onuSerialOid, $timeout, $retry);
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
                $down = $this->snmpGetValue($host, $readCommunity, "{$downCounterOid}.{$onuindex}", $timeout, $retry);
                $up   = $this->snmpGetValue($host, $readCommunity, "{$upCounterOid}.{$onuindex}", $timeout, $retry);
            } catch (\Throwable $e) {
                continue;
            }

            $down = $this->normalizeNumeric($down);
            $up   = $this->normalizeNumeric($up) ?? 0;

            if ($down === null || (int)$down === 0) {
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
        $onuSerialOid = "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3";
        $phaseOid     = "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4";
        $ontSignalOid = "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10";
        $oltSignalOid = "1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2";

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            $result = snmp2_real_walk($host, $readCommunity, $onuSerialOid, $timeout, $retry);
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

            $phase = $this->snmpGetValue($host, $readCommunity, "{$phaseOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
            $phaseNumeric = $this->normalizeNumeric($phase);
            if ($phaseNumeric === null || (int)$phaseNumeric !== 4) {
                continue;
            }

            $rxOntSignal = null;
            $rawOnt = $this->snmpGetValue($host, $readCommunity, "{$ontSignalOid}.{$interfaceindex}.{$onuindex}.1", $timeout, $retry);
            $rawOnt = $this->normalizeNumeric($rawOnt);
            if ($rawOnt !== null && (int)$rawOnt != 2147483647) {
                $v = (int)$rawOnt;
                if ($v >= 32768 && $v <= 65535) {
                    $v -= 65536;
                }
                $rxOntSignal = (int)round((($v * 0.002) - 30.0) * 100);
            }

            $rxOltSignal = null;
            $rawOlt = $this->snmpGetValue($host, $readCommunity, "{$oltSignalOid}.{$interfaceindex}.{$onuindex}", $timeout, $retry);
            $rawOlt = $this->normalizeNumeric($rawOlt);
            if ($rawOlt !== null && (int)$rawOlt != 2147483647) {
                $rxOltSignal = 10000 - (int)floor($rawOlt / -10.0);
            }
            $tags = ['hostname' => $hostname, 'sn' => (string)$sn, 'interfaceindex' => (string)$interfaceindex, 'onuindex' => (string)$onuindex];

            $parsedList = [
                "rxontsignal" => (int)($rxOntSignal ?? 0),
                "rxoltsignal" => (int)($rxOltSignal ?? 0),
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
        if (empty($host)) return null;

        $readCommunity = $olt->snmp_readonly_community;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            // ZTE: per-ONU Serial Number list
            // (replaces Huawei .1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3)
            $result = snmp2_real_walk(
                $host,
                $readCommunity,
                "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3",
                $timeout,
                $retry
            );
        } catch (\Throwable $e) {
            return [];
        }

        foreach ($result as $key => $value) {
            $sn = strtoupper(normalizeSnmp($value));

            // indexes are ...<ifIndex>.<onuIndex>
            $interfaceindex = arrayLastElement($key, 2);
            $onuindex = arrayLastElement($key);

            try {
                // ZTE: ONT fiber distance (meters)
                // (replaces Huawei .2011...46.1.20.<if>.<onu>)
                $ont_distance = @snmp2_get(
                    $host,
                    $readCommunity,
                    "1.3.6.1.4.1.3902.1082.500.10.2.3.10.1.2.".$interfaceindex.".".$onuindex,
                    $timeout,
                    $retry
                );
                $ont_distance = clearSNMPResult($ont_distance);

                // Per-ONU IP config:
                // No public ZTE AN MIB equivalent to Huawei's .2011...49 in the same layout.
                // Leaving empty (safe default). If you have vendor MIB/OIDs, we can plug them in.
                $ipConfigMode = [];  // @snmp2_real_walk(...) for ZTE if available
                $ipConfigInfo = [];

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
        $community = $this->writeCommunity;

        // --- Uptime / OLT name ---
        try {
            $uptime = snmp2_walk($host, $community, $this->mibs['uptime']);
            if ($uptime === false) {
                throw new \Exception("SNMP query failed. Host=$host, Community=$community, OID={$this->mibs['uptime']}");
            }
        } catch (\Throwable $e) {
            abort(422, "SNMP Error: " . $e->getMessage());
        }

        $timetick = Str::between(current($uptime), "(", ")");
        $data['uptime'] = readableSeconds(substr($timetick, 0, -2));

        $oltname = snmp2_walk($host, $community, $this->mibs['oltname']);
        $data['oltname'] = clearSNMPResult(current($oltname));

        // --- ENTITY-MIB descriptions ---
        $entDescrRaw = @snmp2_real_walk($host, $community, $this->mibs['slotDescr']);
        $entDescrClean = clearSNMPResult($entDescrRaw ?: []);
        $entDescr = [];
        foreach ($entDescrClean as $oid => $val) {
            $idx = $this->arrayLastElement($oid);
            $entDescr[(int)$idx] = trim((string)$val);
        }

        // --- ZTE private board tables ---
        // Type
        $boardTypeRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardType']);
        $boardTypeClean = clearSNMPResult($boardTypeRaw ?: []);
        $boardType = [];
        foreach ($boardTypeClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $boardType[$idx] = trim((string)$val);
        }

        // Serial
        $serialRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardSerial']);
        $serialClean = clearSNMPResult($serialRaw ?: []);
        $serial = [];
        foreach ($serialClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $serial[$idx] = trim((string)$val);
        }

        // Software
        $swRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardSw']);
        $swClean = clearSNMPResult($swRaw ?: []);
        $sw = [];
        foreach ($swClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $sw[$idx] = trim((string)$val);
        }

        // Ports (integers)
        $portRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardPorts']);
        $portClean = clearSNMPResult($portRaw ?: []);
        $port = [];
        foreach ($portClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $port[$idx] = (int)$val;
        }

        // --- Online status (raw values) ---
        $statusRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardStatus']);
        $statusClean = clearSNMPResult($statusRaw ?: []);
        $status = [];
        foreach ($statusClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $status[$idx] = (int)$val;
        }

        // --- Operational status (raw values) ---
        $operRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardOperStatus']);
        $operClean = clearSNMPResult($operRaw ?: []);
        $hwOperStatus = [];
        foreach ($operClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $hwOperStatus[$idx] = (int)$val;
        }

        // Processor status
        $procRaw = @snmp2_real_walk($host, $community, $this->mibs['zteBoardProcessor']);
        $procClean = clearSNMPResult($procRaw ?: []);
        $processorstatus = [];
        foreach ($procClean as $oid => $val) {
            $idx = (int)$this->arrayLastElement($oid);
            $processorstatus[$idx] = (int)$val;
        }

        // --- Build cards ---
        $allIdx = array_unique(array_merge(
            array_keys($boardType),
            array_keys($serial),
            array_keys($sw),
            array_keys($port),
            array_keys($status),
            array_keys($hwOperStatus),
            array_keys($processorstatus)
        ));
        sort($allIdx, SORT_NUMERIC);

        foreach ($allIdx as $i) {
            $desc = $entDescr[$i * 10] ?? $entDescr[$i] ?? "-";

                $data['cards'][$i] = [
                'type'             => (string)($boardType[$i] ?? ''),
                'realtype'         => (string)($boardType[$i] ?? ''),
                'port'            => (string)($port[$i] ?? '0'),
                'sw'               => (string)($sw[$i] ?? ''),
                'serialnr'         => (string)($serial[$i] ?? ''),
                'status'           => (string)($status[$i] ?? 'Unknown'),
                'processorstatus'  => (string)($processorstatus[$i] ?? 'Unknown'),
                'hwSlotOperStatus' => (string)($hwOperStatus[$i] ?? 'Unknown'),
                'moduledescription'=> (string)$desc,
                'updated_at'       => (string) now(),
                'slot'             => (string)$i,
            ];
        }

        $data['cards'] = array_values($data['cards'] ?? []);

        $olt->fill(['content.cards' => $data])->saveRelations();
        return $data;
    }
    /**
    * Clean SNMP strings (handles hex, null chars, etc.)
    */
    private function normalizeSnmpString($value)
    {
        if (empty($value)) {
            return '';
        }

        // If hex-like (e.g., "FFFFFFFFFF")
        if (preg_match('/^[0-9A-F]{4,}$/i', $value)) {
            $bin = @hex2bin(preg_replace('/\s+/', '', $value));
            if ($bin !== false && ctype_print($bin)) {
                return trim($bin);
            }
            return strtoupper($value); // fallback: keep hex
        }

        // If binary string with control chars
        if (preg_match('/[\x00-\x1F]/', $value)) {
            return trim(preg_replace('/[\x00-\x1F]/', '', $value));
        }

        return trim($value);
    }
    public function readPon($olt)
    {
        $host = $this->host;
        $community = $this->writeCommunity;

        $data = [];
        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        // ---- Mongo queries (Huawei-style) ----
        $aggregate = [
            ['$match' => [
                'deleted_at' => null,
                '_id' => ['$ne' => 'counter'],
                'created_at' => ['$ne' => null],
                'olt.value' => $olt->id,
            ]],
            [
                '$group' => [
                    "_id" => ["interfaceindex" => '$interfaceindex', 'status' => '$status'],
                    'count' => ['$sum' => 1]
                ]
            ],
        ];
        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, [
            'collation' => ['numericOrdering' => true, 'locale' => 'en_US']
        ])->toArray());

        $list = [];
        foreach ($results as $result) {
            $interfaceindex = $result['id']['interfaceindex'] ?? null;
            if (empty($interfaceindex)) continue;
            $status = $result['id']['status'] ?? null;
            if ($status == 1) {
                $list[$interfaceindex]['online'] = ($list[$interfaceindex]['online'] ?? 0) + $result['count'];
            } elseif ($status == 2) {
                $list[$interfaceindex]['offline'] = ($list[$interfaceindex]['offline'] ?? 0) + $result['count'];
            }
        }

        $aggregate = [
            ['$match' => [
                'deleted_at' => null,
                '_id' => ['$ne' => 'counter'],
                'created_at' => ['$ne' => null],
                'status' => 2,
                'olt.value' => $olt->id,
            ]],
            [
                '$group' => [
                    "_id" => ["interfaceindex" => '$interfaceindex', 'lastdowncause' => '$lastdowncause'],
                    'count' => ['$sum' => 1]
                ]
            ],
        ];
        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, [
            'collation' => ['numericOrdering' => true, 'locale' => 'en_US']
        ])->toArray());

        foreach ($results as $result) {
            $interfaceindex = $result['id']['interfaceindex'] ?? null;
            if (empty($interfaceindex)) continue;
            $lastdowncause = $result['id']['lastdowncause'] ?? null;
            $list[$interfaceindex]['lastdowncause'][$lastdowncause] =
                ($list[$interfaceindex]['lastdowncause'][$lastdowncause] ?? 0) + $result['count'];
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
        $results = cast_mongo_types(mongoCollection('internet/onu')->aggregate($aggregate, [
            'collation' => ['numericOrdering' => true, 'locale' => 'en_US']
        ])->toArray());

        foreach ($results as $result) {
            $interfaceindex = $result['id'] ?? null;
            if (empty($interfaceindex)) continue;
            $list[$interfaceindex]['avg_rxontsignal'] = $result['rxontsignal'];
        }

        // ---- SNMP walk for ifType ----
        try {
            $result = snmp2_real_walk($host, $community, $this->mibs['iftype'], 2000000, 3);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check IP and community!");
        }
        $result = clearSNMPResult($result);

        foreach ($result as $key => $value) {
            $theindex = arrayLastElement($key);
            if ($value != "250") continue; // only GPON ports

            // ifName gives full string (e.g. gpon_1/1/5)
            $description = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['ifName'].".".$theindex));

            // Slot = middle number (1/slot/port)
            $slot = Str::between($description, "1/", "/");

            // Port = last number after last slash
            $port = (string) Str::afterLast($description, "/");

            // Alias
            $alias = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['ifAlias'].".".$theindex));

            // Admin + Oper status
            $adminstatus = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['adminstatus'].".".$theindex));
            $ponstatus   = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['ponstatus'].".".$theindex));

            // Ranges + TxPower
            $rangemin = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['zteRangemin'].".".$theindex));
            $rangemax = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['zteRangemax'].".".$theindex));
            // TxPower normalization
            $rawTx = @snmp2_get($host, $community, $this->mibs['zteTxpower'].".".$theindex);

            // extract signed integer from SNMP string
            if (preg_match('/-?\d+/', $rawTx, $m)) {
                $tx = (int)$m[0];
            } else {
                $tx = null;
            }

            $txpower = ($tx !== null && $tx != 2147483647)
                ? round($tx / 10, 2)   // because units = 0.001 dBm
                : "N/A";

            // ONU qty
            //$onu_qty_in_interface = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['zteOnuQty'].".".$theindex));
            $onu_qty_in_interface = $this->getZteOnuCount($theindex);

            // Uptime
            $ponuptime = clearSNMPResult(@snmp2_get($host, $community, $this->mibs['ponuptime'].".".$theindex));
            $ponuptime = Str::between($ponuptime, "(", ")");
            $ponuptime = readableSeconds(substr($ponuptime, 0, -2));

            $clients = $list[$theindex] ?? [];

            $data[] = [
                "index"               => (string) $theindex,
                "slot"                => (string) $slot,
                "port"                => $port,
                "type"                => "GPON",
                "adminstatus"         => (string) $adminstatus,
                "status"              => (string) $ponstatus,
                "onu"                 => 0,
                "averagesignal"       => 0,
                "description"         => $description,
                "alias"               => $alias,
                "rangemin"            => (string) $rangemin,
                "rangemax"            => (string) $rangemax,
                "txpower"             => (string) $txpower,
                "ponuptime"           => (string) $ponuptime,
                "total_online"        => (int) ($clients['online'] ?? 0),
                "total_offline"       => (int) ($clients['offline'] ?? 0),
                "lastdowncause"       => $clients['lastdowncause'] ?? [],
                "avg_rxontsignal"     => $clients['avg_rxontsignal'] ?? 0,
                "onu_qty_in_interface"=> $onu_qty_in_interface,
                "updated_at"          => (string) now()
            ];
        }

        $olt->fill(['content.pon' => $data])->saveRelations();
        return $data;
    }

    public function readUplink($olt)
    {
    $host = $this->host;
    $writeCommunity = $this->writeCommunity;

    $taggedVlans = $this->readuplinks(); // ← VLAN map

    snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
    snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

    $data = [];

    try {
        $result = snmp2_real_walk($host, $writeCommunity, $this->mibs['iftype'], 2000000, 3);
    } catch (\Throwable $e) {
        abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
    }

    foreach ($result as $key => $value) {
        $value = clearSNMPResult($value);
        $theindex = arrayLastElement($key);

        // For ZTE uplinks, Ethernet = ifType 6, 117, 118 etc. Adjust as needed
        if (!in_array($value, ["6", "117", "118"])) continue;

        $uplinkport  = clearSNMPResult(@snmp2_get($host, $writeCommunity, $this->mibs["ifName"] . "." . $theindex));
        if (Str::contains(strtolower($uplinkport), "meth")) continue;

        $description = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ifdescr"] . "." . $theindex));
        $adminstatus = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["adminstatus"] . "." . $theindex));
        $operstatus  = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ponstatus"] . "." . $theindex));
        $copper      = clearSNMPResult(@snmp2_get($host, $writeCommunity, $this->mibs["zteuplinktype"] . "." . $theindex));
        $ifalias     = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["ifalias"] . "." . $theindex));
        $mtu         = clearSNMPResult(snmp2_get($host, $writeCommunity, $this->mibs["uplinkmtu"] . "." . $theindex));

        // --- Normalize VLAN list ---
        $rawVlans = $taggedVlans[$theindex] ?? [];

        if (is_string($rawVlans)) {
            $rawVlans = array_filter(array_map('trim', explode(',', $rawVlans)), function ($v) {
                return $v !== '';
            });
        }

        if (!is_array($rawVlans)) {
            $rawVlans = [];
        }

        // 🚀 Ensure at least one VLAN is always present
        if (empty($rawVlans)) {
            $rawVlans = [1];
        }

        // 🔑 Normalize all VLANs to integers
        $rawVlans = array_map('intval', $rawVlans);

        // --- Map uplink type codes for frontend compatibility ---
        if ($copper === "3") {
            $copper = "-1";
        } elseif ($copper === "4") {
            $copper = "3";
        }

        $data[] = [
            "index"       => $theindex,
            "uplinkport"  => $uplinkport,
            "description" => $description,
            "adminstatus" => $adminstatus,
            "operstatus"  => $operstatus,
            "type"        => $copper,
            "ifalias"     => $ifalias,
            "mtu"         => $mtu,
            "taggedVlans" => array_map('intval', $taggedVlans[$theindex] ?? [1]),
            "updated_at"  => (string) now()
        ];
    }

    $olt->fill([
        'content.uplink' => $data
    ])->saveRelations();

    return $data;
    }
    /**
     * @throws \Throwable
     */
    public function oltCreated($olt)
    {
        $telnetPort = $olt->telnet_port ? $olt->telnet_port : 23;
        $file = storage_path('Telnet/configureHuaweiGlobalConfig.sh');
        $cmd = implode(' ', array_map('escapeshellarg', [
            $file,
            $olt->olt_ip,
            $telnetPort,
            $olt->telnet_username,
            $olt->telnet_password,
            $olt->snmp_readonly_community,
            $olt->snmp_readwrite_community,
        ]));
        exec($cmd);

        $configurations = $olt->configurations ?? [];

        $configurations['dbaProfile'] = [];
        $configurations['dbaProfile'][] = $this->createDbaProfiles();

        $configurations['tr069OltProfiles'] = array_values($configurations['tr069OltProfiles'] ?? []);
        $defaultTr069ProfileName = 'AlbismartTr069';
        $existingTr069 = collect($configurations['tr069OltProfiles'])
            ->firstWhere('profileNameTr069', $defaultTr069ProfileName);

        if (!$existingTr069) {
            $defaultTr069Ip = $olt->default_ip_tr069
                ?: $olt->olt_ip
                ?: null;

            $configurations['tr069OltProfiles'][] = $this->createTR069OltProfiles(
                $defaultTr069ProfileName,
                $defaultTr069Ip
            );
        }
       $this->olt = $olt;
       $products = model('warehouse/products')->noCounter()->where('created_at', '!=', null)->where('tags', 'ONU')->get();
       $configurations['srvProfileOnt'] = [];
       foreach ($products as $product) {
           $onu_type = $product->integrations['internet']['onu_type'] ?? [];
           if (empty($onu_type)) continue;
           $configurations['srvProfileOnt'][] = $this->createSrvProfileOnt($product->model, $onu_type['voip_port'], $onu_type['ethernet_port'], $onu_type['catv']);
       }
       //
       // create default 1G
       $configurations['ipTrafficTable'] = [];
       $configurations['ipTrafficTable'][] = $this->createIpTrafficTables();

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

	public function confirmCards($frame = 0)
		{
		// $session = new SNMP(SNMP::VERSION_2C, $this->host, $this->writeCommunity);
		//
		// $array = @$session->walk($this->mibs['hwSlotOperStatus']) ?: [];
		//
		// foreach ((array) $array as $key => $value) {
		//     if ($value != 5) continue;
		//     $key = $this->arrayLastElement($key);
		//     @$session->set("{$this->mibs['hwSlotAdminStatus']}.$frame.$key", 'i', 5);
		// }
		//
		// $session->close();

			return true;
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
        return $vlans;
    }


    public function createOneIpTrafficTable()
    {
        return null;
    }
}
