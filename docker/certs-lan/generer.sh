#!/bin/sh
# Certificat du serveur de développement pour une adresse du réseau local (essai de la caméra sur téléphone, F26).
# Lancé par « make https-mobile IP=… », dans le conteneur node : rien n'est installé sur le poste.
# L'autorité ne vit que le temps de signer : sa clé est supprimée, le certificat installé sur le téléphone ne
# peut donc plus rien signer d'autre.
set -eu
cd "$(dirname "$0")"
ip=${1:?"adresse IP du poste attendue, par exemple 192.168.1.20"}
trap 'rm -f ca.key ca.srl dev.csr dev.ext' EXIT

openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 30 \
    -subj "/CN=AQOJ developpement $ip" \
    -addext "basicConstraints=critical,CA:TRUE,pathlen:0" -addext "keyUsage=critical,keyCertSign" \
    -keyout ca.key -out ca.crt
openssl req -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -subj "/CN=$ip" -keyout dev.key -out dev.csr
printf 'subjectAltName=IP:%s\nbasicConstraints=CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=serverAuth\n' "$ip" > dev.ext
openssl x509 -req -in dev.csr -CA ca.crt -CAkey ca.key -CAcreateserial -days 30 -extfile dev.ext -out dev.crt
