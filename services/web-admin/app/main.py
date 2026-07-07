import logging
import secrets
from typing import Annotated

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(name)s %(levelname)s %(message)s")

from fastapi import Depends, FastAPI, Form, HTTPException, Request, status
from fastapi.responses import HTMLResponse
from fastapi.security import HTTPBasic, HTTPBasicCredentials
from fastapi.staticfiles import StaticFiles
from fastapi.templating import Jinja2Templates
from pydantic import ValidationError

from app.config import Settings, get_settings
from app.inventory import ClickHouseInventoryWriter, get_inventory_writer
from app.models import DeviceOnboardingRequest, SnmpProbeRequest, parse_tags, split_csv
from app.snmp_probe import SnmpProbeClient, SnmpProbeError, get_snmp_probe_client
from app.zabbix import ZabbixClient, ZabbixApiError, get_zabbix_client
from app.librenms import LibreNMSClient, LibreNMSApiError, get_librenms_client


app = FastAPI(title="Netpulse Web Admin", version="0.1.0")
security = HTTPBasic()
templates = Jinja2Templates(directory="app/templates")
app.mount("/static", StaticFiles(directory="app/static"), name="static")


def require_admin(
    credentials: Annotated[HTTPBasicCredentials, Depends(security)],
    settings: Settings = Depends(get_settings),
) -> str:
    username_ok = secrets.compare_digest(credentials.username, settings.admin_username)
    password_ok = secrets.compare_digest(credentials.password, settings.admin_password)
    if not username_ok or not password_ok:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="invalid admin credentials",
            headers={"WWW-Authenticate": "Basic"},
        )
    return credentials.username


def zabbix_client_dependency(settings: Settings = Depends(get_settings)) -> ZabbixClient:
    return get_zabbix_client(settings)


def inventory_writer_dependency(settings: Settings = Depends(get_settings)) -> ClickHouseInventoryWriter:
    return get_inventory_writer(settings)


def snmp_probe_dependency() -> SnmpProbeClient:
    return get_snmp_probe_client()


def librenms_client_dependency(settings: Settings = Depends(get_settings)) -> LibreNMSClient:
    return get_librenms_client(settings)


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.get("/", response_class=HTMLResponse)
def index(
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
) -> HTMLResponse:
    return templates.TemplateResponse(
        request,
        "index.html",
        {
            "settings": settings,
            "active": "home",
        },
    )


@app.get("/devices/new", response_class=HTMLResponse)
def new_device(
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
) -> HTMLResponse:
    return templates.TemplateResponse(
        request,
        "probe_form.html",
        {
            "settings": settings,
            "active": "add-device",
            "errors": [],
            "form": {},
        },
    )


@app.post("/devices/probe", response_class=HTMLResponse)
def probe_device(
    request: Request,
    mgmt_address: Annotated[str, Form()],
    snmp_port: Annotated[int, Form()] = 161,
    snmp_version: Annotated[str, Form()] = "2c",
    snmp_community: Annotated[str, Form()] = "",
    snmpv3_security_name: Annotated[str, Form()] = "",
    snmpv3_security_level: Annotated[str, Form()] = "noAuthNoPriv",
    snmpv3_auth_protocol: Annotated[str, Form()] = "SHA256",
    snmpv3_auth_passphrase: Annotated[str, Form()] = "",
    snmpv3_priv_protocol: Annotated[str, Form()] = "AES128",
    snmpv3_priv_passphrase: Annotated[str, Form()] = "",
    snmpv3_context_name: Annotated[str, Form()] = "",
    monitoring_system: Annotated[str, Form()] = "both",
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    zabbix_client: ZabbixClient = Depends(zabbix_client_dependency),
    probe_client: SnmpProbeClient = Depends(snmp_probe_dependency),
) -> HTMLResponse:
    form = {
        "mgmt_address": mgmt_address,
        "snmp_port": snmp_port,
        "snmp_version": snmp_version,
        "monitoring_system": monitoring_system,
    }
    try:
        probe_request = SnmpProbeRequest(
            mgmt_address=mgmt_address,
            snmp_port=snmp_port,
            snmp_version=snmp_version,
            snmp_community=snmp_community,
            snmpv3_security_name=snmpv3_security_name,
            snmpv3_security_level=snmpv3_security_level,
            snmpv3_auth_protocol=snmpv3_auth_protocol,
            snmpv3_auth_passphrase=snmpv3_auth_passphrase,
            snmpv3_priv_protocol=snmpv3_priv_protocol,
            snmpv3_priv_passphrase=snmpv3_priv_passphrase,
            snmpv3_context_name=snmpv3_context_name,
        )
        probe = probe_client.probe(probe_request)
        use_zabbix = monitoring_system in ("zabbix", "both")
        if use_zabbix:
            suggested_templates = zabbix_client.suggest_templates(probe)
            template_options = zabbix_client.list_templates(limit=500)
        else:
            suggested_templates = []
            template_options = []
    except (ValidationError, SnmpProbeError, ZabbixApiError, Exception) as exc:
        return templates.TemplateResponse(
            request,
            "probe_form.html",
            {"settings": settings, "active": "add-device", "errors": [str(exc)], "form": form},
            status_code=422,
        )

    host_name = probe.sys_name or mgmt_address.replace(".", "-").replace(":", "-")
    config_form = {
        "host_name": host_name,
        "visible_name": probe.sys_name or host_name,
        "mgmt_address": mgmt_address,
        "snmp_port": snmp_port,
        "snmp_version": snmp_version,
        "snmp_community": snmp_community,
        "snmpv3_security_name": snmpv3_security_name,
        "snmpv3_security_level": snmpv3_security_level,
        "snmpv3_auth_protocol": snmpv3_auth_protocol,
        "snmpv3_auth_passphrase": snmpv3_auth_passphrase,
        "snmpv3_priv_protocol": snmpv3_priv_protocol,
        "snmpv3_priv_passphrase": snmpv3_priv_passphrase,
        "snmpv3_context_name": snmpv3_context_name,
        "sys_name": probe.sys_name,
        "sys_descr": probe.sys_descr,
        "sys_object_id": probe.sys_object_id,
        "vendor": probe.vendor,
        "model": probe.model,
        "device_version": probe.device_version,
        "device_type": probe.device_type,
        "role": probe.role,
        "zabbix_groups": probe.role.replace("_", " ").title() if probe.role else "Network Devices",
        "zabbix_templates": "",
        "template_suggestions": ", ".join(suggested_templates),
        "tags": "",
        "monitoring_system": monitoring_system,
    }
    return templates.TemplateResponse(
        request,
        "device_form.html",
        {
            "settings": settings,
            "active": "add-device",
            "errors": [],
            "success": None,
            "warning": None,
            "form": config_form,
            "template_options": template_options,
            "suggested_templates": suggested_templates,
            "selected_templates": [],
            "mode": "create",
        },
    )


@app.get("/devices", response_class=HTMLResponse)
def list_devices(
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
) -> HTMLResponse:
    error = None
    devices = []
    try:
        devices = inventory_writer.list_devices()
    except Exception as exc:
        error = str(exc)

    return templates.TemplateResponse(
        request,
        "device_list.html",
        {
            "settings": settings,
            "active": "devices",
            "devices": devices,
            "error": error,
        },
    )


@app.get("/devices/{host_name}/edit", response_class=HTMLResponse)
def edit_device(
    host_name: str,
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    zabbix_client: ZabbixClient = Depends(zabbix_client_dependency),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
) -> HTMLResponse:
    snapshot = inventory_writer.get_device_config(host_name)
    if snapshot is None:
        raise HTTPException(status_code=404, detail="device not found")
    form = snapshot.model_dump()
    form["zabbix_groups"] = ", ".join(snapshot.zabbix_groups)
    form["zabbix_templates"] = ", ".join(snapshot.zabbix_templates)
    form["template_suggestions"] = ", ".join(snapshot.template_suggestions)
    form["tags"] = ", ".join(f"{key}={value}" for key, value in snapshot.tags.items())
    return templates.TemplateResponse(
        request,
        "device_form.html",
        {
            "settings": settings,
            "active": "devices",
            "errors": [],
            "success": None,
            "warning": "SNMP credentials are not stored. Enter them again only if the SNMP interface credentials should be updated.",
            "form": form,
            "template_options": zabbix_client.list_templates(limit=500),
            "suggested_templates": snapshot.template_suggestions,
            "selected_templates": snapshot.zabbix_templates,
            "mode": "edit",
        },
    )


@app.post("/devices", response_class=HTMLResponse)
def create_device(
    request: Request,
    host_name: Annotated[str, Form()],
    mgmt_address: Annotated[str, Form()],
    visible_name: Annotated[str, Form()] = "",
    snmp_port: Annotated[int, Form()] = 161,
    snmp_version: Annotated[str, Form()] = "2c",
    snmp_community: Annotated[str, Form()] = "",
    snmpv3_security_name: Annotated[str, Form()] = "",
    snmpv3_security_level: Annotated[str, Form()] = "noAuthNoPriv",
    snmpv3_auth_protocol: Annotated[str, Form()] = "SHA256",
    snmpv3_auth_passphrase: Annotated[str, Form()] = "",
    snmpv3_priv_protocol: Annotated[str, Form()] = "AES128",
    snmpv3_priv_passphrase: Annotated[str, Form()] = "",
    snmpv3_context_name: Annotated[str, Form()] = "",
    sys_name: Annotated[str, Form()] = "",
    sys_descr: Annotated[str, Form()] = "",
    sys_object_id: Annotated[str, Form()] = "",
    vendor: Annotated[str, Form()] = "",
    model: Annotated[str, Form()] = "",
    device_version: Annotated[str, Form()] = "",
    device_type: Annotated[str, Form()] = "network",
    role: Annotated[str, Form()] = "",
    site: Annotated[str, Form()] = "",
    pop: Annotated[str, Form()] = "",
    zabbix_groups: Annotated[str, Form()] = "",
    zabbix_templates: Annotated[str, Form()] = "",
    template_suggestions: Annotated[str, Form()] = "",
    tags: Annotated[str, Form()] = "",
    monitoring_system: Annotated[str, Form()] = "both",
    created_by: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    zabbix_client: ZabbixClient = Depends(zabbix_client_dependency),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
    librenms_client: LibreNMSClient = Depends(librenms_client_dependency),
) -> HTMLResponse:
    form_data = {
        "host_name": host_name,
        "visible_name": visible_name,
        "mgmt_address": mgmt_address,
        "snmp_port": snmp_port,
        "snmp_version": snmp_version,
        "vendor": vendor,
        "model": model,
        "device_version": device_version,
        "sys_name": sys_name,
        "sys_descr": sys_descr,
        "sys_object_id": sys_object_id,
        "device_type": device_type,
        "role": role,
        "site": site,
        "pop": pop,
        "zabbix_groups": zabbix_groups,
        "zabbix_templates": zabbix_templates,
        "template_suggestions": template_suggestions,
        "tags": tags,
        "monitoring_system": monitoring_system,
    }
    use_zabbix = monitoring_system in ("zabbix", "both")
    use_librenms = monitoring_system in ("librenms", "both")

    try:
        device = DeviceOnboardingRequest(
            host_name=host_name,
            visible_name=visible_name,
            mgmt_address=mgmt_address,
            snmp_port=snmp_port,
            snmp_version=snmp_version,
            snmp_community=snmp_community,
            snmpv3_security_name=snmpv3_security_name,
            snmpv3_security_level=snmpv3_security_level,
            snmpv3_auth_protocol=snmpv3_auth_protocol,
            snmpv3_auth_passphrase=snmpv3_auth_passphrase,
            snmpv3_priv_protocol=snmpv3_priv_protocol,
            snmpv3_priv_passphrase=snmpv3_priv_passphrase,
            snmpv3_context_name=snmpv3_context_name,
            vendor=vendor,
            model=model,
            device_version=device_version,
            sys_name=sys_name,
            sys_descr=sys_descr,
            sys_object_id=sys_object_id,
            device_type=device_type,
            role=role,
            site=site,
            pop=pop,
            zabbix_groups=split_csv(zabbix_groups),
            zabbix_templates=split_csv(zabbix_templates),
            tags=parse_tags(tags),
        )
    except ValidationError as exc:
        return templates.TemplateResponse(
            request,
            "device_form.html",
            {
                "settings": settings,
                "active": "add-device",
                "errors": [error["msg"] for error in exc.errors()],
                "success": None,
                "warning": None,
                "form": form_data,
                "template_options": safe_template_list(zabbix_client) if use_zabbix else [],
                "suggested_templates": split_csv(template_suggestions) if use_zabbix else [],
                "selected_templates": split_csv(zabbix_templates) if use_zabbix else [],
                "mode": "create",
            },
            status_code=422,
        )

    def _error_response(errors: list[str]):
        return templates.TemplateResponse(
            request,
            "device_form.html",
            {
                "settings": settings,
                "active": "add-device",
                "errors": errors,
                "success": None,
                "warning": None,
                "form": form_data,
                "template_options": safe_template_list(zabbix_client) if use_zabbix else [],
                "suggested_templates": split_csv(template_suggestions) if use_zabbix else [],
                "selected_templates": split_csv(zabbix_templates) if use_zabbix else [],
                "mode": "create",
            },
        )

    warning = None
    success_parts: list[str] = []
    zabbix_host_id = 0

    # ── Zabbix ────────────────────────────────────────────────────────────
    if use_zabbix:
        try:
            zabbix_host_id = int(zabbix_client.create_host(device))
            success_parts.append(f"Created Zabbix host {device.host_name} (ID {zabbix_host_id})")
        except (ZabbixApiError, HTTPException, Exception) as exc:
            try:
                inventory_writer.record_onboarding(device, 0, "failed", str(exc), created_by)
            except Exception:
                pass
            return _error_response([str(exc)])

    # ── LibreNMS ──────────────────────────────────────────────────────────
    if use_librenms:
        try:
            v3_authlevel_map = {"noAuthNoPriv": "noAuthNoPriv", "authNoPriv": "authNoPriv", "authPriv": "authPriv"}
            librenms_client.add_device(
                hostname=device.mgmt_address,
                snmp_version=device.snmp_version.value,
                community=device.snmp_community,
                port=device.snmp_port,
                display=device.display_name,
                authlevel=v3_authlevel_map.get(device.snmpv3_security_level.value, ""),
                authname=device.snmpv3_security_name,
                authpass=device.snmpv3_auth_passphrase,
                authalgo=device.snmpv3_auth_protocol,
                cryptopass=device.snmpv3_priv_passphrase,
                cryptoalgo=device.snmpv3_priv_protocol,
            )
            success_parts.append("Added to LibreNMS")
        except LibreNMSApiError as exc:
            librenms_warn = f"LibreNMS add failed: {exc}"
            if use_zabbix:
                warning = f"{warning}; {librenms_warn}" if warning else librenms_warn
            else:
                try:
                    inventory_writer.record_onboarding(device, 0, "failed", str(exc), created_by)
                except Exception:
                    pass
                return _error_response([librenms_warn])

    # ── Audit ─────────────────────────────────────────────────────────────
    try:
        inventory_writer.record_onboarding(device, zabbix_host_id, "created", "", created_by)
    except Exception as exc:
        audit_warn = f"ClickHouse audit insert failed: {exc}"
        warning = f"{warning}; {audit_warn}" if warning else audit_warn

    return templates.TemplateResponse(
        request,
        "device_form.html",
        {
            "settings": settings,
            "active": "add-device",
            "errors": [],
            "success": ". ".join(success_parts) + ".",
            "warning": warning,
            "form": {},
            "template_options": safe_template_list(zabbix_client) if use_zabbix else [],
            "suggested_templates": [],
            "selected_templates": [],
            "mode": "create",
        },
    )


@app.post("/devices/{host_name}/delete", response_class=HTMLResponse)
def delete_device(
    host_name: str,
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    zabbix_client: ZabbixClient = Depends(zabbix_client_dependency),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
    librenms_client: LibreNMSClient = Depends(librenms_client_dependency),
) -> HTMLResponse:
    errors: list[str] = []
    zabbix_deleted = False
    try:
        host = zabbix_client.get_host_by_name(host_name)
        if host:
            zabbix_client.delete_host(str(host["hostid"]))
            zabbix_deleted = True
    except (ZabbixApiError, Exception) as exc:
        errors.append(f"Zabbix delete failed: {exc}")

    # Also delete from LibreNMS using mgmt_address
    if settings.librenms_api_token:
        try:
            snapshot = inventory_writer.get_device_config(host_name)
            if snapshot and snapshot.mgmt_address:
                librenms_client.delete_device(snapshot.mgmt_address)
        except Exception as exc:
            errors.append(f"LibreNMS delete failed: {exc}")

    try:
        inventory_writer.delete_device(host_name)
    except Exception as exc:
        errors.append(f"ClickHouse delete failed: {exc}")

    if errors:
        devices = []
        try:
            devices = inventory_writer.list_devices()
        except Exception:
            pass
        return templates.TemplateResponse(
            request,
            "device_list.html",
            {"settings": settings, "active": "devices", "devices": devices, "error": "; ".join(errors)},
        )

    from fastapi.responses import RedirectResponse
    return RedirectResponse(url="/devices", status_code=303)


def safe_template_list(zabbix_client: ZabbixClient) -> list[str]:
    try:
        return zabbix_client.list_templates(limit=500)
    except Exception:
        return []


# ── MTR Destinations ─────────────────────────────────────────────────────────

@app.get("/mtr", response_class=HTMLResponse)
def mtr_destinations(
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
) -> HTMLResponse:
    error = None
    destinations = []
    try:
        destinations = inventory_writer.list_mtr_destinations()
    except Exception as exc:
        error = str(exc)

    return templates.TemplateResponse(
        request,
        "mtr_destinations.html",
        {
            "settings": settings,
            "active": "mtr",
            "destinations": destinations,
            "error": error,
        },
    )


@app.post("/mtr", response_class=HTMLResponse)
def add_mtr_destination(
    request: Request,
    target: Annotated[str, Form()],
    description: Annotated[str, Form()] = "",
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
) -> HTMLResponse:
    target = target.strip()
    description = description.strip()
    if not target:
        return templates.TemplateResponse(
            request,
            "mtr_destinations.html",
            {
                "settings": settings,
                "active": "mtr",
                "destinations": inventory_writer.list_mtr_destinations(),
                "error": "Target is required.",
            },
            status_code=422,
        )

    try:
        inventory_writer.add_mtr_destination(target, description)
    except Exception as exc:
        return templates.TemplateResponse(
            request,
            "mtr_destinations.html",
            {
                "settings": settings,
                "active": "mtr",
                "destinations": inventory_writer.list_mtr_destinations(),
                "error": str(exc),
            },
        )

    from fastapi.responses import RedirectResponse
    return RedirectResponse(url="/mtr", status_code=303)


@app.post("/mtr/{target}/delete", response_class=HTMLResponse)
def delete_mtr_destination(
    target: str,
    request: Request,
    _: str = Depends(require_admin),
    settings: Settings = Depends(get_settings),
    inventory_writer: ClickHouseInventoryWriter = Depends(inventory_writer_dependency),
) -> HTMLResponse:
    try:
        inventory_writer.delete_mtr_destination(target)
    except Exception as exc:
        return templates.TemplateResponse(
            request,
            "mtr_destinations.html",
            {
                "settings": settings,
                "active": "mtr",
                "destinations": inventory_writer.list_mtr_destinations(),
                "error": str(exc),
            },
        )

    from fastapi.responses import RedirectResponse
    return RedirectResponse(url="/mtr", status_code=303)
