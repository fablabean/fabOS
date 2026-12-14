#!/bin/sh
# Compila las versiones del firmware de las pantallas y deja cada una en
# public/firmware/pantalla/<versión>/, que es lo que el panel instala.
# Desde la raíz del proyecto:
#
#   docker run --rm -v "$PWD:/repo" -v fabos-arduino:/root/.arduino15 debian:bookworm-slim sh /repo/herramientas/pantalla-epaper/compilar.sh
#
# La primera vez descarga varios GB (el compilador del ESP32).
#
# Cada versión es una carpeta con su sketch y su notas.json (nombre, fecha y
# cambios, que se ven en el panel). El número es FW_API del .ino.
set -eu

export ARDUINO_LIBRARY_ENABLE_UNSAFE_INSTALL=false
ESP32=https://raw.githubusercontent.com/espressif/arduino-esp32/gh-pages/package_esp32_index.json
# Placa: CrowPanel 4,2" (ESP32-S3-WROOM-1-N8R8, USB por un CH340, por eso CDC apagado).
PLACA=esp32:esp32:esp32s3:CDCOnBoot=default,FlashSize=8M,PartitionScheme=default_8MB,PSRAM=opi
RAIZ=/repo/herramientas/pantalla-epaper

apt-get update -qq
apt-get install -y -qq curl ca-certificates python3 >/dev/null
curl -fsSL https://raw.githubusercontent.com/arduino/arduino-cli/master/install.sh | BINDIR=/usr/local/bin sh >/dev/null

arduino-cli core update-index --additional-urls "$ESP32"
arduino-cli core install esp32:esp32 --additional-urls "$ESP32"
arduino-cli lib install "Adafruit GFX Library"

nm=$(find /root/.arduino15/packages/esp32/tools -name 'xtensa*-elf-nm' | head -1)
boot_app0=$(find /root/.arduino15/packages/esp32/hardware -name boot_app0.bin | head -1)

for sketch in "$RAIZ/version-1/epaper_receptor" "$RAIZ/version-2/epaper_receptor" "$RAIZ/firmware/epaper_receptor"; do
  version=$(sed -n 's/^#define FW_API *"\([^"]*\)".*/\1/p' "$sketch/epaper_receptor.ino")
  # Lo publicado no se toca: las pantallas y el panel cuentan con esos bytes.
  if [ -f "/repo/public/firmware/pantalla/$version/manifiesto.json" ]; then
    echo "La $version ya está publicada"
    continue
  fi
  salida=/tmp/salida-$version
  arduino-cli compile --fqbn "$PLACA" --output-dir "$salida" "$sketch"
  rm -rf "$sketch/build"

  # Sin esto una actualización mala no volvería atrás: nuestra verifyRollbackLater
  # tiene que haber reemplazado («T», no «W») a la del núcleo.
  if grep -q verifyRollbackLater "$sketch/epaper_receptor.ino"; then
    "$nm" "$salida/epaper_receptor.ino.elf" | grep -q ' T verifyRollbackLater$' ||
      { echo "ERROR: la vuelta atrás de las actualizaciones no quedó enlazada" >&2; exit 1; }
    echo "Vuelta atrás de actualizaciones: enlazada ($version)"
  fi

  destino=/repo/public/firmware/pantalla/$version
  mkdir -p "$destino"
  cp "$salida/epaper_receptor.ino.bootloader.bin" "$destino/bootloader.bin"
  cp "$salida/epaper_receptor.ino.partitions.bin" "$destino/particiones.bin"
  cp "$salida/epaper_receptor.ino.bin" "$destino/programa.bin"
  cp "$boot_app0" "$destino/boot_app0.bin"

  python3 - "$version" "$sketch/notas.json" "$destino" <<'PY'
import hashlib, json, sys
version, notas, destino = sys.argv[1:]
programa = open(destino + '/programa.bin', 'rb').read()
m = json.load(open(notas, encoding='utf-8'))
m.update(version=version, chip='ESP32-S3', md5=hashlib.md5(programa).hexdigest(), bytes=len(programa), partes=[
    {'archivo': 'bootloader.bin', 'direccion': 0},
    {'archivo': 'particiones.bin', 'direccion': 0x8000},
    {'archivo': 'boot_app0.bin', 'direccion': 0xE000},
    {'archivo': 'programa.bin', 'direccion': 0x10000},
])
json.dump(m, open(destino + '/manifiesto.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=2)
PY
  echo "Publicada la $version"
done
