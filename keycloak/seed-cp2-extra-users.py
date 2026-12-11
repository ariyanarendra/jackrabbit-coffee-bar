import fcntl
import json
import secrets
import sys
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen


BASE = "http://localhost:8092"
REALM = f"{BASE}/admin/realms/jackrabbit"
ACCOUNTS = (
    ("melan", "Melan", "kasir", "CP2_MELAN_PASSWORD"),
    ("mina", "Mina", None, "CP2_MINA_PASSWORD"),
    ("petugas-demo", "Petugas", "petugas-operasional", "CP2_PETUGAS_PASSWORD"),
)


def read_config():
    with Path(".env.cp2").open("r+", encoding="utf-8") as file:
        fcntl.flock(file, fcntl.LOCK_EX)
        contents = file.read()
        config = dict(
            line.split("=", 1)
            for line in contents.splitlines()
            if "=" in line and not line.lstrip().startswith("#")
        )
        additions = []
        for _, _, _, variable in ACCOUNTS:
            if variable not in config:
                config[variable] = f"Cp2-{secrets.token_hex(6)}!"
                additions.append(f"{variable}={config[variable]}\n")
        if additions:
            if contents and not contents.endswith("\n"):
                file.write("\n")
            file.writelines(additions)
    return config


def provision(config):
    form = urlencode({
        "grant_type": "client_credentials",
        "client_id": "penyedia-akun",
        "client_secret": config["JACKRABBIT_PENYEDIA_AKUN_SECRET"],
    }).encode()
    with urlopen(f"{BASE}/realms/jackrabbit/protocol/openid-connect/token", data=form, timeout=10) as response:
        token = json.load(response)["access_token"]

    headers = {"Authorization": f"Bearer {token}", "Content-Type": "application/json"}

    def admin(path, payload=None):
        body = json.dumps(payload).encode() if payload is not None else None
        with urlopen(Request(REALM + path, data=body, headers=headers), timeout=10) as response:
            result = response.read()
            return json.loads(result) if result else None

    for username, name, role, variable in ACCOUNTS:
        email = f"{username}@cp2.jackrabbit.test"
        lookup = "/users?" + urlencode({"username": username, "exact": "true"})
        users = admin(lookup)
        if not users:
            try:
                admin("/users", {
                    "username": username,
                    "firstName": name,
                    "lastName": "Jackrabbit",
                    "email": email,
                    "emailVerified": True,
                    "enabled": True,
                    "credentials": [{"type": "password", "value": config[variable], "temporary": False}],
                })
            except HTTPError as error:
                if error.code != 409:
                    raise
            users = admin(lookup)

        if len(users) != 1 or users[0].get("email") != email:
            raise RuntimeError(f"Nama akun {username} sudah dipakai oleh akun lain atau gagal dibuat.")
        user = users[0]
        if role and user.get("enabled"):
            mapping = f"/users/{user['id']}/role-mappings/realm"
            current_roles = admin(mapping)
            if not any(item["name"] == role for item in current_roles):
                admin(mapping, [admin(f"/roles/{role}")])
        print(f"Akun uji CP2 tersedia: {username}")


try:
    settings = read_config()
    if sys.argv[1:] == ["akun"]:
        for username, _, role, variable in ACCOUNTS:
            print(f"{username} ({role or 'pegawai tanpa izin transaksi'}): {settings[variable]}")
    else:
        provision(settings)
except HTTPError as error:
    sys.exit(f"Penyiapan akun tambahan CP2 ditolak Keycloak (HTTP {error.code}).")
except URLError:
    sys.exit("Keycloak CP2 tidak dapat dihubungi untuk menyiapkan akun tambahan.")
except (KeyError, RuntimeError) as error:
    sys.exit(f"Penyiapan akun tambahan CP2 gagal: {error}")
