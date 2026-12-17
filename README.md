<p><img src="assets/images/waterbonia-logo.svg" alt="WaterBonia, Smart Water Dispenser" width="360"></p>

# WaterBonia: An Automatic Web and Sensor-Based Water Dispensing System

WaterBonia is an IoT water dispenser. The user chooses **Cup** or **Tumbler** on a website, places a container, and taps **Dispense Water**. An IR sensor checks that the container is there, an ESP32 runs the pump, and the pump stops by itself.

Final project for **IT 114 – Advanced Human Computer Interaction**, Caraga State University – Cabadbaran Campus.

| | |
|---|---|
| **Section** | BSIT4-IBMD4 |
| **Members** | Edrian C. Prones, Francine Kaye P. Bayang, Jan Michael Angelu M. Bustillo |
| **Instructor** | Rexon L. Timbal |
| **Figma design** | [Open in Figma](https://www.figma.com/make/yAx0sSvpL7qjvXzvCF7VoY/WaterBonia--An-Automatic-Web--and-Sensor-Based-Water-Dispensing-System) |

<img src="docs/images/machine.jpg" alt="The finished WaterBonia machine with a cup under the spout" width="320">

## Features

- Choose Cup (250 mL) or Tumbler (500 mL) on a phone or computer
- Container detection before and during dispensing
- Automatic stop when the set time ends or when the container is removed
- Live device status and dispensing progress
- Dashboard, activity logs, alerts and analytics
- Pump calibration that computes the pump time from the amount in mL

## How it works

```mermaid
flowchart LR
    U[User] <--> W[PHP website]
    W <--> D[(MySQL)]
    W <-->|Wi-Fi, HTTP| E[ESP32]
    S[IR sensor] --> E
    E --> R[Relay]
    R --> P[Water pump]
```

1. The user chooses a container and taps **Dispense Water**.
2. The website checks the device and saves the order in the database.
3. The ESP32 gets the order over Wi-Fi and checks the IR sensor again.
4. The ESP32 turns on the relay and the pump, and runs its own timer.
5. The pump stops when the time ends or the container is removed. It can never run longer than 30 seconds.
6. The ESP32 reports the result, and the website shows it and saves it in the logs.

The timer and safety stop run inside the ESP32, so the pump still stops if the Wi-Fi is lost.

## Hardware

| Component | Qty | Purpose |
|---|---|---|
| ESP32 board (30-pin, USB-C) | 1 | Main controller with Wi-Fi |
| IR sensor module | 1 | Detects the cup or tumbler |
| 5V relay module | 1 | Switches the pump on and off |
| Mini water pump | 1 | Moves water to the container |
| 5V power module | 1 | Gives 5V to the pump |
| 9V battery | 1 | Power source of the power module |
| Clear tube | 1 | Carries water to the spout |
| Machine case | 1 | Holds all parts, 12 in × 8.4 in |

The ESP32, IR sensor and relay are powered through USB-C. The pump has its own power and never takes power from an ESP32 pin.

<img src="docs/images/hardware-parts.jpg" alt="Electronic parts laid out: battery, power module, ESP32, IR sensor, relay, pump and tube" width="640">

### Wiring

| Part and pin | Connects to |
|---|---|
| IR sensor OUT | ESP32 GPIO 18 (LOW means a container is detected) |
| IR sensor VCC, GND | ESP32 3V3, GND |
| Relay IN | ESP32 GPIO 23 (LOW turns the relay on) |
| Relay VCC, GND | ESP32 VIN (5V), GND |
| Power module +5V | Relay COM |
| Relay NO | Pump positive (+) |
| Pump negative (−) | Power module GND |
| Relay NC | Not connected |

We simulated the circuit in Wokwi before building the hardware. In the simulation, a motion sensor stands in for the IR sensor and an LED stands in for the pump.

<img src="docs/images/wokwi-simulation.png" alt="Wokwi simulation of the ESP32, sensor, relay and LEDs" width="640">

## User interface

### Figma design

Our first interface design, made before building the system:

![Figma design of the Dispense Water page](docs/images/figma-design.jpg)

### Final website

The screenshots use sample data.

| Choose a container | Place the container |
|---|---|
| ![Choose Cup or Tumbler](docs/images/final-choose.jpg) | ![Container detected and ready](docs/images/final-place.jpg) |
| **Dispensing** | **Dashboard** |
| ![Dispensing progress](docs/images/final-dispense.jpg) | ![Dashboard](docs/images/final-dashboard.jpg) |

### What changed from the design

| Change | Reason |
|---|---|
| Demo mode removed | The page now shows the real device status |
| Pump time added | Users can see how long filling takes |
| Login removed | Anyone can get water in fewer steps |
| New logo and colors | The website matches the machine, and errors are clearly red |

### HCI principles applied

| Principle | Where it is applied |
|---|---|
| Visibility | Four steps and a DEVICE ONLINE badge |
| Feedback | Live progress, then a clear result message |
| Constraints | The Dispense button is disabled until a container is detected |
| Fitts' Law | Large container cards and a wide Dispense button |
| Accessibility | Status uses words as well as color, with keyboard support and labels |

No formal accessibility test has been done.

## Software and tools

| Part | Tools |
|---|---|
| Device program | Arduino C++, Arduino IDE, cJSON |
| Website | PHP (PDO), JavaScript, HTML, CSS |
| Database and server | MySQL/MariaDB and Apache through XAMPP |
| Design and simulation | Figma, Wokwi |
| Version control | Git, GitHub |

## Setup

### Website and database

1. Copy this folder to `C:\xampp\htdocs\WaterBonia`.
2. Start **Apache** and **MySQL** in XAMPP.
3. For a **new** installation, import these files from `database/` in this order:
   1. `waterbonia.sql`
   2. `api_migration.sql`
   3. `dispensing_v2_migration.sql`
   4. `execution_portal_migration.sql`
   5. `timer_integration_migration.sql`
   6. `controller_readiness_migration.sql`
4. Open `http://localhost/WaterBonia/`.
5. In **Devices**, register the ESP32 and generate its token. The token is shown only once.
6. In **Settings**, select the device, then set the pump calibration and container amounts. Dispensing stays disabled until these are set.

If you already have a database, back it up and apply only the missing files. See [database/README.md](database/README.md).

### ESP32

1. Open `esp32/WaterBoniaTimer/WaterBoniaTimer.ino` in Arduino IDE.
2. Copy `config.example.h` to `config.local.h` in the same folder. Fill in the pins, Wi-Fi details, device token and your computer's network address.
3. Select **ESP32 Dev Module** and the correct port, then upload.
4. Check that the website shows **DEVICE ONLINE**.

The ESP32 and the computer must be on the same 2.4 GHz Wi-Fi, and Windows Firewall must allow Apache on that network. Git ignores `config.local.h`, so never put passwords or tokens in other files.

The older code in `esp32/src` is kept for reference only. It was written for different hardware.

## Project structure

| Folder | Contents |
|---|---|
| `pages/` | Website pages |
| `api/` | Endpoints used by the ESP32 |
| `config/` | Database, portal and timer settings |
| `database/` | Database setup and updates |
| `esp32/` | Device program |
| `assets/` | Styles, scripts and logo |
| `docs/` | Technical documents and images |
| `tests/` | Automated tests |

## Tests

```text
node tests/timer_controller_test.cjs
node tests/timer_ui_test.cjs
node tests/portal_navigation_test.cjs
php tests/portal_safety_test.php
php tests/portal_activity_test.php
php tests/timer_sensor_state_test.php
python tests/run_timer_db_test.py
python tests/run_timer_http_test.py
```

The Python tests use a temporary database. They do not touch the real database or the machine.

## Limitations

- The water amount is an **estimate** based on pump time. There is no flow sensor or load cell.
- A weak battery makes the pump slower, so the amount can change. Recalibrate when needed.
- The system has one dispensing station and works on a local Wi-Fi network.
- It does not check the water level or water quality.

## More documentation

- [Hardware integration and API details](docs/timer-hardware-integration.md)
- [Database](database/README.md)
- [ESP32 program](esp32/README.md)
- [Device API](api/README.md)
