#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "$0")"

python3 - "$@" <<'PY'
import json
import sys
from getpass import getpass
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

if len(sys.argv) != 5 or sys.argv[4] not in {"kasir", "pemilik"}:
    sys.exit("Format: buat-akun.sh USERNAME NAMA_DEPAN NAMA_BELAKANG PERAN")

_, username, depan, belakang, peran = sys.argv
base = "http://localhost:8089"
admin = f"{base}/admin/realms/jackrabbit"
config = dict(
    baris.split("=", 1)
    for baris in Path(".env").read_text().splitlines()
    if "=" in baris and not baris.lstrip().startswith("#")
)
secret = config.get("JACKRABBIT_PENYEDIA_AKUN_SECRET")
if not secret:
    sys.exit("Secret klien penyedia-akun belum ada di .env.")

token_form = urlencode({
    "grant_type": "client_credentials",
    "client_id": "penyedia-akun",
    "client_secret": secret,
}).encode()

langkah = "mengambil token penyedia-akun"
try:
    with urlopen(
        f"{base}/realms/jackrabbit/protocol/openid-connect/token",
        data=token_form,
        timeout=10,
    ) as response:
        token = json.load(response)["access_token"]

    def admin_request(path, payload=None):
        return urlopen(
            Request(
                admin + path,
                data=None if payload is None else json.dumps(payload).encode(),
                headers={
                    "Authorization": f"Bearer {token}",
                    "Content-Type": "application/json",
                },
            ),
            timeout=10,
        )

    langkah = "mencari peran"
    with admin_request(f"/roles/{peran}") as response:
        role = json.load(response)

    password = getpass(f"Kata sandi sementara untuk {username}: ")
    if not password:
        sys.exit("Kata sandi sementara wajib diisi.")

    langkah = "membuat akun"
    with admin_request("/users", {
        "username": username,
        "firstName": depan,
        "lastName": belakang,
        "email": f"{username}@jackrabbit.test",
        "emailVerified": True,
        "enabled": True,
        "credentials": [
            {"type": "password", "value": password, "temporary": True}
        ],
    }) as response:
        user_id = response.headers["Location"].rstrip("/").split("/")[-1]
        print(f"Akun {username} dibuat (HTTP {response.status}).")

    langkah = "memberikan peran"
    with admin_request(f"/users/{user_id}/role-mappings/realm", [role]) as response:
        print(f"Peran {peran} diberikan ke {username} (HTTP {response.status}).")
except HTTPError as error:
    sys.exit(f"Gagal {langkah} untuk {username} (HTTP {error.code}).")
except URLError:
    sys.exit(f"Koneksi ke Keycloak gagal saat {langkah}.")
PY
