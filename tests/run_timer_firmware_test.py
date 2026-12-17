"""Evaluate actual C++ firmware rules without network access or hardware.

Uses a host C++ compiler when available; otherwise the installed ESP32 compiler
evaluates every static_assert at compile time. Does not read local credentials.
"""
from pathlib import Path
import os
import re
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
source = root / 'tests' / 'timer_rules_test.cpp'
compiler = next((shutil.which(name) for name in ('g++', 'clang++', 'c++') if shutil.which(name)), None)
host = compiler is not None
if compiler is None:
    data_paths = [Path(os.environ['ARDUINO_DIRECTORIES_DATA'])] if os.environ.get('ARDUINO_DIRECTORIES_DATA') else []
    if os.environ.get('LOCALAPPDATA'):
        data_paths.append(Path(os.environ['LOCALAPPDATA']) / 'Arduino15')
    # Desktop isolation can redirect LOCALAPPDATA while the installed core stays
    # in the user's normal Arduino data folder.
    data_paths.append(Path.home() / 'AppData' / 'Local' / 'Arduino15')
    candidates = [path for data in data_paths for path in sorted(
        (data / 'packages' / 'esp32' / 'tools' / 'esp-x32').glob('*/bin/xtensa-esp32-elf-g++.exe'))]
    if not candidates:
        raise RuntimeError('Install a host C++ compiler or the Arduino ESP32 toolchain to check firmware rules.')
    compiler = str(candidates[-1])

(root / 'tmp').mkdir(exist_ok=True)
with tempfile.TemporaryDirectory(prefix='timer-rules-', dir=root / 'tmp') as directory:
    output = Path(directory) / ('timer-rules.exe' if os.name == 'nt' else 'timer-rules')
    command = [compiler, '-std=c++14', '-Wall', '-Wextra', '-Werror', str(source)]
    command += ['-o', str(output)] if host else ['-fsyntax-only']
    subprocess.run(command, check=True, cwd=root)
    if host:
        subprocess.run([str(output)], check=True, cwd=root)
    count = len(re.findall(r'^WB_CHECK\(', source.read_text(), re.MULTILINE))
    mode = 'host execution' if host else 'ESP32 compiler static assertions'
    print(f'PASS: {count} actual firmware timer/readiness checks ({mode}). No device, network or private configuration accessed.')
