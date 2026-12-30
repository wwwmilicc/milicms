//! Packs the bundled PHP into OUT_DIR/php.bin and the CMS program of cms\mili into OUT_DIR/mili.bin, and compiles
//! the exe's file icon and manifest.
//!
//! Both bins are the deflate of: for each file, [name length u32][name][data length u32][data], little-endian.

use std::path::{Path, PathBuf};
use std::{env, fs, process::Command};

/// The PHP extensions the CMS uses. The DLLs they need are found with deplister.exe below.
const EXTENSIONS: [&str; 7] = ["fileinfo", "gd", "mbstring", "opcache", "openssl", "pdo_sqlite", "zip"];

fn main() {
    let out = PathBuf::from(env::var_os("OUT_DIR").unwrap());
    let php = php_dir();
    for file in ["build.rs", "app.rc", "app.manifest", "../doc/ICO.ico"] {
        println!("cargo:rerun-if-changed={file}");
    }

    // php.exe, php8.dll, the extensions, and every DLL of the PHP folder they need, as deplister.exe reports it.
    let mut files: Vec<String> = vec!["php.exe".into(), "php8.dll".into()];
    files.extend(EXTENSIONS.map(|e| format!("ext\\php_{e}.dll")));
    let mut i = 0;
    while i < files.len() {
        let deps = Command::new(php.join("deplister.exe")).arg(php.join(&files[i])).current_dir(&php).output();
        for line in String::from_utf8_lossy(&deps.expect("deplister.exe").stdout).lines() {
            let dll = line.split(',').next().unwrap_or("").trim();
            if !dll.is_empty() && php.join(dll).is_file() && !files.iter().any(|f| f.eq_ignore_ascii_case(dll)) {
                files.push(dll.to_string());
            }
        }
        i += 1;
    }
    let mut entries: Vec<(String, PathBuf)> = files.iter().map(|f| (f.clone(), php.join(f))).collect();
    entries.push(("license.txt".into(), php.join("license.txt")));
    let crt = vc_runtime_dir();
    for dll in ["vcruntime140.dll", "vcruntime140_1.dll"] {
        entries.push((dll.into(), crt.join(dll)));
    }

    let mut blob = Vec::new();
    for (name, path) in &entries {
        println!("cargo:rerun-if-changed={}", path.display());
        let data = fs::read(path).unwrap_or_else(|e| panic!("{}: {e}", path.display()));
        blob.extend((name.len() as u32).to_le_bytes());
        blob.extend(name.as_bytes());
        blob.extend((data.len() as u32).to_le_bytes());
        blob.extend(data);
    }
    let version = Command::new(php.join("php.exe")).args(["-n", "-r", "echo PHP_VERSION;"]).output().expect("php.exe");
    let version = String::from_utf8(version.stdout).unwrap();
    // The exe extracts PHP to %LOCALAPPDATA%\cms-debugger\<this>.
    println!("cargo:rustc-env=PHP_BUNDLE=php-{}-{:08x}", version.trim(), fnv1a(&blob) >> 32);
    fs::write(out.join("php.bin"), miniz_oxide::deflate::compress_to_vec(&blob, 9)).unwrap();

    // The CMS program of cms\mili: what the exe runs without a site, the
    // tags and 生成模板. Not its data, the admin's pages (public, views) or config.php.
    let program = Path::new("../../cms/mili");
    let mut files = Vec::new();
    for part in ["debugger.php", "app", "vendor"] {
        println!("cargo:rerun-if-changed={}", program.join(part).display());
        walk(&program.join(part), &mut files);
    }
    assert!(files.len() > 100, "cms\\mili has no program");
    files.sort();
    let mut blob = Vec::new();
    for path in &files {
        let name = format!("mili\\{}", path.strip_prefix(program).unwrap().to_string_lossy().replace('/', "\\"));
        let data = fs::read(path).unwrap_or_else(|e| panic!("{}: {e}", path.display()));
        blob.extend((name.len() as u32).to_le_bytes());
        blob.extend(name.as_bytes());
        blob.extend((data.len() as u32).to_le_bytes());
        blob.extend(data);
    }
    println!("cargo:rustc-env=PROGRAM_BUNDLE=mili-{:08x}", fnv1a(&blob) >> 32);
    fs::write(out.join("mili.bin"), miniz_oxide::deflate::compress_to_vec(&blob, 9)).unwrap();

    // The file icon and manifest are optional: without rc.exe the exe still works, with a plain icon and look.
    let res = out.join("app.res");
    let compiled = rc_exe().is_some_and(|rc| {
        Command::new(rc).args(["/nologo", "/fo"]).arg(&res).arg("app.rc").status().is_ok_and(|s| s.success())
    });
    if compiled {
        println!("cargo:rustc-link-arg-bins={}", res.display());
    } else {
        println!("cargo:warning=rc.exe not found or failed: the exe gets no file icon");
    }
}

/// PHP 8.3 NTS (x64): C:\php83, the official zip unpacked there, else the one of `winget install PHP.PHP.NTS.8.3`. The
/// same places mili\启动后台.bat looks in.
fn php_dir() -> PathBuf {
    let zip = PathBuf::from(r"C:\php83");
    if zip.join("deplister.exe").is_file() {
        return zip;
    }
    let packages = Path::new(&env::var_os("LOCALAPPDATA").unwrap()).join(r"Microsoft\WinGet\Packages");
    fs::read_dir(&packages)
        .expect("PHP 8.3 NTS not found: unpack it to C:\\php83, or winget install PHP.PHP.NTS.8.3")
        .flatten()
        .map(|e| e.path())
        .find(|p| p.file_name().is_some_and(|n| n.to_string_lossy().starts_with("PHP.PHP.NTS.8.3_")))
        .expect("PHP 8.3 NTS not found: unpack it to C:\\php83, or winget install PHP.PHP.NTS.8.3")
}

/// The newest x64 VC++ runtime of the VS 18 Build Tools redist, else the one in System32.
fn vc_runtime_dir() -> PathBuf {
    let redist = Path::new(r"C:\Program Files (x86)\Microsoft Visual Studio\18\BuildTools\VC\Redist\MSVC");
    let mut dirs: Vec<PathBuf> = fs::read_dir(redist)
        .into_iter()
        .flatten()
        .flatten()
        .flat_map(|version| fs::read_dir(version.path().join("x64")).into_iter().flatten().flatten())
        .map(|e| e.path())
        .filter(|p| p.join("vcruntime140_1.dll").is_file())
        .collect();
    dirs.sort();
    dirs.pop().unwrap_or_else(|| PathBuf::from(r"C:\Windows\System32"))
}

/// rc.exe of the newest Windows 10/11 SDK.
fn rc_exe() -> Option<PathBuf> {
    let mut found: Vec<PathBuf> = fs::read_dir(r"C:\Program Files (x86)\Windows Kits\10\bin")
        .ok()?
        .flatten()
        .map(|e| e.path().join(r"x64\rc.exe"))
        .filter(|p| p.is_file())
        .collect();
    found.sort();
    found.pop()
}

/// Every file under `path` (or `path` itself).
fn walk(path: &Path, files: &mut Vec<PathBuf>) {
    if path.is_file() {
        return files.push(path.to_path_buf());
    }
    for entry in fs::read_dir(path).unwrap_or_else(|e| panic!("{}: {e}", path.display())).flatten() {
        walk(&entry.path(), files);
    }
}

/// FNV-1a, 64 bit: a stable hash with no crate.
fn fnv1a(data: &[u8]) -> u64 {
    data.iter().fold(0xcbf2_9ce4_8422_2325, |h, b| (h ^ u64::from(*b)).wrapping_mul(0x0100_0000_01b3))
}
