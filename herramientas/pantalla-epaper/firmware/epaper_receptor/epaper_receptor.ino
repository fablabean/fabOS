// Receptor de imagenes por WiFi (TCP) y por USB-serial para pantalla e-paper 4.2"
// (400x300). Placa: ESP32-S3 tipo CrowPanel 4.2" E-paper.
//
// El panel de esta placa NO usa el SSD1683 del ejemplo publico de Elecrow: usa un
// controlador de la familia UC81xx con tablas de forma de onda propias. La secuencia
// de inicializacion y refresco de este archivo es la del firmware de fabrica.
//
// Red:
//   - Si tiene un WiFi guardado y lo encuentra, se conecta a el ("epaper.local").
//   - Si no hay WiFi guardado, o no logra conectarse en 20 s, crea su propia red
//     (modo AP): red AP_NOMBRE, clave AP_CLAVE, direccion 192.168.4.1.
//     Conectado a esa red se le pueden enviar imagenes directamente, o abrir
//     http://192.168.4.1 para darle los datos de otro WiFi.
//   - En cualquiera de los dos modos, la pagina web de la placa (http://<su IP>)
//     permite enviar un texto o una imagen desde el navegador.
//
// Protocolo, igual por USB (115200 baudios) y por red (TCP, puerto 3333):
//   "PING"                                  -> "PONG\n"
//   "INFO"                                  -> "IP a.b.c.d\n", "AP 192.168.4.1\n" o "SIN WIFI\n"
//   "IMG1" + 15000 bytes + CRC32 (4 bytes, little-endian)
//                                           -> "OK\n" (recibido) y luego "DONE <ms>\n" (dibujado)
//                                              o "ERR <motivo>\n"
//   "WIFI" + red + "\n" + clave + "\n"      -> "IP a.b.c.d\n" o "ERR wifi ...\n"
//   "APMD"                                  -> "AP 192.168.4.1\n" (fuerza el modo AP)
//   "TOKN" + clave fabOS + "\n"             -> "TOKEN OK\n" (vacia = "TOKEN BORRADO\n")
//                                              Por USB tambien funciona en los 1,5 s
//                                              siguientes a encender o reiniciar.
//
// Imagen: 1 bit por pixel, 50 bytes por fila, 300 filas, bit mas significativo
// a la izquierda, 1 = negro.
//
// Modo fabOS (agenda del salon):
//   Si hay una clave de fabOS guardada (y un WiFi), la pantalla deja de ser receptor
//   local y trabaja a ciclos para ahorrar bateria. El WiFi solo se enciende a las
//   6:00 (hora que manda el servidor), al pulsar «salir» o al encenderla:
//     GET /estado (cuenta la bateria) -> GET /plan (las imagenes del dia) -> sin
//     WiFi, despierta a cada cambio de la agenda y pinta desde la memoria.
//   Para configurarla (WiFi o clave): mantener pulsado el boton "menu" 3 s al
//   pulsarlo o al encenderla. Queda despierta con la pagina web de siempre y vuelve
//   sola a la agenda tras 10 minutos sin uso.
//   Sin clave guardada, todo funciona como antes (modo local).

#include <WiFi.h>
#include <WebServer.h>
#include <ESPmDNS.h>
#include <Preferences.h>
#include <Adafruit_GFX.h>
#include <FS.h>
#include <SPI.h>
#include <SD.h>
#include <LittleFS.h>
#include <Update.h>
#include <time.h>
#include <sys/time.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <esp_sleep.h>
#include <esp_ota_ops.h>
#include <driver/rtc_io.h>
#include "pagina.h"

// ---------------- fabOS ----------------
#define API_BASE "https://fablabean.com/api/iot/pantalla"
#define FW_API   "2.2.1"            // version que se le informa a fabOS
// El programa nuevo se baja siempre de aqui (no de una direccion que diga el servidor).
#define FW_BASE "https://fablabean.com/firmware/pantalla/"
#define BATERIA_MINIMA_OTA 30       // % por debajo del cual no se actualiza
#define DESPERTAR_MIN 60            // s (lo que garantiza el servidor)
#define DESPERTAR_MAX 21600         // s (6 h)
#define MARGEN_DESPERTAR_S 3        // despertar un poco despues del cambio, no antes
#define REINTENTO_FALLO_S 900       // sin WiFi o sin servidor: reintentar en 15 min
#define ESPERA_429_S 300            // demasiadas llamadas: esperar 5 min
#define ESPERA_WIFI_API_MS 15000
#define PULSACION_CONFIG_MS 3000    // "menu" mantenido al despertar = configuracion
#define CONFIG_INACTIVO_MS 600000UL // 10 min sin uso en configuracion = volver a la agenda

// Validacion del servidor: con los certificados raiz de certificados.h la pantalla
// comprueba que habla de verdad con fablabean.com antes de mandar la clave.
// Si algun dia fabOS cambia de proveedor y deja de conectar, comentar esta linea
// (la conexion seguira cifrada, pero sin comprobar el certificado).
#include "certificados.h"
#define API_CA_PEM API_CA_PEM_RAICES

// Bateria: pin ADC que mide el voltaje de la LiPo (ver el esquematico de la placa)
// y factor del divisor resistivo. -1 = no se mide y no se envia.
#define PIN_BAT 8        // IO8: punto medio de dos resistencias de 100k entre BAT (P5) y GND (P6)
#define BAT_DIVISOR 2.0f
// Pin que indica si esta cargando (-1 = no se envia) y el nivel que significa "cargando".
#define PIN_CARGA -1
#define CARGA_ACTIVO LOW

// Lo que sobrevive al sueno profundo (se pierde si se quita la corriente)
RTC_DATA_ATTR char rtcVersion[40] = "";   // version de la imagen pintada
RTC_DATA_ATTR bool rtcForzarInicio = false;
RTC_DATA_ATTR uint8_t rtcAviso = 0;       // aviso de error pintado (para no repetirlo)
#define AVISO_RED   1
#define AVISO_CLAVE 2

// Agenda del dia: se descarga entera y se va mostrando sin encender el WiFi.
#define ARCH_PLAN "/plan.bin"
#define ARCH_PLAN_NUEVO "/plan.tmp"
#define MAX_CUADROS 40
#define MARGEN_CUADRO_S 45          // el reloj puede adelantarse o atrasarse un poco
RTC_DATA_ATTR uint32_t rtcSincronizarEn = 0;  // hora (Unix) de la proxima conexion; 0 = ya
RTC_DATA_ATTR uint32_t rtcDesde[MAX_CUADROS];
RTC_DATA_ATTR uint8_t rtcCuadros = 0;
RTC_DATA_ATTR int8_t rtcPintado = -1;         // cuadro que se ve
RTC_DATA_ATTR bool rtcSinPlan = false;        // el servidor aun no entrega la agenda del dia
RTC_DATA_ATTR uint8_t rtcFallos = 0;          // sincronizaciones seguidas sin exito
RTC_DATA_ATTR int32_t rtcDesfase = 0;         // cuanto se habia corrido el reloj

// Tarjeta SD (pines del ejemplo oficial de la placa)
#define SD_MOSI 40
#define SD_MISO 13
#define SD_SCK  39
#define SD_CS   10
#define SD_PWR  42   // alimentacion de la tarjeta (HIGH = encendida)

#define DIR_BASE  "/epaper"
#define DIR_IMG   "/epaper/img"
#define ARCH_PROG "/epaper/prog.txt"
#define MAX_PROG  32
#define DIR_CRONO  "/epaper/crono"
#define ARCH_CRONO "/epaper/crono.txt"
#define ARCH_LIBRE "/epaper/crono/libre.bin"
#define MAX_CRONO  64

#define PIN_PWR  7   // alimentacion de la pantalla (HIGH = encendida)
#define PIN_SCK  12
#define PIN_MOSI 11
#define PIN_CS   45
#define PIN_DC   46
#define PIN_RST  47
#define PIN_BUSY 48

#define ANCHO 400
#define ALTO  300
#define IMG_BYTES (ANCHO / 8 * ALTO)
#define PUERTO_TCP 3333
#define NOMBRE_RED "epaper"

#define AP_NOMBRE "epaper-pantalla"
#define AP_CLAVE  "epaper1234"       // minimo 8 caracteres
#define ESPERA_WIFI_MS 20000
#define APAGAR_AP_TRAS_MS 30000
#define REINTENTO_CADA_MS 60000      // cada cuanto se reintenta el WiFi guardado
#define REINTENTO_ESPERA_MS 15000    // cuanto se espera cada reintento

// Botones de la placa (al pulsar dan LOW)
#define BTN_HOME 2    // boton "menu": muestra la red y la direccion
#define BTN_EXIT 1    // boton "salir": vuelve a la ultima imagen; 10 s pulsado = modo AP
#define PULSACION_AP_MS 10000
#define VERSION_FW __DATE__ " " __TIME__
#define BTN_PRV  6    // ruedita arriba: imagen anterior
#define BTN_NEXT 4    // ruedita abajo: imagen siguiente
#define BTN_OK   5    // ruedita pulsada: activa o desactiva la presentacion automatica
// Botones que despiertan la pantalla del sueno profundo (tienen que ser pines RTC)
static const uint8_t BOTONES_DESPERTAR[2] = {BTN_HOME, BTN_EXIT};  // solo «salir» enciende el WiFi

WiFiServer servidor(PUERTO_TCP);
WiFiClient cliente;
WebServer web(80);
Preferences prefs;

static uint8_t img[IMG_BYTES];
static uint32_t ventanaSerie = 0;  // ultimos 4 bytes recibidos por USB
static uint32_t ventanaRed = 0;    // ultimos 4 bytes recibidos por TCP

static bool hayWifiGuardado = false;
static bool conectoAlgunaVez = false;
static bool apActivo = false;
static bool serviciosActivos = false;
static bool mdnsActivo = false;
static uint32_t inicioIntento = 0;
static uint32_t apagarApEn = 0;    // 0 = no programado
static uint32_t ultimoReintento = 0;
static uint32_t inicioReintento = 0;
static bool reintentando = false;
static bool apForzado = false;     // modo AP pedido a mano: no reintentar el WiFi guardado
static bool reiniciarPendiente = false;
static String otaError;

static String fabosToken;               // clave de fabOS ("" = modo local)
static uint32_t ultimaActividad = 0;    // millis() del ultimo uso en modo configuracion
static uint32_t salirConfigEn = 0;      // millis() en que volver a la agenda (0 = no)
static bool configDibujada = false;

static uint32_t ultimoCambio = 0;       // millis() del ultimo dibujado en pantalla
static bool pantallaEsGaleria = false;  // lo que se ve es la imagen `actualArchivo`
static String actualArchivo;            // ultima imagen de la galeria mostrada
static uint32_t cronoMostrado = 0;      // id de la clase del cronograma en curso (0 = ninguna)

// Peticion de cambio de WiFi hecha desde la pagina web (se atiende en loop)
static bool webPendiente = false;
static String webRed, webClave;

static const uint32_t MAGIC_PING = 0x50494E47;  // "PING"
static const uint32_t MAGIC_INFO = 0x494E464F;  // "INFO"
static const uint32_t MAGIC_IMG1 = 0x494D4731;  // "IMG1"
static const uint32_t MAGIC_WIFI = 0x57494649;  // "WIFI"
static const uint32_t MAGIC_APMD = 0x41504D44;  // "APMD"
static const uint32_t MAGIC_TOKN = 0x544F4B4E;  // "TOKN"

uint32_t crc32(const uint8_t *d, size_t n) {
  uint32_t c = 0xFFFFFFFF;
  for (size_t i = 0; i < n; i++) {
    c ^= d[i];
    for (int k = 0; k < 8; k++) c = (c >> 1) ^ (0xEDB88320 & (0 - (c & 1)));
  }
  return ~c;
}

// Lee exactamente n bytes; devuelve cuantos llegaron antes de que pasen `ms` sin datos.
size_t leerExacto(Stream &s, uint8_t *buf, size_t n, uint32_t ms) {
  size_t got = 0;
  uint32_t ultimo = millis();
  while (got < n && millis() - ultimo < ms) {
    int disp = s.available();
    if (disp > 0) {
      size_t pedir = min((size_t)disp, n - got);
      got += s.readBytes(buf + got, pedir);
      ultimo = millis();
    } else {
      delay(1);
    }
  }
  return got;
}

String leerLinea(Stream &s, uint32_t ms) {
  String linea;
  uint32_t ultimo = millis();
  while (millis() - ultimo < ms) {
    if (s.available()) {
      char c = (char)s.read();
      ultimo = millis();
      if (c == '\n') break;
      if (c != '\r') linea += c;
    } else {
      delay(1);
    }
  }
  return linea;
}

// ---------------- Controlador del panel (secuencia de fabrica) ----------------

// Tablas de forma de onda (42 bytes cada una), registros 0x20 a 0x24.
static const uint8_t LUT_20[7] = {0x01, 0x14, 0x0A, 0x14, 0x00, 0x01, 0x01};
static const uint8_t LUT_21[7] = {0x01, 0x54, 0x0A, 0x94, 0x00, 0x01, 0x01};
static const uint8_t LUT_22[7] = {0x01, 0x54, 0x0A, 0x94, 0x00, 0x01, 0x01};
static const uint8_t LUT_23[7] = {0x01, 0x94, 0x0A, 0x54, 0x00, 0x01, 0x01};
static const uint8_t LUT_24[7] = {0x01, 0x94, 0x0A, 0x54, 0x00, 0x01, 0x01};

void epdByte(uint8_t b) {
  digitalWrite(PIN_CS, LOW);
  for (int i = 0; i < 8; i++) {
    digitalWrite(PIN_SCK, LOW);
    digitalWrite(PIN_MOSI, (b & 0x80) ? HIGH : LOW);
    digitalWrite(PIN_SCK, HIGH);
    b <<= 1;
  }
  digitalWrite(PIN_SCK, LOW);
  digitalWrite(PIN_CS, HIGH);
}
void epdCmd(uint8_t c) {
  digitalWrite(PIN_DC, LOW);
  epdByte(c);
  digitalWrite(PIN_DC, HIGH);
}
void epdDato(uint8_t d) {
  digitalWrite(PIN_DC, HIGH);
  epdByte(d);
}
void epdLut(uint8_t reg, const uint8_t *inicio) {
  epdCmd(reg);
  for (int i = 0; i < 42; i++) epdDato(i < 7 ? inicio[i] : 0x00);
}

void epdPines() {
  pinMode(PIN_PWR, OUTPUT);
  digitalWrite(PIN_PWR, HIGH);
  pinMode(PIN_SCK, OUTPUT);
  pinMode(PIN_MOSI, OUTPUT);
  pinMode(PIN_CS, OUTPUT);
  pinMode(PIN_DC, OUTPUT);
  pinMode(PIN_RST, OUTPUT);
  pinMode(PIN_BUSY, INPUT);
  digitalWrite(PIN_CS, HIGH);
  digitalWrite(PIN_SCK, LOW);
  digitalWrite(PIN_RST, HIGH);
}

void epdInit() {
  digitalWrite(PIN_RST, HIGH); delay(10);
  digitalWrite(PIN_RST, LOW);  delay(100);
  digitalWrite(PIN_RST, HIGH); delay(100);

  epdCmd(0x00); epdDato(0x3F); epdDato(0x4D);                                  // panel
  epdCmd(0x01); epdDato(0x03); epdDato(0x10); epdDato(0x3F); epdDato(0x3F); epdDato(0x03);  // voltajes
  epdCmd(0x06); epdDato(0x96); epdDato(0x96); epdDato(0x29);                   // arranque del elevador
  epdCmd(0x30); epdDato(0x09);                                                 // PLL
  epdCmd(0x61); epdDato(0x01); epdDato(0x90); epdDato(0x01); epdDato(0x2C);    // 400 x 300
  epdCmd(0x82); epdDato(0x05);                                                 // VCOM
  epdCmd(0x50); epdDato(0x97);
  epdCmd(0x60); epdDato(0x22);
  epdCmd(0xE3); epdDato(0x88);
}

// Refresco automatico (encender, refrescar, apagar). Devuelve los ms que tardo.
uint32_t epdRefrescar() {
  epdLut(0x20, LUT_20);
  epdLut(0x21, LUT_21);
  epdLut(0x22, LUT_22);
  epdLut(0x23, LUT_23);
  epdLut(0x24, LUT_24);
  epdCmd(0x17); epdDato(0xA5);
  uint32_t t0 = millis();
  // BUSY baja mientras el panel trabaja y sube al terminar
  while (digitalRead(PIN_BUSY) && millis() - t0 < 1000) delay(1);
  while (!digitalRead(PIN_BUSY) && millis() - t0 < 30000) delay(1);
  return millis() - t0;
}

// Muestra un buffer de 15000 bytes (1 = negro). Devuelve los ms del refresco.
uint32_t epdMostrar(const uint8_t *buf) {
  epdInit();
  epdCmd(0x10);
  for (int i = 0; i < IMG_BYTES; i++) epdDato(0xFF);
  epdCmd(0x50); epdDato(0xD7);
  epdCmd(0x13);
  for (int i = 0; i < IMG_BYTES; i++) epdDato((uint8_t)~buf[i]);  // en el panel 1 = blanco
  uint32_t ms = epdRefrescar();
  epdCmd(0x07); epdDato(0xA5);  // reposo profundo
  delay(50);
  ultimoCambio = millis();
  pantallaEsGaleria = false;
  return ms;
}

void dibujarLineas(const char *titulo, const String &l1, const String &l2, const String &l3, const String &l4) {
  GFXcanvas1 lienzo(ANCHO, ALTO);
  if (!lienzo.getBuffer()) return;
  lienzo.fillScreen(0);
  lienzo.setTextColor(1);
  lienzo.setTextWrap(false);
  lienzo.setTextSize(4);
  lienzo.setCursor(16, 30);
  lienzo.print(titulo);
  lienzo.setTextSize(2);
  lienzo.setCursor(16, 110);
  lienzo.print(l1);
  lienzo.setCursor(16, 160);
  lienzo.print(l2);
  lienzo.setCursor(16, 210);
  lienzo.print(l3);
  lienzo.setCursor(16, 260);
  lienzo.print(l4);
  epdMostrar(lienzo.getBuffer());
}

void dibujarEstadoWifi() {
  dibujarLineas("WiFi OK",
                "Red: " + WiFi.SSID(),
                "IP:  " + WiFi.localIP().toString(),
                NOMBRE_RED ".local  puerto 3333", "");
}

void dibujarEstadoAp() {
  dibujarLineas("Modo AP",
                "Red:   " AP_NOMBRE,
                "Clave: " AP_CLAVE,
                "http://" + WiFi.softAPIP().toString(),
                "y conecta la pantalla a un WiFi");
}

// ---------------- Almacenamiento (tarjeta SD, o memoria interna si no hay) ----------------

SPIClass spiSD(HSPI);
fs::FS *almacen = nullptr;
static bool almacenEsSd = false;
static bool sdFallo = false;
static bool sdDetectada = false;

// Pregunta directamente a la tarjeta (comando CMD0) para saber si hay una puesta,
// aunque no se pueda leer su sistema de archivos.
bool sdResponde() {
  pinMode(SD_CS, OUTPUT);
  digitalWrite(SD_CS, HIGH);
  spiSD.beginTransaction(SPISettings(400000, MSBFIRST, SPI_MODE0));
  for (int i = 0; i < 10; i++) spiSD.transfer(0xFF);
  digitalWrite(SD_CS, LOW);
  static const uint8_t cmd0[6] = {0x40, 0x00, 0x00, 0x00, 0x00, 0x95};
  for (int i = 0; i < 6; i++) spiSD.transfer(cmd0[i]);
  uint8_t r = 0xFF;
  for (int i = 0; i < 16 && r == 0xFF; i++) r = spiSD.transfer(0xFF);
  digitalWrite(SD_CS, HIGH);
  spiSD.transfer(0xFF);
  spiSD.endTransaction();
  return r == 0x01;
}
void iniciarAlmacen() {
  pinMode(SD_PWR, OUTPUT);
  digitalWrite(SD_PWR, HIGH);
  delay(50);
  spiSD.begin(SD_SCK, SD_MISO, SD_MOSI, SD_CS);
  if (SD.begin(SD_CS, spiSD, 20000000) && SD.cardType() != CARD_NONE) {
    almacen = &SD;
    almacenEsSd = true;
  } else {
    sdFallo = true;
    SD.end();
    sdDetectada = sdResponde();
    if (LittleFS.begin(true)) almacen = &LittleFS;
  }
  if (almacen) {
    if (!almacen->exists(DIR_BASE)) almacen->mkdir(DIR_BASE);
    if (!almacen->exists(DIR_IMG)) almacen->mkdir(DIR_IMG);
    if (!almacen->exists(DIR_CRONO)) almacen->mkdir(DIR_CRONO);
  }
}

String descripcionAlmacen() {
  if (!almacen) return "Sin almacenamiento";
  if (almacenEsSd) return "Tarjeta SD (" + String((uint32_t)(SD.cardSize() / (1024ULL * 1024ULL * 1024ULL))) + " GB)";
  uint32_t libres = (uint32_t)((LittleFS.totalBytes() - LittleFS.usedBytes()) / 16384);
  return "Memoria interna (caben unas " + String(libres) + " imagenes mas)";
}

// Nombre de archivo de imagen aceptable: sin rutas y terminado en .bin
bool nombreValido(const String &f) {
  if (f.length() < 5 || f.length() > 60) return false;
  if (!f.endsWith(".bin")) return false;
  if (f.indexOf('/') >= 0 || f.indexOf('\\') >= 0 || f.indexOf("..") >= 0) return false;
  return true;
}

String rutaImagen(const String &f) {
  return String(DIR_IMG) + "/" + f;
}

String limpiarEtiqueta(const String &e) {
  String r;
  for (size_t i = 0; i < e.length() && r.length() < 24; i++) {
    char c = e[i];
    if ((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') || (c >= '0' && c <= '9') || c == '-') r += c;
    else if (c == ' ' || c == '_') {
      if (r.length() > 0 && r[r.length() - 1] != '_') r += '_';
    }
  }
  if (r.length() == 0) r = "imagen";
  return r;
}

// Guarda el buffer como imagen nueva. Devuelve el nombre del archivo, o "" si falla.
String guardarImagen(const uint8_t *buf, const String &etiqueta) {
  if (!almacen) return "";
  prefs.begin("galeria", false);
  uint32_t id = prefs.getUInt("sig", 1);
  String nombre;
  do {
    char pre[8];
    snprintf(pre, sizeof(pre), "%04u_", (unsigned)(id % 10000));
    nombre = String(pre) + limpiarEtiqueta(etiqueta) + ".bin";
    id++;
  } while (almacen->exists(rutaImagen(nombre)));
  prefs.putUInt("sig", id);
  prefs.end();

  File f = almacen->open(rutaImagen(nombre), FILE_WRITE);
  if (!f) return "";
  size_t n = f.write(buf, IMG_BYTES);
  f.close();
  if (n != IMG_BYTES) {
    almacen->remove(rutaImagen(nombre));
    return "";
  }
  return nombre;
}

bool cargarImagen(const String &nombre, uint8_t *buf) {
  if (!almacen || !nombreValido(nombre)) return false;
  File f = almacen->open(rutaImagen(nombre), FILE_READ);
  if (!f) return false;
  size_t n = f.read(buf, IMG_BYTES);
  f.close();
  return n == IMG_BYTES;
}

// ---------------- Reloj y envios programados ----------------
// El reloj se pone solo por internet (NTP) cuando hay WiFi, o lo pone el navegador
// al abrir la pagina. No tiene pila: si la placa se queda sin corriente lo pierde
// hasta que vuelva a ponerse por alguna de esas dos vias. Las horas se guardan en UTC.

struct Prog {
  uint32_t id;
  uint32_t t;      // momento del envio (segundos Unix, UTC)
  uint8_t rep;     // 1 = repetir cada dia
  char f[64];      // archivo de imagen
};
static Prog progs[MAX_PROG];
static int nProgs = 0;
static uint32_t sigProgId = 1;

bool relojValido() {
  return time(nullptr) > 1700000000;
}

void guardarProgs() {
  if (!almacen) return;
  File f = almacen->open(ARCH_PROG, FILE_WRITE);
  if (!f) return;
  for (int i = 0; i < nProgs; i++) {
    f.printf("%u;%u;%u;%s\n", (unsigned)progs[i].id, (unsigned)progs[i].t, (unsigned)progs[i].rep, progs[i].f);
  }
  f.close();
}

void cargarProgs() {
  nProgs = 0;
  if (!almacen || !almacen->exists(ARCH_PROG)) return;
  File f = almacen->open(ARCH_PROG, FILE_READ);
  if (!f) return;
  while (f.available() && nProgs < MAX_PROG) {
    String l = f.readStringUntil('\n');
    l.trim();
    int a = l.indexOf(';');
    int b = l.indexOf(';', a + 1);
    int c = l.indexOf(';', b + 1);
    if (a < 0 || b < 0 || c < 0) continue;
    String nombre = l.substring(c + 1);
    if (!nombreValido(nombre)) continue;
    progs[nProgs].id = (uint32_t)strtoul(l.substring(0, a).c_str(), nullptr, 10);
    progs[nProgs].t = (uint32_t)strtoul(l.substring(a + 1, b).c_str(), nullptr, 10);
    progs[nProgs].rep = l.substring(b + 1, c).toInt() ? 1 : 0;
    strlcpy(progs[nProgs].f, nombre.c_str(), sizeof(progs[nProgs].f));
    if (progs[nProgs].id >= sigProgId) sigProgId = progs[nProgs].id + 1;
    nProgs++;
  }
  f.close();
}

// Muestra la imagen programada cuya hora ya llego (si hay varias, la mas reciente).
void revisarProgs() {
  static uint32_t ultimo = 0;
  if (millis() - ultimo < 5000) return;
  ultimo = millis();
  if (nProgs == 0 || !relojValido()) return;

  uint32_t ahora = (uint32_t)time(nullptr);
  int mejor = -1;
  for (int i = 0; i < nProgs; i++) {
    if (progs[i].t <= ahora && (mejor < 0 || progs[i].t > progs[mejor].t)) mejor = i;
  }
  if (mejor < 0) return;
  String archivo = progs[mejor].f;

  for (int i = nProgs - 1; i >= 0; i--) {
    if (progs[i].t > ahora) continue;
    if (progs[i].rep) {
      while (progs[i].t <= ahora) progs[i].t += 86400;
    } else {
      progs[i] = progs[nProgs - 1];
      nProgs--;
    }
  }
  guardarProgs();
  mostrarArchivo(archivo);
}

// ---------------- Presentacion automatica (carrusel) y botones ----------------

static bool carActivo = false;
static uint32_t carMin = 5;   // minutos entre imagenes

void cargarCarrusel() {
  prefs.begin("carrusel", false);
  carActivo = prefs.getBool("on", false);
  carMin = prefs.getUInt("min", 5);
  prefs.end();
  if (carMin < 1) carMin = 1;
  if (carMin > 1440) carMin = 1440;
}

void guardarCarrusel() {
  prefs.begin("carrusel", false);
  prefs.putBool("on", carActivo);
  prefs.putUInt("min", carMin);
  prefs.end();
}

// Muestra una imagen de la galeria y la recuerda como la actual.
bool mostrarArchivo(const String &nombre) {
  if (!cargarImagen(nombre, img)) return false;
  epdMostrar(img);
  actualArchivo = nombre;
  pantallaEsGaleria = true;
  return true;
}

// Imagen siguiente (dir > 0) o anterior (dir < 0) a `actual` por orden de nombre,
// dando la vuelta al llegar al final. "" si la galeria esta vacia.
String imagenVecina(const String &actual, int dir) {
  String mejor, extremo;
  if (!almacen) return mejor;
  File d = almacen->open(DIR_IMG);
  if (!d || !d.isDirectory()) return mejor;
  for (File e = d.openNextFile(); e; e = d.openNextFile()) {
    String n = e.name();
    int b = n.lastIndexOf('/');
    if (b >= 0) n = n.substring(b + 1);
    bool vale = !e.isDirectory() && nombreValido(n) && e.size() == IMG_BYTES;
    e.close();
    if (!vale) continue;
    if (dir > 0) {
      if (n > actual && (mejor.length() == 0 || n < mejor)) mejor = n;
      if (extremo.length() == 0 || n < extremo) extremo = n;
    } else {
      if (actual.length() > 0 && n < actual && (mejor.length() == 0 || n > mejor)) mejor = n;
      if (extremo.length() == 0 || n > extremo) extremo = n;
    }
  }
  d.close();
  return mejor.length() > 0 ? mejor : extremo;
}

bool mostrarVecina(int dir) {
  String n = imagenVecina(actualArchivo, dir);
  if (n.length() == 0) return false;
  if (n == actualArchivo && pantallaEsGaleria) {  // solo hay una imagen y ya se ve
    ultimoCambio = millis();
    return true;
  }
  return mostrarArchivo(n);
}

void revisarCarrusel() {
  if (!carActivo || cronoMostrado != 0) return;  // durante una clase manda el cronograma
  if (millis() - ultimoCambio < carMin * 60000UL) return;
  if (!mostrarVecina(1)) ultimoCambio = millis();
}

String textoCarrusel() {
  if (!carActivo) return "Presentacion: desactivada";
  return "Presentacion: cada " + String(carMin) + " min";
}

void dibujarInfo() {
  if (WiFi.status() == WL_CONNECTED) {
    dibujarLineas("Estado", "Red: " + WiFi.SSID(), "http://" + WiFi.localIP().toString(),
                  "o http://" NOMBRE_RED ".local", textoCarrusel());
  } else if (apActivo) {
    dibujarLineas("Modo AP", "Red:   " AP_NOMBRE, "Clave: " AP_CLAVE,
                  "http://" + WiFi.softAPIP().toString(), textoCarrusel());
  } else {
    dibujarLineas("Estado", "Sin WiFi", "", "", textoCarrusel());
  }
}

static const uint8_t BOTONES[5] = {BTN_HOME, BTN_EXIT, BTN_PRV, BTN_NEXT, BTN_OK};
static bool btnLectura[5], btnEstable[5];
static uint32_t btnDesde[5];

void iniciarBotones() {
  for (int i = 0; i < 5; i++) {
    pinMode(BOTONES[i], INPUT_PULLUP);
    btnLectura[i] = btnEstable[i] = digitalRead(BOTONES[i]);
    btnDesde[i] = millis();
  }
}

void botonPulsado(uint8_t pin) {
  ultimaActividad = millis();
  switch (pin) {
    case BTN_NEXT: mostrarVecina(1); break;
    case BTN_PRV:  mostrarVecina(-1); break;
    case BTN_HOME: dibujarInfo(); break;
    case BTN_EXIT: if (actualArchivo.length() > 0) mostrarArchivo(actualArchivo); break;
    case BTN_OK:
      carActivo = !carActivo;
      guardarCarrusel();
      dibujarInfo();
      break;
  }
}

// Pasa a modo AP a mano y se queda en el hasta que se le de un WiFi o se reinicie.
void forzarAp() {
  apForzado = true;
  reintentando = false;
  dibujarLineas("Modo AP", "Volviendo a modo AP...", "Conectate a la red de la",
                "pantalla para darle internet", "");
  if (apActivo) {
    apagarApEn = 0;
    WiFi.disconnect();
    WiFi.mode(WIFI_AP);
    dibujarEstadoAp();
  } else {
    iniciarAp();
  }
}

// El boton "salir" actua al soltarlo (pulsacion corta) o a los 10 s de tenerlo
// pulsado (modo AP); los demas actuan al pulsarlos.
void revisarBotones() {
  static uint32_t salirDesde = 0;
  static bool salirLargo = false;
  for (int i = 0; i < 5; i++) {
    bool v = digitalRead(BOTONES[i]);
    if (v != btnLectura[i]) {
      btnLectura[i] = v;
      btnDesde[i] = millis();
    } else if (v != btnEstable[i] && millis() - btnDesde[i] > 30) {
      btnEstable[i] = v;
      if (BOTONES[i] == BTN_EXIT) {
        if (!v) {
          salirDesde = millis();
          salirLargo = false;
        } else if (!salirLargo) {
          botonPulsado(BTN_EXIT);
        }
      } else if (!v) {
        botonPulsado(BOTONES[i]);
      }
    } else if (BOTONES[i] == BTN_EXIT && !v && !btnEstable[i] && !salirLargo &&
               millis() - salirDesde >= PULSACION_AP_MS) {
      salirLargo = true;
      forzarAp();
    }
  }
}

// ---------------- Cronograma semanal ----------------
// Cada entrada es una franja (dia de la semana, hora de inicio y de fin) con su
// cartel ya dibujado por el navegador. Mientras dura la franja se muestra su cartel;
// al terminar sigue la presentacion automatica si esta activada, o el cartel "libre".
// Las horas son locales: el navegador indica su diferencia con UTC al guardar.

struct Crono {
  uint32_t id;
  uint8_t dia;        // 0 = lunes ... 6 = domingo
  uint16_t ini, fin;  // minutos desde medianoche
  char texto[96];
};
static Crono cronos[MAX_CRONO];
static int nCronos = 0;
static uint32_t sigCronoId = 1;
static int32_t cronoTz = 0;   // minutos que hay que sumar a UTC para tener la hora local

String rutaCrono(uint32_t id) {
  return String(DIR_CRONO) + "/" + String(id) + ".bin";
}

bool leerBin(const String &ruta, uint8_t *buf) {
  if (!almacen) return false;
  File f = almacen->open(ruta, FILE_READ);
  if (!f) return false;
  size_t n = f.read(buf, IMG_BYTES);
  f.close();
  return n == IMG_BYTES;
}

bool escribirBin(const String &ruta, const uint8_t *buf) {
  if (!almacen) return false;
  File f = almacen->open(ruta, FILE_WRITE);
  if (!f) return false;
  size_t n = f.write(buf, IMG_BYTES);
  f.close();
  if (n != IMG_BYTES) {
    almacen->remove(ruta);
    return false;
  }
  return true;
}

void guardarCronos() {
  if (!almacen) return;
  File f = almacen->open(ARCH_CRONO, FILE_WRITE);
  if (!f) return;
  f.printf("tz;%d\n", (int)cronoTz);
  for (int i = 0; i < nCronos; i++) {
    f.printf("%u;%u;%u;%u;%s\n", (unsigned)cronos[i].id, (unsigned)cronos[i].dia,
             (unsigned)cronos[i].ini, (unsigned)cronos[i].fin, cronos[i].texto);
  }
  f.close();
}

void cargarCronos() {
  nCronos = 0;
  if (!almacen || !almacen->exists(ARCH_CRONO)) return;
  File f = almacen->open(ARCH_CRONO, FILE_READ);
  if (!f) return;
  while (f.available() && nCronos < MAX_CRONO) {
    String l = f.readStringUntil('\n');
    l.trim();
    if (l.startsWith("tz;")) {
      cronoTz = l.substring(3).toInt();
      continue;
    }
    int a = l.indexOf(';');
    int b = l.indexOf(';', a + 1);
    int c = l.indexOf(';', b + 1);
    int d = l.indexOf(';', c + 1);
    if (a < 0 || b < 0 || c < 0 || d < 0) continue;
    Crono &x = cronos[nCronos];
    x.id = (uint32_t)strtoul(l.substring(0, a).c_str(), nullptr, 10);
    x.dia = (uint8_t)l.substring(a + 1, b).toInt();
    x.ini = (uint16_t)l.substring(b + 1, c).toInt();
    x.fin = (uint16_t)l.substring(c + 1, d).toInt();
    strlcpy(x.texto, l.substring(d + 1).c_str(), sizeof(x.texto));
    if (x.id == 0 || x.dia > 6 || x.ini >= x.fin || x.fin > 1440) continue;
    if (x.id >= sigCronoId) sigCronoId = x.id + 1;
    nCronos++;
  }
  f.close();
}

void revisarCrono() {
  static uint32_t ultimo = 0;
  if (millis() - ultimo < 5000) return;
  ultimo = millis();
  if (!relojValido()) return;
  if (nCronos == 0 && cronoMostrado == 0) return;

  int64_t local = (int64_t)time(nullptr) + (int64_t)cronoTz * 60;
  uint8_t dia = (uint8_t)((local / 86400 + 3) % 7);   // el 1 de enero de 1970 fue jueves
  uint16_t minuto = (uint16_t)((local % 86400) / 60);
  uint32_t activo = 0;
  for (int i = 0; i < nCronos; i++) {
    if (cronos[i].dia == dia && cronos[i].ini <= minuto && minuto < cronos[i].fin) {
      activo = cronos[i].id;
      break;
    }
  }
  if (activo == cronoMostrado) return;
  cronoMostrado = activo;
  if (activo != 0) {
    if (leerBin(rutaCrono(activo), img)) epdMostrar(img);
  } else if (carActivo) {
    mostrarVecina(1);
  } else if (leerBin(ARCH_LIBRE, img)) {
    epdMostrar(img);
  }
}

// ---------------- WiFi ----------------

void iniciarAp() {
  if (apActivo) return;
  WiFi.setAutoReconnect(false);
  WiFi.disconnect();
  WiFi.mode(WIFI_AP);
  WiFi.softAP(AP_NOMBRE, AP_CLAVE);
  delay(200);
  apActivo = true;
  apagarApEn = 0;
  dibujarEstadoAp();
}

void apagarAp() {
  WiFi.softAPdisconnect(true);
  WiFi.mode(WIFI_STA);
  apActivo = false;
  apagarApEn = 0;
}

// Intenta conectarse a una red. Si lo logra la guarda; si no, deja (o crea) el modo AP.
bool conectarWifi(const String &red, const String &clave) {
  reintentando = false;
  WiFi.mode(apActivo ? WIFI_AP_STA : WIFI_STA);
  WiFi.setHostname(NOMBRE_RED);
  WiFi.disconnect();
  delay(200);
  WiFi.begin(red.c_str(), clave.c_str());
  uint32_t t0 = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - t0 < ESPERA_WIFI_MS) delay(100);

  if (WiFi.status() != WL_CONNECTED) {
    WiFi.disconnect();
    if (apActivo) WiFi.mode(WIFI_AP);
    else iniciarAp();
    return false;
  }

  prefs.begin("wifi", false);
  prefs.putString("red", red);
  prefs.putString("clave", clave);
  prefs.end();
  hayWifiGuardado = true;
  conectoAlgunaVez = true;
  apForzado = false;
  WiFi.setAutoReconnect(true);
  if (apActivo) {
    apagarApEn = millis() + APAGAR_AP_TRAS_MS;
    if (apagarApEn == 0) apagarApEn = 1;
  }
  return true;
}

// Si la placa se quedo sin el WiFi guardado (estaba caido al encender, o se cayo
// despues), lo reintenta sola cada minuto. En modo AP no reintenta mientras haya
// alguien conectado a su red, para no cortarle.
void revisarReconexion() {
  if (!hayWifiGuardado || apForzado) return;
  bool sta = WiFi.status() == WL_CONNECTED;
  if (reintentando) {
    if (sta) {
      reintentando = false;
      conectoAlgunaVez = true;
      WiFi.setAutoReconnect(true);
      if (apActivo) {
        apagarApEn = millis() + APAGAR_AP_TRAS_MS;
        if (apagarApEn == 0) apagarApEn = 1;
      }
      dibujarEstadoWifi();
    } else if (millis() - inicioReintento > REINTENTO_ESPERA_MS) {
      reintentando = false;
      WiFi.disconnect();
      if (apActivo) WiFi.mode(WIFI_AP);
      ultimoReintento = millis();
    }
    return;
  }
  if (sta || millis() - ultimoReintento < REINTENTO_CADA_MS) return;
  ultimoReintento = millis();
  if (apActivo) {
    if (WiFi.softAPgetStationNum() > 0) return;
    prefs.begin("wifi", true);
    String red = prefs.getString("red", "");
    String clave = prefs.getString("clave", "");
    prefs.end();
    if (red.length() == 0) return;
    WiFi.mode(WIFI_AP_STA);
    WiFi.setHostname(NOMBRE_RED);
    WiFi.begin(red.c_str(), clave.c_str());
    reintentando = true;
    inicioReintento = millis();
  } else if (conectoAlgunaVez) {
    WiFi.reconnect();
  }
}

void informar(Stream &s) {
  if (WiFi.status() == WL_CONNECTED) {
    s.print("IP ");
    s.println(WiFi.localIP().toString());
  } else if (apActivo) {
    s.print("AP ");
    s.println(WiFi.softAPIP().toString());
  } else {
    s.println("SIN WIFI");
  }
}

// ---------------- fabOS: agenda del salon por API ----------------

static int batMv = 0, batPct = -1, batCargando = -1;

// Porcentaje aproximado de una LiPo a partir de su voltaje (en reposo).
int pctDesdeMv(int mv) {
  static const int16_t T[][2] = {{3300, 0}, {3500, 5}, {3600, 10}, {3700, 25}, {3750, 40},
                                 {3800, 55}, {3900, 70}, {4000, 82}, {4100, 92}, {4200, 100}};
  const int n = sizeof(T) / sizeof(T[0]);
  if (mv <= T[0][0]) return 0;
  if (mv >= T[n - 1][0]) return 100;
  for (int i = 1; i < n; i++) {
    if (mv <= T[i][0]) {
      return T[i - 1][1] + (int)((long)(mv - T[i - 1][0]) * (T[i][1] - T[i - 1][1]) / (T[i][0] - T[i - 1][0]));
    }
  }
  return 100;
}

// Se lee antes de encender el WiFi, que hace caer el voltaje. Las placas sin las
// resistencias no informan nada: se descarga el pin y, si no vuelve solo a un
// voltaje de bateria, es que no hay nada conectado.
void leerBateria() {
#if PIN_BAT >= 0
  pinMode(PIN_BAT, OUTPUT);
  digitalWrite(PIN_BAT, LOW);
  delay(2);
  pinMode(PIN_BAT, INPUT);
  delay(60);
  uint32_t s = 0;
  for (int i = 0; i < 8; i++) s += analogReadMilliVolts(PIN_BAT);
  int mv = (int)((s / 8) * BAT_DIVISOR);
  if (mv >= 3000 && mv <= 4400) {  // fuera de eso no hay divisor o la lectura no sirve
    batMv = mv;
    batPct = pctDesdeMv(mv);
  }
#endif
#if PIN_CARGA >= 0
  pinMode(PIN_CARGA, INPUT_PULLUP);
  delay(2);
  batCargando = digitalRead(PIN_CARGA) == CARGA_ACTIVO ? 1 : 0;
#endif
}

void cargarToken() {
  prefs.begin("fabos", true);
  fabosToken = prefs.getString("token", "");
  prefs.end();
}

void guardarToken(const String &t) {
  prefs.begin("fabos", false);
  if (t.length() > 0) prefs.putString("token", t);
  else prefs.remove("token");
  prefs.end();
  fabosToken = t;
  rtcVersion[0] = 0;
  rtcAviso = 0;
}

bool tokenValido(const String &t) {
  if (t.length() < 8 || t.length() > 200) return false;
  for (size_t i = 0; i < t.length(); i++) {
    if (t[i] <= ' ' || t[i] > '~') return false;
  }
  return true;
}

void guardarVersion(const String &v) {
  String r;
  for (size_t i = 0; i < v.length() && r.length() < sizeof(rtcVersion) - 1; i++) {
    char c = v[i];
    if ((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') || (c >= '0' && c <= '9') || c == '-' || c == '_') r += c;
  }
  strlcpy(rtcVersion, r.c_str(), sizeof(rtcVersion));
}

// Valor de una clave de un JSON plano (sin comillas si es texto). "" si no esta.
// Alcanza para la respuesta de /estado; toma la primera aparicion de la clave.
String jsonValor(const String &j, const char *clave) {
  String k = String("\"") + clave + "\"";
  int len = j.length();
  for (int i = j.indexOf(k); i >= 0; i = j.indexOf(k, i + 1)) {
    int p = i + k.length();
    while (p < len && isspace((unsigned char)j[p])) p++;
    if (p >= len || j[p] != ':') continue;
    p++;
    while (p < len && isspace((unsigned char)j[p])) p++;
    if (p < len && j[p] == '"') {
      String r;
      for (p++; p < len && j[p] != '"'; p++) {
        if (j[p] == '\\' && p + 1 < len) p++;
        r += j[p];
      }
      return r;
    }
    int f = p;
    while (f < len && j[f] != ',' && j[f] != '}' && j[f] != ']') f++;
    String r = j.substring(p, f);
    r.trim();
    return r;
  }
  return "";
}

// Destino de la descarga: escribe directo en el buffer de la imagen.
class DestinoBuffer : public Stream {
 public:
  DestinoBuffer(uint8_t *b, size_t cap) : buf(b), cap(cap) {}
  int available() override { return 0; }
  int read() override { return -1; }
  int peek() override { return -1; }
  void flush() override {}
  size_t write(uint8_t c) override {
    if (n >= cap) return 0;
    buf[n++] = c;
    return 1;
  }
  size_t write(const uint8_t *d, size_t len) override {
    size_t k = min(len, cap - n);
    memcpy(buf + n, d, k);
    n += k;
    return k;
  }
  uint8_t *buf;
  size_t cap;
  size_t n = 0;
};

void configurarTls(WiFiClientSecure &tls) {
#ifdef API_CA_PEM
  tls.setCACert(API_CA_PEM);
#else
  tls.setInsecure();
#endif
}

// Al despertar: liberar el pin de la pantalla y los botones que se usaron para dormir.
void soltarPinesDeDormir() {
  rtc_gpio_hold_dis((gpio_num_t)PIN_PWR);
  for (int i = 0; i < 2; i++) rtc_gpio_deinit((gpio_num_t)BOTONES_DESPERTAR[i]);
}

// true si `pin` sigue pulsado (LOW) durante `ms` desde ahora.
bool mantenidoAlArrancar(uint8_t pin, uint32_t ms) {
  pinMode(pin, INPUT_PULLUP);
  delay(5);
  uint32_t t0 = millis();
  while (millis() - t0 < ms) {
    if (digitalRead(pin)) return false;
    delay(10);
  }
  return true;
}

// ---------------- Actualizacion por wifi ----------------
// Una version recien actualizada queda "a prueba": solo se confirma si logra hablar
// con fabOS. Si no, el cargador vuelve a la anterior. El nucleo de Arduino la daria
// por buena al arrancar; esto se lo impide (tiene que ser con enlace de C).
extern "C" bool verifyRollbackLater() {
  return true;
}

void confirmarFirmware() {
  esp_ota_mark_app_valid_cancel_rollback();
}

void volverSiNoSeConfirmo() {
  esp_ota_img_states_t estado;
  if (esp_ota_get_state_partition(esp_ota_get_running_partition(), &estado) == ESP_OK &&
      estado == ESP_OTA_IMG_PENDING_VERIFY) {
    Serial.println("fabOS: la version nueva no llego al servidor, vuelve la anterior");
    Serial.flush();
    esp_ota_mark_app_invalid_rollback_and_reboot();
  }
}

// Destino de la descarga del programa: lo escribe en la particion libre.
class DestinoOta : public Stream {
 public:
  int available() override { return 0; }
  int read() override { return -1; }
  int peek() override { return -1; }
  void flush() override {}
  size_t write(uint8_t c) override { return write(&c, 1); }
  size_t write(const uint8_t *d, size_t len) override { return Update.write((uint8_t *)d, len); }
};

// Baja el programa, comprueba tamano y MD5 y reinicia. Si algo falla, no cambia nada.
void actualizarFirmware(WiFiClientSecure &tls, HTTPClient &http, const String &version,
                        const String &md5, int bytes) {
  if (bytes <= 0 || md5.length() != 32) return;
  for (size_t i = 0; i < version.length(); i++) {
    if (!isdigit((unsigned char)version[i]) && version[i] != '.') return;  // va dentro de la direccion
  }
  if (batPct >= 0 && batPct < BATERIA_MINIMA_OTA && batCargando != 1) {
    Serial.println("fabOS: bateria baja, no se actualiza");
    return;
  }
  http.begin(tls, String(FW_BASE) + version + "/programa.bin?m=" + md5);
  int codigo = http.GET();
  if (codigo == 200 && Update.begin(bytes)) {
    Update.setMD5(md5.c_str());
    DestinoOta destino;
    if (http.writeToStream(&destino) == bytes && Update.end()) {
      Serial.println("fabOS: actualizado a " + version);
      Serial.flush();
      ESP.restart();
    }
    Update.abort();
  }
  http.end();
  Serial.printf("fabOS: no se pudo actualizar (%d)\n", codigo);
}

// Sueno profundo durante `s` segundos, o hasta que pulsen un boton. No vuelve.
void dormir(uint32_t s) {
  volverSiNoSeConfirmo();
  Serial.printf("fabOS: durmiendo %u s\n", (unsigned)s);
  Serial.flush();
  WiFi.disconnect(true);
  WiFi.mode(WIFI_OFF);

  pinMode(PIN_PWR, OUTPUT);
  digitalWrite(PIN_PWR, LOW);  // pantalla sin corriente (la tinta conserva la imagen)
  rtc_gpio_hold_en((gpio_num_t)PIN_PWR);
  pinMode(SD_PWR, OUTPUT);
  digitalWrite(SD_PWR, LOW);

  // Si se duerme con un boton pulsado, despertaria al instante: esperar a que lo suelten.
  uint64_t mascara = 0;
  uint32_t t0 = millis();
  bool sueltos = false;
  while (!sueltos && millis() - t0 < 5000) {
    sueltos = true;
    for (int i = 0; i < 2; i++) {
      pinMode(BOTONES_DESPERTAR[i], INPUT_PULLUP);
      if (!digitalRead(BOTONES_DESPERTAR[i])) sueltos = false;
    }
    if (!sueltos) delay(20);
  }
  if (sueltos) {
    for (int i = 0; i < 2; i++) {
      gpio_num_t g = (gpio_num_t)BOTONES_DESPERTAR[i];
      rtc_gpio_pullup_en(g);
      rtc_gpio_pulldown_dis(g);
      mascara |= 1ULL << BOTONES_DESPERTAR[i];
    }
    esp_sleep_pd_config(ESP_PD_DOMAIN_RTC_PERIPH, ESP_PD_OPTION_ON);  // mantiene los pull-up
    esp_sleep_enable_ext1_wakeup(mascara, ESP_EXT1_WAKEUP_ANY_LOW);
  }
  esp_sleep_enable_timer_wakeup((uint64_t)s * 1000000ULL);
  esp_deep_sleep_start();
}

// Sale del modo configuracion y empieza el ciclo de la agenda como si se encendiera.
void salirConfig() {
  rtcForzarInicio = true;
  rtcVersion[0] = 0;
  rtcAviso = 0;
  dormir(1);
}

void programarSalidaConfig(uint32_t ms) {
  salirConfigEn = millis() + ms;
  if (salirConfigEn == 0) salirConfigEn = 1;
}

// Pinta un aviso de error una sola vez (no se repite en cada despertar).
void avisar(uint8_t tipo, const char *titulo, const String &l1, const String &l2,
            const String &l3, const String &l4) {
  if (rtcAviso == tipo) return;
  rtcAviso = tipo;
  rtcVersion[0] = 0;  // cuando vuelva el servicio hay que repintar la agenda
  epdPines();
  delay(50);
  dibujarLineas(titulo, l1, l2, l3, l4);
}

void avisoClave() {
  avisar(AVISO_CLAVE, "Clave invalida", "fabOS no acepta la clave.", "Genera otra en el panel y",
         "escribela aqui (MENU 3 s).", "Reintento en 6 horas");
}

void dibujarConfig() {
  dibujarLineas("Configuracion", "Red: " + WiFi.SSID(), "http://" + WiFi.localIP().toString(),
                fabosToken.length() ? "Clave fabOS: guardada" : "Clave fabOS: falta",
                "Sin uso 10 min: vuelve sola");
}

// ---------------- Agenda del dia (sin WiFi) ----------------
// El cuadro que toca a la hora dada: el ultimo que ya empezo.
int cuadroDe(uint32_t ahora) {
  int i = -1;
  for (int k = 0; k < rtcCuadros; k++) {
    if (rtcDesde[k] <= ahora + MARGEN_CUADRO_S) i = k;
  }
  return i;
}

// Pinta desde la memoria interna el cuadro que toca (si no es el que ya se ve).
void pintarCuadro(bool siempre) {
  int i = cuadroDe((uint32_t)time(nullptr));
  if (i < 0 || (i == rtcPintado && !siempre)) return;
  if (!LittleFS.begin(false)) return;
  File f = LittleFS.open(ARCH_PLAN, FILE_READ);
  bool ok = f && f.seek(16 + 4 * rtcCuadros + (size_t)i * IMG_BYTES) && f.read(img, IMG_BYTES) == IMG_BYTES;
  if (f) f.close();
  if (!ok) return;
  epdPines();
  delay(50);
  epdMostrar(img);
  rtcPintado = i;
}

// Duerme hasta el proximo cambio de la agenda o hasta la proxima conexion.
void dormirHastaLoSiguiente() {
  uint32_t ahora = (uint32_t)time(nullptr);
  uint32_t proximo = rtcSincronizarEn;
  int i = cuadroDe(ahora);
  if (i + 1 < rtcCuadros && rtcDesde[i + 1] < proximo) proximo = rtcDesde[i + 1];
  uint32_t falta = proximo > ahora ? proximo - ahora + MARGEN_DESPERTAR_S : 60;
  dormir(constrain(falta, (uint32_t)60, (uint32_t)86400));
}

// Sin WiFi, sin servidor o sin clave. Si aun hay agenda vigente, se sigue con ella.
// Si no: se reintenta 6:15, 6:30 y 7:00, y despues hasta el dia siguiente.
void falloDeSincronizacion(const char *titulo, const String &l1, const String &l2) {
  WiFi.disconnect(true);
  WiFi.mode(WIFI_OFF);
  volverSiNoSeConfirmo();
  uint32_t ahora = (uint32_t)time(nullptr);
  if (rtcSinPlan) dormir(REINTENTO_FALLO_S);
  if (rtcSincronizarEn > ahora) {
    pintarCuadro(false);
    dormirHastaLoSiguiente();
  }
  if (rtcFallos < 250) rtcFallos++;
  rtcVersion[0] = 0;  // un aviso tapa la imagen: hay que volver a pedirla
  if (rtcFallos <= 3) {
    if (rtcCuadros == 0 && rtcFallos == 1) avisar(AVISO_RED, titulo, l1, l2, "Reintento en 15 min", "MENU 3 s = configurar");
    dormir(rtcFallos == 3 ? 1800 : REINTENTO_FALLO_S);
  }
  avisar(AVISO_RED, titulo, l1, l2, "Pulsa SALIR para intentar", "de nuevo");
  if (rtcSincronizarEn == 0) dormir(DESPERTAR_MAX);
  while (rtcSincronizarEn <= ahora) rtcSincronizarEn += 86400;
  rtcCuadros = 0;
  rtcFallos = 0;
  dormir(rtcSincronizarEn - ahora);
}

// Baja el paquete del dia a la memoria interna, lo comprueba, pone el reloj y
// guarda las horas de cada cuadro. false = queda lo que habia.
bool descargarPlan(HTTPClient &http, WiFiClientSecure &tls, const String &autorizacion, int &codigo) {
  if (!LittleFS.begin(true)) return false;
  LittleFS.remove(ARCH_PLAN_NUEVO);
  http.begin(tls, API_BASE "/plan");
  http.addHeader("Authorization", autorizacion);
  codigo = http.GET();
  int tam = codigo == 200 ? http.getSize() : 0;
  bool ok = false;
  if (codigo == 200) {
    File f = LittleFS.open(ARCH_PLAN_NUEVO, FILE_WRITE);
    int n = f ? http.writeToStream(&f) : -1;
    if (f) f.close();
    ok = n > 20 && (tam < 0 || n == tam);
  }
  http.end();
  if (!ok) {
    LittleFS.remove(ARCH_PLAN_NUEVO);
    return false;
  }

  File f = LittleFS.open(ARCH_PLAN_NUEVO, FILE_READ);
  uint32_t cab[4] = {0, 0, 0, 0};  // "FOS1", ahora, sincronizar en, n
  ok = f && f.read((uint8_t *)cab, 16) == 16 && cab[0] == 0x31534F46 && cab[3] >= 1 && cab[3] <= MAX_CUADROS &&
       f.size() == 20 + cab[3] * (4 + (size_t)IMG_BYTES);
  uint32_t desde[MAX_CUADROS];
  if (ok) ok = f.read((uint8_t *)desde, 4 * cab[3]) == 4 * cab[3];
  if (ok) {  // CRC32 de todo menos sus 4 bytes finales
    f.seek(0);
    size_t quedan = f.size() - 4;
    uint32_t crc = 0xFFFFFFFF;
    while (ok && quedan > 0) {
      size_t n = f.read(img, min(quedan, (size_t)IMG_BYTES));
      if (n == 0) ok = false;
      for (size_t i = 0; i < n; i++) {
        crc ^= img[i];
        for (int k = 0; k < 8; k++) crc = (crc >> 1) ^ (0xEDB88320 & (0 - (crc & 1)));
      }
      quedan -= n;
    }
    uint32_t esperado = 0;
    ok = ok && f.read((uint8_t *)&esperado, 4) == 4 && esperado == ~crc;
  }
  if (f) f.close();
  if (ok) {
    LittleFS.remove(ARCH_PLAN);
    ok = LittleFS.rename(ARCH_PLAN_NUEVO, ARCH_PLAN);
  }
  if (!ok) {
    LittleFS.remove(ARCH_PLAN_NUEVO);
    return false;
  }

  if (relojValido()) rtcDesfase = (int32_t)((int64_t)time(nullptr) - (int64_t)cab[1]);
  struct timeval tv = { (time_t)cab[1], 0 };
  settimeofday(&tv, nullptr);
  rtcSincronizarEn = cab[2];
  rtcCuadros = cab[3];
  memcpy(rtcDesde, desde, 4 * cab[3]);
  rtcPintado = -1;
  rtcFallos = 0;
  return true;
}

// Para un servidor que aun no tiene /plan: pinta la imagen de este momento y
// vuelve cuando el diga (al cambiar la agenda o cada 6 h), como la Version 2.
// Cada vez se vuelve a probar /plan, asi que pasa sola al modo de las 6:00.
void cicloSinPlan(HTTPClient &http, WiFiClientSecure &tls, const String &autorizacion, const String &cuerpo) {
  long despertar = jsonValor(cuerpo, "despertar_en").toInt();
  if (despertar <= 0) despertar = REINTENTO_FALLO_S;
  despertar = constrain(despertar, (long)DESPERTAR_MIN, (long)DESPERTAR_MAX);
  String version = jsonValor(cuerpo, "version");
  bool cambio = jsonValor(cuerpo, "cambio") != "false" || rtcVersion[0] == 0;

  // Sin agenda del dia: nada que pintar entre conexiones.
  rtcSinPlan = true;
  rtcCuadros = 0;
  rtcPintado = -1;
  rtcFallos = 0;
  rtcSincronizarEn = (uint32_t)time(nullptr) + despertar;

  bool ok = !cambio;  // lo pintado ya es lo correcto
  if (cambio) {
    const char *encabezados[] = {"X-Version"};
    http.begin(tls, API_BASE "/imagen");
    http.addHeader("Authorization", autorizacion);
    http.collectHeaders(encabezados, 1);
    int codigo = http.GET();
    String versionImg;
    if (codigo == 200) {
      int tam = http.getSize();
      if (tam < 0 || tam == IMG_BYTES) {
        DestinoBuffer destino(img, IMG_BYTES);
        int n = http.writeToStream(&destino);
        ok = n == IMG_BYTES && destino.n == IMG_BYTES;
      }
      versionImg = http.header("X-Version");
    }
    http.end();
    Serial.printf("fabOS: /imagen -> %d %s\n", codigo, ok ? "OK" : "fallo");
    if (ok) {
      WiFi.disconnect(true);
      WiFi.mode(WIFI_OFF);  // el refresco tarda unos segundos: sin radio gasta menos
      epdPines();
      delay(50);
      epdMostrar(img);
      guardarVersion(versionImg.length() ? versionImg : version);
      rtcAviso = 0;
    }
  }
  WiFi.disconnect(true);
  WiFi.mode(WIFI_OFF);
  if (!ok) falloDeSincronizacion("Sin imagen", "No se pudo descargar", "la imagen.");
  dormirHastaLoSiguiente();
}

// Un ciclo completo contra fabOS. Siempre termina durmiendo.
void cicloApi(esp_sleep_wakeup_cause_t causa, const String &red, const String &clave) {
  const char *motivo = "inicio";
  if (causa == ESP_SLEEP_WAKEUP_EXT1) motivo = "boton";
  else if (causa == ESP_SLEEP_WAKEUP_TIMER && !rtcForzarInicio) motivo = "programado";
  bool inicio = strcmp(motivo, "inicio") == 0;
  rtcForzarInicio = false;
  if (inicio) {  // se perdio el reloj o lo pintado no es la agenda: empezar de cero
    rtcVersion[0] = 0;
    rtcSinPlan = false;
    rtcSincronizarEn = 0;
    rtcCuadros = 0;
    rtcPintado = -1;
    rtcFallos = 0;
    rtcAviso = 0;
  }

  leerBateria();
  Serial.printf("fabOS: sincronizando, motivo=%s bateria=%d%% (%d mV)\n", motivo, batPct, batMv);

  WiFi.mode(WIFI_STA);
  WiFi.setHostname(NOMBRE_RED);
  WiFi.begin(red.c_str(), clave.c_str());
  uint32_t t0 = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - t0 < ESPERA_WIFI_API_MS) delay(50);
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("fabOS: sin WiFi");
    falloDeSincronizacion("Sin conexion", "No conecta a la red:", red.substring(0, 30));
  }

  WiFiClientSecure tls;
  configurarTls(tls);
  HTTPClient http;
  http.setReuse(true);  // las peticiones siguientes aprovechan la misma conexion TLS
  http.setConnectTimeout(10000);
  http.setTimeout(15000);
  String autorizacion = "Bearer " + fabosToken;

  // 1) Estado: contar la bateria y ver si hay programa nuevo
  String url = String(API_BASE "/estado?firmware=" FW_API "&motivo=") + motivo + "&rssi=" + String(WiFi.RSSI());
  if (batPct >= 0) url += "&bateria_pct=" + String(batPct) + "&bateria_mv=" + String(batMv);
  if (batCargando >= 0) url += "&cargando=" + String(batCargando);
  if (rtcSinPlan && rtcVersion[0]) url += "&version=" + String(rtcVersion);
  if (rtcDesfase != 0) url += "&desfase_s=" + String(constrain(rtcDesfase, -86400, 86400));

  http.begin(tls, url);
  http.addHeader("Authorization", autorizacion);
  http.addHeader("Accept", "application/json");
  int codigo = http.GET();
  String cuerpo = codigo > 0 ? http.getString() : "";
  http.end();
  Serial.printf("fabOS: /estado -> %d\n", codigo);

  if (codigo == 401) {
    Serial.println("fabOS: clave_invalida");
    WiFi.disconnect(true);
    WiFi.mode(WIFI_OFF);
    avisoClave();
    rtcSincronizarEn = 0;
    rtcCuadros = 0;
    dormir(DESPERTAR_MAX);
  }
  if (codigo == 429) dormir(ESPERA_429_S);
  if (codigo != 200) {
    if (codigo == 422) Serial.println("fabOS: parametro fuera de rango: " + cuerpo);
    falloDeSincronizacion("Sin servidor", "fabOS no respondio.", "");
  }

  confirmarFirmware();  // hablo con fabOS: esta version sirve

  String nueva = jsonValor(cuerpo, "ota_version");
  if (nueva.length() > 0 && nueva != FW_API) {
    actualizarFirmware(tls, http, nueva, jsonValor(cuerpo, "ota_md5"), jsonValor(cuerpo, "ota_bytes").toInt());
  }

  // 2) La agenda del dia
  if (!descargarPlan(http, tls, autorizacion, codigo)) {
    if (codigo == 404) {
      tls.stop();  // conexion nueva: no arrastrar lo que quedo sin leer
      cicloSinPlan(http, tls, autorizacion, cuerpo);
    }
    Serial.printf("fabOS: /plan -> %d fallo\n", codigo);
    falloDeSincronizacion("Sin agenda", "No se pudo descargar", "la agenda del dia.");
  }
  WiFi.disconnect(true);
  WiFi.mode(WIFI_OFF);  // de aqui al proximo dia no se vuelve a encender
  Serial.printf("fabOS: %u cuadros hasta %u\n", (unsigned)rtcCuadros, (unsigned)rtcSincronizarEn);

  rtcSinPlan = false;
  rtcVersion[0] = 0;
  rtcAviso = 0;
  pintarCuadro(true);
  dormirHastaLoSiguiente();
}

// Comando "TOKN" + clave + "\n" (clave vacia = quitarla). Responde "TOKEN OK" o "ERR ...".
void comandoToken(Stream &s) {
  String t = leerLinea(s, 3000);
  t.trim();
  if (t.length() > 0 && !tokenValido(t)) {
    s.println("ERR token no valido");
    return;
  }
  guardarToken(t);
  s.println(t.length() ? "TOKEN OK" : "TOKEN BORRADO");
}

// Al encender o reiniciar (no al despertar), escucha el USB un momento por si llega
// una clave nueva. Asi se puede grabar aunque la pantalla pase el resto del tiempo dormida.
void escucharTokenAlArrancar(uint32_t ms) {
  uint32_t ventana = 0, t0 = millis();
  while (millis() - t0 < ms) {
    while (Serial.available()) {
      ventana = (ventana << 8) | (uint8_t)Serial.read();
      if (ventana == MAGIC_TOKN) {
        comandoToken(Serial);
        Serial.flush();
        return;
      }
    }
    delay(5);
  }
}

// En modo configuracion con clave: pinta la direccion y vuelve a la agenda cuando toca.
void revisarConfig() {
  if (!configDibujada && WiFi.status() == WL_CONNECTED) {
    configDibujada = true;
    dibujarConfig();
  }
  if (salirConfigEn != 0 && (int32_t)(millis() - salirConfigEn) >= 0) salirConfig();
  if (hayWifiGuardado && millis() - ultimaActividad > CONFIG_INACTIVO_MS) salirConfig();
}

// ---------------- Comandos ----------------

void recibirImagen(Stream &s) {
  size_t n = leerExacto(s, img, IMG_BYTES, 3000);
  if (n != IMG_BYTES) {
    s.printf("ERR incompleto %u/%u\n", (unsigned)n, (unsigned)IMG_BYTES);
    return;
  }
  uint8_t c[4];
  if (leerExacto(s, c, 4, 3000) != 4) {
    s.println("ERR sin crc");
    return;
  }
  uint32_t esperado = (uint32_t)c[0] | ((uint32_t)c[1] << 8) | ((uint32_t)c[2] << 16) | ((uint32_t)c[3] << 24);
  if (crc32(img, IMG_BYTES) != esperado) {
    s.println("ERR crc");
    return;
  }
  s.println("OK");
  uint32_t ms = epdMostrar(img);
  s.printf("DONE %u\n", (unsigned)ms);
}

void comandoWifi(Stream &s) {
  String red = leerLinea(s, 3000);
  String clave = leerLinea(s, 3000);
  if (red.length() == 0) {
    s.println("ERR wifi sin nombre de red");
    return;
  }
  if (conectarWifi(red, clave)) {
    informar(s);
    dibujarEstadoWifi();
  } else {
    s.println("ERR wifi no se pudo conectar");
  }
}

void procesar(Stream &s, uint32_t &ventana) {
  if (s.available()) ultimaActividad = millis();
  while (s.available()) {
    ventana = (ventana << 8) | (uint8_t)s.read();
    if (ventana == MAGIC_PING) {
      ventana = 0;
      s.println("PONG");
    } else if (ventana == MAGIC_INFO) {
      ventana = 0;
      informar(s);
    } else if (ventana == MAGIC_IMG1) {
      ventana = 0;
      recibirImagen(s);
    } else if (ventana == MAGIC_WIFI) {
      ventana = 0;
      comandoWifi(s);
    } else if (ventana == MAGIC_TOKN) {
      ventana = 0;
      comandoToken(s);
    } else if (ventana == MAGIC_APMD) {
      ventana = 0;
      apForzado = true;
      reintentando = false;
      iniciarAp();
      informar(s);
    }
  }
}

// ---------------- Pagina web de configuracion ----------------

void paginaInicio() {
  web.send_P(200, "text/html", PAGINA_HTML);
}

// Estado en lineas clave=valor para la pagina.
void paginaEstado() {
  String e = "wifi=";
  if (WiFi.status() == WL_CONNECTED) {
    e += "Conectada a \"" + WiFi.SSID() + "\" - IP " + WiFi.localIP().toString();
  } else {
    e += "Sin WiFi. Red propia (AP): " AP_NOMBRE " - IP " + WiFi.softAPIP().toString();
  }
  e += "\nhora=" + String(relojValido() ? (uint32_t)time(nullptr) : 0);
  e += "\nalmacen=" + descripcionAlmacen();
  e += "\nversion=" VERSION_FW;
  e += "\ncarrusel=" + String(carActivo ? 1 : 0) + ";" + String(carMin);
  e += "\nactual=" + (pantallaEsGaleria ? actualArchivo : String(""));
  e += "\nbotones=";
  for (int i = 0; i < 5; i++) e += digitalRead(BOTONES[i]) ? '1' : '0';
  e += "\nfabos=";
  if (fabosToken.length() >= 4) e += "1;" + fabosToken.substring(fabosToken.length() - 4);
  else e += "0";
  if (sdFallo && sdDetectada) e += "\naviso=Hay una tarjeta SD puesta pero no se puede leer: tiene que estar en formato FAT32.";
  else if (sdFallo) e += "\naviso=No se detecta ninguna tarjeta SD.";
  web.send(200, "text/plain; charset=utf-8", e);
}

// El navegador le pasa su hora. Solo se usa si la placa no la tiene ya por internet.
void paginaHora() {
  uint32_t t = (uint32_t)strtoul(web.arg("t").c_str(), nullptr, 10);
  if (t > 1700000000 && (!relojValido() || WiFi.status() != WL_CONNECTED)) {
    struct timeval tv = { (time_t)t, 0 };
    settimeofday(&tv, nullptr);
  }
  web.send(200, "text/plain", "OK");
}

int valorHex(char c) {
  if (c >= '0' && c <= '9') return c - '0';
  if (c >= 'a' && c <= 'f') return c - 'a' + 10;
  if (c >= 'A' && c <= 'F') return c - 'A' + 10;
  return -1;
}

// Recibe la imagen como texto hexadecimal (30000 caracteres = 15000 bytes, 1 = negro).
// Parametros en la URL: mostrar=0/1 (por defecto 1), guardar=0/1, nombre=etiqueta.
// Pasa a `img` la imagen que viene en el cuerpo de la peticion. Si no vale, responde
// con el error y devuelve false.
bool hexAImg() {
  const String &h = web.arg("plain");
  if (h.length() != IMG_BYTES * 2) {
    web.send(400, "text/plain", "tamano de imagen incorrecto");
    return false;
  }
  for (int i = 0; i < IMG_BYTES; i++) {
    int a = valorHex(h[2 * i]), b = valorHex(h[2 * i + 1]);
    if (a < 0 || b < 0) {
      web.send(400, "text/plain", "datos no validos");
      return false;
    }
    img[i] = (uint8_t)((a << 4) | b);
  }
  return true;
}

void paginaCrono() {
  String r = "libre=";
  r += (almacen && almacen->exists(ARCH_LIBRE)) ? "1\n" : "0\n";
  for (int i = 0; i < nCronos; i++) {
    r += String(cronos[i].id) + ";" + String(cronos[i].dia) + ";" + String(cronos[i].ini) + ";" +
         String(cronos[i].fin) + ";" + cronos[i].texto + "\n";
  }
  web.send(200, "text/plain; charset=utf-8", r);
}

// Parametros en la URL: dia (0 = lunes), ini y fin (minutos del dia), tz (minutos que
// hay que sumar a UTC) y texto. En el cuerpo, el cartel ya dibujado.
void paginaCronoAgregar() {
  long dia = web.arg("dia").toInt(), ini = web.arg("ini").toInt(), fin = web.arg("fin").toInt();
  if (web.arg("dia").length() == 0 || dia < 0 || dia > 6 || ini < 0 || fin > 1440 || ini >= fin) {
    web.send(400, "text/plain", "dia u horas no validos");
    return;
  }
  if (!almacen) {
    web.send(500, "text/plain", "no hay donde guardar");
    return;
  }
  if (nCronos >= MAX_CRONO) {
    web.send(400, "text/plain", "el cronograma esta lleno");
    return;
  }
  if (!hexAImg()) return;
  String texto = web.arg("texto");
  texto.replace(";", ",");
  texto.replace("\r", " ");
  texto.replace("\n", " ");
  texto.trim();
  Crono &x = cronos[nCronos];
  x.id = sigCronoId;
  x.dia = (uint8_t)dia;
  x.ini = (uint16_t)ini;
  x.fin = (uint16_t)fin;
  strlcpy(x.texto, texto.c_str(), sizeof(x.texto));
  if (!escribirBin(rutaCrono(x.id), img)) {
    web.send(500, "text/plain", "no se pudo guardar");
    return;
  }
  sigCronoId++;
  nCronos++;
  if (web.arg("tz").length() > 0) cronoTz = web.arg("tz").toInt();
  guardarCronos();
  web.send(200, "text/plain", "OK " + String(x.id));
}

// Cartel que se muestra al terminar una clase si no empieza otra.
void paginaCronoLibre() {
  if (!hexAImg()) return;
  if (!escribirBin(ARCH_LIBRE, img)) {
    web.send(500, "text/plain", "no se pudo guardar");
    return;
  }
  web.send(200, "text/plain", "OK");
}

// id=<numero> quita una clase; id=todos vacia el cronograma.
void paginaCronoBorrar() {
  String id = web.arg("id");
  if (id == "todos") {
    for (int i = 0; i < nCronos; i++) almacen->remove(rutaCrono(cronos[i].id));
    nCronos = 0;
    guardarCronos();
    web.send(200, "text/plain", "OK");
    return;
  }
  uint32_t n = (uint32_t)strtoul(id.c_str(), nullptr, 10);
  for (int i = 0; i < nCronos; i++) {
    if (cronos[i].id == n) {
      almacen->remove(rutaCrono(n));
      for (int k = i; k < nCronos - 1; k++) cronos[k] = cronos[k + 1];
      nCronos--;
      guardarCronos();
      web.send(200, "text/plain", "OK");
      return;
    }
  }
  web.send(404, "text/plain", "no existe");
}

void paginaImg() {
  if (!hexAImg()) return;
  String archivo;
  if (web.arg("guardar") == "1") {
    archivo = guardarImagen(img, web.arg("nombre"));
    if (archivo.length() == 0) {
      web.send(500, "text/plain", "no se pudo guardar la imagen");
      return;
    }
  }
  if (web.arg("mostrar") != "0") epdMostrar(img);
  web.send(200, "text/plain", "OK " + archivo);
}

void paginaLista() {
  String r;
  if (almacen) {
    File dir = almacen->open(DIR_IMG);
    if (dir && dir.isDirectory()) {
      for (File e = dir.openNextFile(); e; e = dir.openNextFile()) {
        String n = e.name();
        int b = n.lastIndexOf('/');
        if (b >= 0) n = n.substring(b + 1);
        if (!e.isDirectory() && nombreValido(n) && e.size() == IMG_BYTES) r += n + "\n";
        e.close();
      }
    }
  }
  web.send(200, "text/plain", r);
}

void paginaBin() {
  String n = web.arg("f");
  if (!almacen || !nombreValido(n) || !almacen->exists(rutaImagen(n))) {
    web.send(404, "text/plain", "no existe");
    return;
  }
  File f = almacen->open(rutaImagen(n), FILE_READ);
  web.streamFile(f, "application/octet-stream");
  f.close();
}

void paginaMostrar() {
  if (!mostrarArchivo(web.arg("f"))) {
    web.send(404, "text/plain", "no se pudo leer esa imagen");
    return;
  }
  web.send(200, "text/plain", "OK");
}

// Pasa a la imagen siguiente o anterior de la galeria (dir=1 o dir=-1).
void paginaPasar() {
  if (!mostrarVecina(web.arg("dir") == "-1" ? -1 : 1)) {
    web.send(404, "text/plain", "no hay imagenes guardadas");
    return;
  }
  web.send(200, "text/plain", "OK " + actualArchivo);
}

void paginaCarrusel() {
  uint32_t m = (uint32_t)strtoul(web.arg("min").c_str(), nullptr, 10);
  if (m < 1 || m > 1440) {
    web.send(400, "text/plain", "los minutos tienen que estar entre 1 y 1440");
    return;
  }
  carMin = m;
  carActivo = web.arg("activo") == "1";
  guardarCarrusel();
  ultimoCambio = millis();
  web.send(200, "text/plain", "OK");
}

void paginaBorrar() {
  String n = web.arg("f");
  if (!almacen || !nombreValido(n) || !almacen->remove(rutaImagen(n))) {
    web.send(404, "text/plain", "no se pudo borrar");
    return;
  }
  bool cambio = false;
  for (int i = nProgs - 1; i >= 0; i--) {
    if (n == progs[i].f) {
      progs[i] = progs[nProgs - 1];
      nProgs--;
      cambio = true;
    }
  }
  if (cambio) guardarProgs();
  web.send(200, "text/plain", "OK");
}

void paginaProg() {
  String r;
  for (int i = 0; i < nProgs; i++) {
    r += String(progs[i].id) + ";" + String(progs[i].t) + ";" + String(progs[i].rep) + ";" + progs[i].f + "\n";
  }
  web.send(200, "text/plain", r);
}

void paginaProgramar() {
  String n = web.arg("f");
  uint32_t t = (uint32_t)strtoul(web.arg("t").c_str(), nullptr, 10);
  if (!almacen || !nombreValido(n) || !almacen->exists(rutaImagen(n))) {
    web.send(404, "text/plain", "esa imagen no existe");
    return;
  }
  if (t < 1700000000) {
    web.send(400, "text/plain", "fecha no valida");
    return;
  }
  if (nProgs >= MAX_PROG) {
    web.send(400, "text/plain", "hay demasiados envios programados");
    return;
  }
  progs[nProgs].id = sigProgId++;
  progs[nProgs].t = t;
  progs[nProgs].rep = web.arg("rep") == "1" ? 1 : 0;
  strlcpy(progs[nProgs].f, n.c_str(), sizeof(progs[nProgs].f));
  nProgs++;
  guardarProgs();
  web.send(200, "text/plain", "OK");
}

void paginaDesprogramar() {
  uint32_t id = (uint32_t)strtoul(web.arg("id").c_str(), nullptr, 10);
  for (int i = 0; i < nProgs; i++) {
    if (progs[i].id == id) {
      progs[i] = progs[nProgs - 1];
      nProgs--;
      guardarProgs();
      web.send(200, "text/plain", "OK");
      return;
    }
  }
  web.send(404, "text/plain", "no existe");
}
// Formatea la tarjeta SD en FAT32 (borra todo su contenido) y reinicia la placa.
// Se pide desde la pagina y se ejecuta en loop() porque tarda varios minutos.
static bool formatearPendiente = false;

void paginaFormatear() {
  if (web.arg("confirmar") != "SI") {
    web.send(400, "text/plain", "falta confirmar");
    return;
  }
  if (almacenEsSd) {
    web.send(400, "text/plain", "la tarjeta ya funciona, no hace falta formatearla");
    return;
  }
  formatearPendiente = true;
  web.send(200, "text/plain", "OK");
}

void formatearSd() {
  SD.end();
  // El ultimo parametro pide formatear si la tarjeta no tiene un sistema de archivos legible
  SD.begin(SD_CS, spiSD, 20000000, "/sd", 5, true);
  delay(200);
  ESP.restart();
}

// Actualizacion del programa por la red: el navegador sube el archivo .bin.
void paginaActualizarDatos() {
  HTTPUpload &up = web.upload();
  if (up.status == UPLOAD_FILE_START) {
    otaError = "";
    if (!Update.begin(UPDATE_SIZE_UNKNOWN)) otaError = Update.errorString();
  } else if (up.status == UPLOAD_FILE_WRITE) {
    if (otaError.length() == 0 && Update.write(up.buf, up.currentSize) != up.currentSize) {
      otaError = Update.errorString();
    }
  } else if (up.status == UPLOAD_FILE_END) {
    if (otaError.length() == 0 && !Update.end(true)) otaError = Update.errorString();
  } else if (up.status == UPLOAD_FILE_ABORTED) {
    Update.abort();
    otaError = "la subida se interrumpio";
  }
}

void paginaActualizarFin() {
  if (otaError.length() > 0 || !Update.isFinished()) {
    if (otaError.length() == 0) otaError = "no llego ningun archivo";
    Update.abort();
    web.send(500, "text/plain", "no se actualizo: " + otaError);
    return;
  }
  web.send(200, "text/plain", "OK");
  reiniciarPendiente = true;
}

// Clave de fabOS. accion=guardar (la clave va en el cuerpo), quitar o salir.
void paginaFabos() {
  String accion = web.arg("accion");
  if (accion == "guardar") {
    String t = web.arg("plain");
    t.trim();
    if (!tokenValido(t)) {
      web.send(400, "text/plain", "esa clave no parece valida");
      return;
    }
    guardarToken(t);
    configDibujada = false;
    if (!hayWifiGuardado) {
      web.send(200, "text/plain", "SIN_WIFI");
      return;
    }
    web.send(200, "text/plain", "OK");
    programarSalidaConfig(1500);
  } else if (accion == "quitar") {
    guardarToken("");
    salirConfigEn = 0;
    web.send(200, "text/plain", "OK");
  } else if (accion == "salir") {
    if (fabosToken.length() == 0 || !hayWifiGuardado) {
      web.send(400, "text/plain", "falta la clave de fabOS o el WiFi");
      return;
    }
    web.send(200, "text/plain", "OK");
    programarSalidaConfig(1500);
  } else {
    web.send(400, "text/plain", "accion no valida");
  }
}

void paginaWifi() {
  String red = web.arg("red");
  if (red.length() == 0) {
    web.send(400, "text/plain", "Falta el nombre de la red");
    return;
  }
  String t = web.arg("fabos");
  t.trim();
  if (t.length() > 0) {
    if (!tokenValido(t)) {
      web.send(400, "text/plain", "La clave de fabOS no parece valida");
      return;
    }
    guardarToken(t);
  }
  webRed = red;
  webClave = web.arg("clave");
  webPendiente = true;
  web.send(200, "text/html",
           F("<!DOCTYPE html><html><head><meta charset='utf-8'>"
             "<meta name='viewport' content='width=device-width,initial-scale=1'></head>"
             "<body style='font-family:sans-serif;margin:24px'><h2>Conectando...</h2>"
             "<p>Mira la pantalla: en unos 20 segundos mostrara <b>WiFi OK</b> con la nueva "
             "direccion, o seguira en <b>Modo AP</b> si no pudo conectarse.</p>"
             "<p>Si pusiste la clave de fabOS, enseguida mostrara la agenda del salon.</p></body></html>"));
}

// ---------------- Servicios de red ----------------

void atenderRed() {
  bool sta = WiFi.status() == WL_CONNECTED;
  if (sta) conectoAlgunaVez = true;

  // Sin conexion tras el arranque: crear la red propia
  if (!sta && !apActivo && !conectoAlgunaVez && millis() - inicioIntento > ESPERA_WIFI_MS) {
    iniciarAp();
  }

  // Tras conectarse a un WiFi desde el modo AP, apagar la red propia al rato
  if (apActivo && apagarApEn != 0 && (int32_t)(millis() - apagarApEn) >= 0) {
    if (sta) apagarAp();
    else apagarApEn = 0;
  }

  bool redLista = sta || apActivo;
  if (redLista && !serviciosActivos) {
    servidor.begin();
    web.begin();
    serviciosActivos = true;
  }
  if (sta && !mdnsActivo) {
    configTime(0, 0, "pool.ntp.org", "time.google.com");  // reloj por internet (UTC)
    if (MDNS.begin(NOMBRE_RED)) {
      MDNS.addService("epaper", "tcp", PUERTO_TCP);
      MDNS.addService("http", "tcp", 80);
      mdnsActivo = true;
    }
  } else if (!sta && mdnsActivo) {
    MDNS.end();
    mdnsActivo = false;
  }
  if (!serviciosActivos) return;

  web.handleClient();
  if (reiniciarPendiente) {
    delay(500);  // dejar salir la respuesta HTTP
    ESP.restart();
  }
  if (formatearPendiente) {
    formatearPendiente = false;
    delay(300);  // dejar salir la respuesta HTTP
    formatearSd();
  }
  if (webPendiente) {
    webPendiente = false;
    delay(300);  // dejar salir la respuesta HTTP
    if (conectarWifi(webRed, webClave)) {
      dibujarEstadoWifi();
      configDibujada = true;
      if (fabosToken.length() > 0) programarSalidaConfig(5000);
    }
    webClave = "";
  }

  if (!cliente || !cliente.connected()) {
    WiFiClient nuevo = servidor.accept();
    if (nuevo) {
      cliente = nuevo;
      cliente.setNoDelay(true);
      ventanaRed = 0;
    }
  }
  if (cliente && cliente.connected()) procesar(cliente, ventanaRed);
}

void setup() {
  Serial.setRxBufferSize(4096);
  Serial.begin(115200);

  soltarPinesDeDormir();
  esp_sleep_wakeup_cause_t causa = esp_sleep_get_wakeup_cause();

  prefs.begin("wifi", true);
  String red = prefs.getString("red", "");
  String clave = prefs.getString("clave", "");
  prefs.end();
  hayWifiGuardado = red.length() > 0;
  if (causa == ESP_SLEEP_WAKEUP_UNDEFINED) escucharTokenAlArrancar(1500);
  cargarToken();

  // Con clave y WiFi la pantalla trabaja a ciclos (cicloApi termina durmiendo).
  // Mantener pulsado "menu" al despertarla o encenderla abre la configuracion.
  if (fabosToken.length() > 0 && hayWifiGuardado) {
    bool pideConfig = causa != ESP_SLEEP_WAKEUP_TIMER && mantenidoAlArrancar(BTN_HOME, PULSACION_CONFIG_MS);
    if (!pideConfig) {
      // Solo se enciende el WiFi a la hora fijada, al pulsar «salir» o al encender.
      bool salir = causa == ESP_SLEEP_WAKEUP_EXT1 && (esp_sleep_get_ext1_wakeup_status() & (1ULL << BTN_EXIT));
      bool tocaPorHora = causa == ESP_SLEEP_WAKEUP_TIMER &&
                         (rtcForzarInicio || (uint32_t)time(nullptr) + MARGEN_CUADRO_S >= rtcSincronizarEn);
      bool botonSinPlan = rtcSinPlan && causa == ESP_SLEEP_WAKEUP_EXT1;  // como la Version 2
      if (causa == ESP_SLEEP_WAKEUP_UNDEFINED || salir || tocaPorHora || botonSinPlan) cicloApi(causa, red, clave);
      pintarCuadro(false);
      dormirHastaLoSiguiente();
    }
    epdPines();
    delay(50);
    dibujarLineas("Configuracion", "Conectando al WiFi...", "Suelta el boton", "", "");
  }
  ultimaActividad = millis();

  epdPines();
  delay(50);
  iniciarAlmacen();
  cargarProgs();
  cargarCronos();
  cargarCarrusel();
  iniciarBotones();

  // Cada peticion cuenta como uso (para la salida automatica del modo configuracion)
#define RUTA(ruta, metodo, fn) web.on(ruta, metodo, []() { ultimaActividad = millis(); fn(); })
  RUTA("/", HTTP_GET, paginaInicio);
  RUTA("/wifi", HTTP_POST, paginaWifi);
  RUTA("/fabos", HTTP_POST, paginaFabos);
  RUTA("/estado", HTTP_GET, paginaEstado);
  RUTA("/img", HTTP_POST, paginaImg);
  RUTA("/hora", HTTP_POST, paginaHora);
  RUTA("/lista", HTTP_GET, paginaLista);
  RUTA("/bin", HTTP_GET, paginaBin);
  RUTA("/mostrar", HTTP_POST, paginaMostrar);
  RUTA("/borrar", HTTP_POST, paginaBorrar);
  RUTA("/prog", HTTP_GET, paginaProg);
  RUTA("/programar", HTTP_POST, paginaProgramar);
  RUTA("/desprogramar", HTTP_POST, paginaDesprogramar);
  RUTA("/formatear-sd", HTTP_POST, paginaFormatear);
  RUTA("/crono", HTTP_GET, paginaCrono);
  RUTA("/crono-agregar", HTTP_POST, paginaCronoAgregar);
  RUTA("/crono-libre", HTTP_POST, paginaCronoLibre);
  RUTA("/crono-borrar", HTTP_POST, paginaCronoBorrar);
  web.on("/actualizar", HTTP_POST, paginaActualizarFin, []() {
    ultimaActividad = millis();
    paginaActualizarDatos();
  });
  RUTA("/pasar", HTTP_POST, paginaPasar);
  RUTA("/carrusel", HTTP_POST, paginaCarrusel);

  confirmarFirmware();
  Serial.println("READY");

  if (hayWifiGuardado) {
    WiFi.mode(WIFI_STA);
    WiFi.setHostname(NOMBRE_RED);
    WiFi.setAutoReconnect(true);
    WiFi.begin(red.c_str(), clave.c_str());
    inicioIntento = millis();
  } else {
    iniciarAp();
  }
}

void loop() {
  procesar(Serial, ventanaSerie);
  atenderRed();
  revisarReconexion();
  if (fabosToken.length() > 0) {
    revisarConfig();  // con fabOS, la galeria y el cronograma locales no pintan nada
  } else {
    revisarProgs();
    revisarCrono();
    revisarCarrusel();
  }
  revisarBotones();
  delay(2);
}

