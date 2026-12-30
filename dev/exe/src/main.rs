#![cfg_attr(not(test), windows_subsystem = "windows")]
//! MILICMS调试器.exe: runs the CMS admin and a preview of the generated site on this computer, with a PHP
//! bundled in the exe, and sits in the tray. Its window (ui.rs) lists the template tags to copy and debugs the
//! site. It replaces mili\启动后台.bat.
//!
//! In the site folder, next to mili\, the admin's folder (admin\) and html\, it runs the site. Anywhere else it opens without one: the tags and
//! 生成模板 work with the CMS program it carries, the 调试 needs a site. `--no-open` starts it in the tray, without the window.
//! It follows the standalone mode (servers and tray in one process, no Windows service) of
//! EXE打包-托盘-Windows服务-技术方案.md in the site folder.

mod ui;

use std::cell::{Cell, RefCell};
use std::cmp::Reverse;
use std::ffi::{OsStr, OsString};
use std::fs::{self, File, OpenOptions};
use std::io::{self, Write};
use std::mem::{size_of, zeroed};
use std::net::{IpAddr, Ipv4Addr, SocketAddr, TcpListener, TcpStream, UdpSocket};
use std::os::windows::ffi::OsStrExt;
use std::os::windows::fs::MetadataExt;
use std::os::windows::io::AsRawHandle;
use std::os::windows::process::CommandExt;
use std::path::{Path, PathBuf};
use std::process::{Child, Command, Stdio};
use std::ptr::{null, null_mut};
use std::sync::OnceLock;
use std::time::{Duration, Instant};

use windows_sys::Win32::Foundation::{
    CloseHandle, GetLastError, ERROR_ALREADY_EXISTS, HANDLE, HWND, LPARAM, LRESULT, SYSTEMTIME, WPARAM,
};
use windows_sys::Win32::Security::{
    AddAccessAllowedAceEx, EqualSid, GetFileSecurityW, GetSecurityDescriptorControl, GetSecurityDescriptorOwner,
    GetTokenInformation, InitializeAcl, InitializeSecurityDescriptor, IsWellKnownSid, SetFileSecurityW,
    SetSecurityDescriptorControl, SetSecurityDescriptorDacl, TokenUser, WinBuiltinAdministratorsSid, ACL_REVISION,
    CONTAINER_INHERIT_ACE, DACL_SECURITY_INFORMATION, OBJECT_INHERIT_ACE, OWNER_SECURITY_INFORMATION,
    SECURITY_DESCRIPTOR, SE_DACL_PROTECTED, TOKEN_QUERY, TOKEN_USER,
};
use windows_sys::Win32::System::Com::{CoInitializeEx, COINIT_APARTMENTTHREADED, COINIT_DISABLE_OLE1DDE};
use windows_sys::Win32::System::JobObjects::{
    AssignProcessToJobObject, CreateJobObjectW, JobObjectExtendedLimitInformation, SetInformationJobObject,
    JOBOBJECT_EXTENDED_LIMIT_INFORMATION, JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE,
};
use windows_sys::Win32::System::LibraryLoader::GetModuleHandleW;
use windows_sys::Win32::System::Registry::{
    RegDeleteKeyValueW, RegGetValueW, RegSetKeyValueW, HKEY_CURRENT_USER, REG_SZ, RRF_RT_REG_SZ,
};
use windows_sys::Win32::System::SystemInformation::GetLocalTime;
use windows_sys::Win32::System::Threading::{CreateMutexW, GetCurrentProcess, OpenProcessToken};
use windows_sys::Win32::UI::Shell::{
    ShellExecuteW, Shell_NotifyIconW, NIF_ICON, NIF_INFO, NIF_MESSAGE, NIF_SHOWTIP, NIF_TIP, NIIF_INFO, NIM_ADD,
    NIM_DELETE, NIM_MODIFY, NIM_SETVERSION, NOTIFYICONDATAW, NOTIFYICON_VERSION_4,
};
use windows_sys::Win32::UI::WindowsAndMessaging::*;

/// php.exe and its DLLs, packed by build.rs.
static PHP_BUNDLE: &[u8] = include_bytes!(concat!(env!("OUT_DIR"), "/php.bin"));
/// php-<version>-<first 8 hex of the bundle hash>: the folder of %LOCALAPPDATA%\cms-debugger it is extracted to.
const BUNDLE_ID: &str = env!("PHP_BUNDLE");
/// The CMS program of cms\mili (without its data), packed by build.rs: the tags and 生成模板 without a site.
static PROGRAM_BUNDLE: &[u8] = include_bytes!(concat!(env!("OUT_DIR"), "/mili.bin"));
/// mili-<first 8 hex of the bundle hash>: the folder of %LOCALAPPDATA%\cms-debugger it is extracted to.
const PROGRAM_ID: &str = env!("PROGRAM_BUNDLE");
/// The site's ICO.ico: tray icon here, file icon through app.rc.
static ICON: &[u8] = include_bytes!("../../doc/ICO.ico");

const TITLE: &str = "MILICMS 调试器";
const CLASS: &str = "cms-debugger";
/// What the 调试 says without a site folder around the exe.
pub const NO_SITE: &str = "没有网站，调试用不了：把本程序放进网站目录再打开。";
/// The port of the site and the admin: one PHP server for both, through mili\router.php.
const DEFAULT_PORT: u16 = 8009;
/// Ports browsers refuse to open (the Fetch standard's bad ports): the admin there would not load.
const BLOCKED_PORTS: &[u16] = &[
    1, 7, 9, 11, 13, 15, 17, 19, 20, 21, 22, 23, 25, 37, 42, 43, 53, 69, 77, 79, 87, 95, 101, 102, 103, 104, 109,
    110, 111, 113, 115, 117, 119, 123, 135, 137, 139, 143, 161, 179, 389, 427, 465, 512, 513, 514, 515, 526, 530,
    531, 532, 540, 548, 554, 556, 563, 587, 601, 636, 989, 990, 993, 995, 1719, 1720, 1723, 2049, 3659, 4045, 4190,
    5060, 5061, 6000, 6566, 6665, 6666, 6667, 6668, 6669, 6679, 6697, 10080,
];
const RUN_KEY: &str = r"Software\Microsoft\Windows\CurrentVersion\Run";
/// One 开机自启动 value per Windows user: ticking it in a moved or copied site folder takes it over.
const RUN_VALUE: &str = "MILICMS调试器";
const WM_TRAY: u32 = WM_APP + 1;
/// Posted by a second copy started for the same site folder: show the window.
const WM_SHOW: u32 = WM_APP + 2;
const PORT_EDIT: i32 = 101;
const CREATE_NO_WINDOW: u32 = 0x0800_0000;

struct App {
    /// The site folder; without a site, the folder the CMS program is extracted to.
    root: PathBuf,
    /// The admin's folder beside mili\ (admin, unless renamed) at the start; empty without a site. See admin_now().
    admin_dir: String,
    php: PathBuf,
    ini: PathBuf,
    log: PathBuf,
    job: HANDLE,
    hwnd: HWND,
    icon: HICON,
    /// The site at /, the admin at /<admin_dir>/.
    port: u16,
    /// 局域网访问: other computers of the network can open the site, never the admin (mili\router.php).
    lan: bool,
    servers: Vec<Child>,
}

thread_local! {
    static APP: RefCell<Option<App>> = const { RefCell::new(None) };
    static TASKBAR_CREATED: Cell<u32> = const { Cell::new(0) };
    /// The port dialog while it is open, and the port it shows and returns.
    static DIALOG: Cell<HWND> = const { Cell::new(null_mut()) };
    static DIALOG_PORT: Cell<u16> = const { Cell::new(0) };
}

/// mili\data\logs\debugger.log of this site folder (without a site, debugger.log of %LOCALAPPDATA%\cms-debugger), set
/// as soon as run() knows the folder.
static LOG: OnceLock<PathBuf> = OnceLock::new();

fn main() {
    // There is no console: log and show any failure, or a double-click seems to do nothing.
    std::panic::set_hook(Box::new(|info| {
        log(&format!("出错了：{info}"));
        message(null_mut(), &format!("{TITLE}出错了：\n{info}"), MB_ICONERROR);
    }));
    if let Err(e) = run(std::env::args_os().any(|a| a == "--no-open")) {
        log(&format!("启动失败：{}", e.lines().next().unwrap_or_default()));
        message(null_mut(), &e, MB_ICONERROR);
    }
}

fn run(no_open: bool) -> Result<(), String> {
    let exe = std::env::current_exe().map_err(|e| e.to_string())?;
    let folder = exe.parent().unwrap().to_path_buf();
    let admin_dir = admin_dir(&folder).filter(|_| folder.join("html").is_dir()).unwrap_or_default();
    let site = !admin_dir.is_empty();
    let log_file = if site {
        folder.join(r"mili\data\logs\debugger.log")
    } else {
        data_dir().map_err(|e| format!("无法准备调试器的数据文件夹：{e}"))?.join("debugger.log")
    };
    let _ = LOG.set(log_file.clone());
    let key = format!("cms-debugger-{:016x}", fnv1a(folder.to_string_lossy().to_lowercase().as_bytes()));
    unsafe {
        // One copy per site folder. A second copy asks the first to show its window, then quits.
        CreateMutexW(null(), 0, wide(format!("Local\\{key}")).as_ptr());
        if GetLastError() == ERROR_ALREADY_EXISTS {
            let first = FindWindowW(wide(CLASS).as_ptr(), wide(&key).as_ptr());
            if !no_open && !first.is_null() {
                AllowSetForegroundWindow(ASFW_ANY);
                PostMessageW(first, WM_SHOW, 0, 0);
            }
            return Ok(());
        }
        CoInitializeEx(null(), (COINIT_APARTMENTTHREADED | COINIT_DISABLE_OLE1DDE) as _); // ShellExecuteW wants COM
    }
    // A fresh log for this run, before anything that can fail.
    fs::create_dir_all(log_file.parent().unwrap())
        .and_then(|_| File::create(&log_file))
        .map_err(|e| format!("无法写入日志 {}：{e}", log_file.display()))?;
    let hwnd = create_window(&key);

    let php_dir = extract(PHP_BUNDLE, BUNDLE_ID).map_err(|e| format!("无法解压内置的 PHP：{e}"))?;
    let ini = php_dir.join("php.ini");
    let ini_text = php_ini(&php_dir);
    if fs::read_to_string(&ini).ok().as_deref() != Some(ini_text.as_str()) {
        fs::write(&ini, &ini_text).map_err(|e| format!("无法写入 {}：{e}", ini.display()))?;
    }

    // Without a site no servers: the CMS program it carries reads the tags and makes the themes.
    let (root, wanted, port, lan) = if site {
        let settings = fs::read_to_string(folder.join(r"mili\data\debugger.ini")).unwrap_or_default();
        let wanted = port_from(&settings);
        let port = pick_port(wanted, is_free).ok_or_else(|| no_port(wanted))?;
        (folder.clone(), wanted, port, lan_from(&settings))
    } else {
        let program = extract(PROGRAM_BUNDLE, PROGRAM_ID).map_err(|e| format!("无法解压内置的 CMS 程序：{e}"))?;
        (program, 0, 0, false)
    };
    let mut app = App {
        root,
        admin_dir,
        php: php_dir.join("php.exe"),
        ini,
        log: log_file,
        job: kill_on_close_job(),
        hwnd,
        icon: load_icon(unsafe { GetSystemMetrics(SM_CXSMICON) }),
        port,
        lan,
        servers: Vec::new(),
    };
    if site {
        app.start()?;
    }

    let mut started = app.addresses();
    // The user once: every later tray action in this log is theirs.
    let user = std::env::var("USERNAME").unwrap_or_default();
    log(&format!("已启动（{BUNDLE_ID}，用户 {user}）：{}", started.replace('\n', "，")));
    let mut notes = Vec::new();
    if app.port != wanted {
        let note = format!("端口 {wanted} 被占用，网站和后台改用 {}。", app.port);
        log(&note);
        started += &format!("\n{note}");
        notes.push(note);
    }
    app.notify(NIM_ADD, None);
    if !site {
        log(&format!("没有网站，只有模板标签和生成模板：{} 里没有 mili\\router.php、后台文件夹或 html 文件夹", folder.display()));
    }
    // Started at login (--no-open) only the balloon says where the admin is; otherwise the window does.
    if no_open {
        app.notify(NIM_MODIFY, Some(("MILICMS 调试器已启动", &started)));
    }
    APP.set(Some(app));
    ui::create();
    ui::load_catalog();
    if !notes.is_empty() {
        ui::notice(&notes.join(" "));
    }
    if !no_open {
        ui::show();
    }
    unsafe {
        let mut msg: MSG = zeroed();
        while GetMessageW(&mut msg, null_mut(), 0, 0) > 0 {
            if ui::translate(&msg) {
                continue;
            }
            TranslateMessage(&msg);
            DispatchMessageW(&msg);
        }
    }
    Ok(())
}

impl App {
    /// Whether the exe sits in a site folder: the servers and the 调试 need one.
    pub fn has_site(&self) -> bool {
        !self.admin_dir.is_empty()
    }

    /// The admin's folder by the name it has now: 安全向导 of the admin can rename it while this runs. '' without a site.
    pub fn admin_now(&self) -> String {
        if !self.has_site() {
            return String::new();
        }
        admin_dir(&self.root).unwrap_or_else(|| self.admin_dir.clone())
    }

    /// '' without a site.
    fn admin_url(&self) -> String {
        if !self.has_site() {
            return String::new();
        }
        format!("http://127.0.0.1:{}/{}/", self.port, self.admin_now())
    }

    /// '' without a site. localhost, not the admin's 127.0.0.1: two origins (mili/router.php), so a script of the site
    /// cannot read the admin.
    fn site_url(&self) -> String {
        if !self.has_site() {
            return String::new();
        }
        format!("http://localhost:{}/", self.port)
    }

    /// The site's address for the other computers of the network. '' while 局域网访问 is off or no network is connected.
    fn lan_url(&self) -> String {
        match lan_ip().filter(|_| self.lan) {
            Some(ip) => format!("http://{ip}:{}/", self.port),
            None => String::new(),
        }
    }

    /// The port and 局域网访问, in mili\data\debugger.ini.
    fn save_settings(&self) -> io::Result<()> {
        fs::write(self.root.join(r"mili\data\debugger.ini"), format!("port={}\r\nlan={}\r\n", self.port, u8::from(self.lan)))
    }

    /// The lines of the tooltip and the balloon.
    fn addresses(&self) -> String {
        if !self.has_site() {
            return "没有网站：模板标签和生成模板可以用".into();
        }
        let mut lines = format!("后台 {}\n网站 {}", self.admin_url(), self.site_url());
        let lan = self.lan_url();
        if !lan.is_empty() {
            lines += &format!("\n局域网 {lan}");
        }
        lines
    }

    /// The bundled PHP with our php.ini, in the site folder, without a console window.
    fn php(&self, args: &[&str]) -> Command {
        let mut cmd = Command::new(&self.php);
        cmd.arg("-c")
            .arg(&self.ini)
            .args(args)
            .current_dir(&self.root)
            .env_remove("PHP_INI_SCAN_DIR") // our php.ini only
            .stdin(Stdio::null())
            .creation_flags(CREATE_NO_WINDOW);
        cmd
    }

    /// Starts the one server of the site and the admin (mili\router.php) and waits until it answers.
    fn start(&mut self) -> Result<(), String> {
        let log = OpenOptions::new()
            .append(true)
            .open(&self.log)
            .map_err(|e| format!("无法写入日志 {}：{e}", self.log.display()))?;
        // OPcache keeps the compiled program in memory of its own (php_ini): never that of another copy or of an earlier start.
        let cache = format!("opcache.cache_id=milicms-{}-{}", std::process::id(), self.port);
        let listen = if self.lan { Ipv4Addr::UNSPECIFIED } else { Ipv4Addr::LOCALHOST };
        let mut cmd = self.php(&["-d", &cache, "-S", &format!("{listen}:{}", self.port), "-t", "html", "mili/router.php"]);
        cmd.stdout(log.try_clone().map_err(|e| e.to_string())?).stderr(log);
        let server = cmd.spawn().map_err(|e| format!("无法启动 {}：{e}", self.php.display()))?;
        // In the job, the server dies with this program, even when it crashes.
        unsafe { AssignProcessToJobObject(self.job, server.as_raw_handle()) };
        self.servers.push(server);
        let deadline = Instant::now() + Duration::from_secs(3);
        let addr = SocketAddr::from((Ipv4Addr::LOCALHOST, self.port));
        while TcpStream::connect_timeout(&addr, Duration::from_millis(200)).is_err() {
            if Instant::now() > deadline || !matches!(self.servers[0].try_wait(), Ok(None)) {
                return Err(format!(
                    "网站和后台没有启动起来（端口 {}）。\nmili\\data\\logs\\debugger.log 的最后 15 行：\n\n{}",
                    self.port,
                    tail(&self.log, 15)
                ));
            }
            std::thread::sleep(Duration::from_millis(100));
        }
        Ok(())
    }

    fn stop(&mut self) {
        for mut server in self.servers.drain(..) {
            let _ = server.kill();
            let _ = server.wait();
        }
    }

    /// Adds, updates (tooltip, optional balloon) or removes the tray icon.
    fn notify(&self, action: u32, balloon: Option<(&str, &str)>) {
        unsafe {
            let mut nid: NOTIFYICONDATAW = zeroed();
            nid.cbSize = size_of::<NOTIFYICONDATAW>() as u32;
            nid.hWnd = self.hwnd;
            nid.uID = 1;
            nid.uFlags = NIF_MESSAGE | NIF_ICON | NIF_TIP | NIF_SHOWTIP;
            nid.uCallbackMessage = WM_TRAY;
            nid.hIcon = self.icon;
            fill(&mut nid.szTip, &format!("{TITLE}\n{}", self.addresses()));
            if let Some((title, text)) = balloon {
                nid.uFlags |= NIF_INFO;
                nid.dwInfoFlags = NIIF_INFO;
                fill(&mut nid.szInfoTitle, title);
                fill(&mut nid.szInfo, text);
            }
            Shell_NotifyIconW(action, &nid);
            if action == NIM_ADD {
                nid.Anonymous.uVersion = NOTIFYICON_VERSION_4;
                Shell_NotifyIconW(NIM_SETVERSION, &nid);
            }
        }
    }
}

/// A hidden top-level window: it gets the tray messages, Explorer's TaskbarCreated and WM_SHOW.
fn create_window(title: &str) -> HWND {
    unsafe {
        let class = wide(CLASS);
        let wc = WNDCLASSW {
            lpfnWndProc: Some(wnd_proc),
            hInstance: GetModuleHandleW(null()),
            lpszClassName: class.as_ptr(),
            ..zeroed()
        };
        RegisterClassW(&wc);
        let hwnd = CreateWindowExW(
            0,
            class.as_ptr(),
            wide(title).as_ptr(),
            WS_OVERLAPPED,
            0,
            0,
            0,
            0,
            null_mut(),
            null_mut(),
            wc.hInstance,
            null(),
        );
        TASKBAR_CREATED.set(RegisterWindowMessageW(wide("TaskbarCreated").as_ptr()));
        ChangeWindowMessageFilterEx(hwnd, TASKBAR_CREATED.get(), MSGFLT_ALLOW, null_mut());
        hwnd
    }
}

extern "system" fn wnd_proc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    match msg {
        // NOTIFYICON_VERSION_4: the event is in the low word of lp, the menu position in wp.
        WM_TRAY => match lp as u32 & 0xFFFF {
            WM_LBUTTONDBLCLK => ui::show(),
            WM_CONTEXTMENU => menu(hwnd, wp as i16 as i32, (wp >> 16) as i16 as i32),
            _ => {}
        },
        WM_SHOW => ui::show(),
        // `taskkill` without /F: quit like 关闭程序 rather than lose the window and keep the servers.
        WM_CLOSE => quit(),
        // Explorer restarted: show the icon again.
        _ if msg == TASKBAR_CREATED.get() => APP.with_borrow(|a| a.iter().for_each(|a| a.notify(NIM_ADD, None))),
        _ => return unsafe { DefWindowProcW(hwnd, msg, wp, lp) },
    }
    0
}

fn menu(hwnd: HWND, x: i32, y: i32) {
    let dialog = DIALOG.get();
    if !dialog.is_null() {
        unsafe { SetForegroundWindow(dialog) };
        return;
    }
    let (site, lan) = APP.with_borrow(|a| a.as_ref().map(|a| (a.has_site(), a.lan))).unwrap_or_default();
    let choice = unsafe {
        let menu = CreatePopupMenu();
        let items = [
            (7, "显示主窗口"),
            (0, ""),
            (1, "打开后台"),
            (2, "打开网站"),
            (0, ""),
            (3, "修改端口…"),
            (8, "局域网访问"),
            (4, "开机自启动"),
            (5, "查看日志"),
            (0, ""),
            (6, "关闭程序"),
        ];
        for (id, text) in items {
            if id == 0 {
                AppendMenuW(menu, MF_SEPARATOR, 0, null());
            } else {
                let checked = if id == 4 && autostart_on(RUN_KEY) || id == 8 && lan { MF_CHECKED } else { 0 };
                let grayed = if !site && matches!(id, 1..=3 | 8) { MF_GRAYED } else { 0 };
                AppendMenuW(menu, MF_STRING | checked | grayed, id, wide(text).as_ptr());
            }
        }
        SetMenuDefaultItem(menu, 7, 0);
        SetForegroundWindow(hwnd); // or the menu stays open after a click elsewhere
        let choice = TrackPopupMenu(menu, TPM_RETURNCMD | TPM_RIGHTBUTTON | TPM_NONOTIFY, x, y, 0, hwnd, null());
        PostMessageW(hwnd, WM_NULL, 0, 0);
        DestroyMenu(menu);
        choice
    };
    match choice {
        1 => open(App::admin_url),
        2 => open(App::site_url),
        3 => change_port(),
        4 => toggle_autostart(),
        5 => notepad_log(),
        6 => quit(),
        7 => ui::show(),
        8 => toggle_lan(),
        _ => {}
    }
}

/// 开机自启动 on or off, from the tray menu or the window.
fn toggle_autostart() {
    let on = !autostart_on(RUN_KEY);
    if set_autostart(RUN_KEY, on) {
        log(if on { "开机自启动：开" } else { "开机自启动：关" });
        ui::autostart_changed(on);
    } else {
        message(null_mut(), "没能修改开机自启动：Windows 注册表拒绝了写入。", MB_ICONERROR);
    }
}

/// 局域网访问 on or off, from the tray menu or the window: restarts the server, which then listens on every network of
/// this computer or on none, and saves it. A server that does not start that way goes on as before.
fn toggle_lan() {
    let done = APP.with_borrow_mut(|a| {
        a.as_mut().filter(|a| a.has_site()).map(|app| {
            app.stop();
            app.lan = !app.lan;
            if let Err(e) = app.start() {
                app.stop();
                app.lan = !app.lan;
                return (app.lan, Some(e), app.start().is_ok(), Ok(()));
            }
            log(if app.lan { "局域网访问：开" } else { "局域网访问：关" });
            app.notify(NIM_MODIFY, None); // the tooltip names the address
            (app.lan, None, true, app.save_settings())
        })
    });
    let Some((on, failed, running, saved)) = done else { return };
    if let Some(e) = failed {
        log(&format!("修改局域网访问失败：{}", e.lines().next().unwrap_or_default()));
        message(null_mut(), &e, MB_ICONERROR);
        if !running {
            quit();
        }
        return;
    }
    ui::lan_changed(on);
    if let Err(e) = saved {
        message(null_mut(), &format!("局域网访问已经改好，但没能保存到 mili\\data\\debugger.ini：{e}"), MB_ICONWARNING);
    }
}

/// The whole debugger.log in Notepad.
fn notepad_log() {
    if let Some(log) = APP.with_borrow(|a| a.as_ref().map(|a| a.log.clone())) {
        let mut quoted = OsString::from("\"");
        quoted.push(&log);
        quoted.push("\"");
        // The full path: a bare notepad.exe is looked for first in this exe's folder, the site.
        let windows = PathBuf::from(std::env::var_os("SystemRoot").unwrap_or_else(|| r"C:\Windows".into()));
        shell_open(windows.join(r"System32\notepad.exe"), Some(&quoted));
    }
}

/// The 开机自启动 command: this exe, quiet at login (the tray balloon shows the addresses).
fn run_command() -> Vec<u16> {
    let mut command = OsString::from("\"");
    command.push(std::env::current_exe().unwrap_or_default());
    command.push("\" --no-open");
    wide(command)
}

/// The Run value of HKEY_CURRENT_USER\<key> holds this exe's command. A moved folder's old value does not count.
fn autostart_on(key: &str) -> bool {
    let ours = run_command();
    let mut value = vec![0u16; ours.len() + 1];
    let mut bytes = (value.len() * 2) as u32;
    let found = unsafe {
        let (key, name) = (wide(key), wide(RUN_VALUE));
        let data = value.as_mut_ptr().cast();
        RegGetValueW(HKEY_CURRENT_USER, key.as_ptr(), name.as_ptr(), RRF_RT_REG_SZ, null_mut(), data, &mut bytes)
    } == 0;
    found && value[..bytes as usize / 2] == ours[..]
}

/// Writes or deletes the Run value; false when the registry refuses.
fn set_autostart(key: &str, on: bool) -> bool {
    let (key, name) = (wide(key), wide(RUN_VALUE));
    unsafe {
        if on {
            let command = run_command();
            let bytes = (command.len() * 2) as u32;
            RegSetKeyValueW(HKEY_CURRENT_USER, key.as_ptr(), name.as_ptr(), REG_SZ, command.as_ptr().cast(), bytes) == 0
        } else {
            RegDeleteKeyValueW(HKEY_CURRENT_USER, key.as_ptr(), name.as_ptr()) == 0
        }
    }
}

/// Opens the admin or the site in the default browser.
fn open(url: fn(&App) -> String) {
    if let Some(url) = APP.with_borrow(|a| a.as_ref().map(url)) {
        shell_open(url, None);
    }
}

fn shell_open(file: impl AsRef<OsStr>, params: Option<&OsStr>) {
    let params = params.map(wide);
    unsafe {
        ShellExecuteW(
            null_mut(),
            wide("open").as_ptr(),
            wide(file).as_ptr(),
            params.as_ref().map_or(null(), |p| p.as_ptr()),
            null(),
            SW_SHOWNORMAL,
        );
    }
}

fn quit() {
    if let Some(mut app) = APP.take() {
        app.stop();
        app.notify(NIM_DELETE, None);
        log(if app.has_site() { "已关闭，后台和网站已停止" } else { "已关闭" });
    }
    unsafe { PostQuitMessage(0) };
}

/// 修改端口…: on OK, restarts the server on the new port and saves it.
fn change_port() {
    let open = DIALOG.get();
    if !open.is_null() {
        unsafe { SetForegroundWindow(open) };
        return;
    }
    let Some(old) = APP.with_borrow(|a| a.as_ref().filter(|a| a.has_site()).map(|a| a.port)) else { return };
    DIALOG_PORT.set(old);
    let template = dialog_template();
    // Over the window when it is open, so nothing there is clicked meanwhile.
    let main = ui::main_window();
    let owner = if unsafe { IsWindowVisible(main) } != 0 { main } else { null_mut() };
    let ok = unsafe {
        DialogBoxIndirectParamW(GetModuleHandleW(null()), template.as_ptr().cast(), owner, Some(dialog_proc), 0)
    } == 1;
    if !ok {
        return;
    }
    let new = DIALOG_PORT.get();
    let started = APP.with_borrow_mut(|a| match a {
        Some(app) if new != old => {
            app.stop();
            app.port = new;
            app.start()
        }
        _ => Ok(()),
    });
    if let Err(e) = started {
        log(&format!("修改端口失败：{}", e.lines().next().unwrap_or_default()));
        message(null_mut(), &e, MB_ICONERROR);
        return quit();
    }
    let saved = APP.with_borrow(|a| {
        a.as_ref().map(|app| {
            if new != old {
                log(&format!("修改端口：{old} 改为 {new}"));
                // The server answers by now: say so, with the new tooltip.
                app.notify(NIM_MODIFY, Some(("端口已修改", &app.addresses())));
            }
            app.save_settings()
        })
    });
    ui::refresh();
    if let Some(Err(e)) = saved {
        message(null_mut(), &format!("端口已经改好，但没能保存到 mili\\data\\debugger.ini：{e}"), MB_ICONWARNING);
    }
}

extern "system" fn dialog_proc(dialog: HWND, msg: u32, wp: WPARAM, _: LPARAM) -> isize {
    unsafe {
        match msg {
            WM_INITDIALOG => {
                DIALOG.set(dialog);
                SetDlgItemInt(dialog, PORT_EDIT, DIALOG_PORT.get().into(), 0);
                SetForegroundWindow(dialog);
                1
            }
            WM_COMMAND if wp & 0xFFFF == IDOK as usize => {
                match check_port(&item_text(dialog, PORT_EDIT), DIALOG_PORT.get(), is_free) {
                    Ok(port) => {
                        DIALOG_PORT.set(port);
                        EndDialog(dialog, 1);
                    }
                    Err(e) => {
                        message(dialog, &e, MB_ICONWARNING);
                    }
                }
                1
            }
            WM_COMMAND if wp & 0xFFFF == IDCANCEL as usize => {
                EndDialog(dialog, 0);
                1
            }
            WM_DESTROY => {
                DIALOG.set(null_mut());
                0
            }
            _ => 0,
        }
    }
}

fn item_text(dialog: HWND, id: i32) -> String {
    let mut buf = [0u16; 64];
    let len = unsafe { GetDlgItemTextW(dialog, id, buf.as_mut_ptr(), buf.len() as i32) };
    String::from_utf16_lossy(&buf[..len as usize])
}

/// The port dialog as an in-memory DLGTEMPLATE (sizes in dialog units), so it needs no resource file.
fn dialog_template() -> Vec<u32> {
    fn push_str(t: &mut Vec<u16>, s: &str) {
        t.extend(s.encode_utf16());
        t.push(0);
    }
    fn push_u32(t: &mut Vec<u16>, v: u32) {
        t.extend([v as u16, (v >> 16) as u16]);
    }
    let mut t: Vec<u16> = Vec::new();
    push_u32(&mut t, (DS_SETFONT | DS_MODALFRAME | DS_CENTER) as u32 | WS_POPUP | WS_CAPTION | WS_SYSMENU);
    push_u32(&mut t, WS_EX_TOPMOST); // a tray program has no window: never let the dialog hide behind others
    t.extend([5, 0, 0, 170, 70, 0, 0]); // 5 controls, x, y, width, height, no menu, default class
    push_str(&mut t, "修改端口");
    t.push(9);
    push_str(&mut t, "Microsoft YaHei UI");
    let (button, edit, label): (u16, u16, u16) = (0x80, 0x81, 0x82);
    let number = (ES_NUMBER | ES_AUTOHSCROLL) as u32 | WS_BORDER | WS_TABSTOP;
    let controls = [
        (label, 0xFFFF, 0, [10, 12, 30, 10], "端口："),
        (edit, PORT_EDIT as u16, number, [45, 10, 60, 13], ""),
        (label, 0xFFFF, 0, [10, 30, 150, 10], "网站和后台用同一个端口。"),
        (button, IDOK as u16, BS_DEFPUSHBUTTON as u32 | WS_TABSTOP, [55, 48, 50, 14], "确定"),
        (button, IDCANCEL as u16, WS_TABSTOP, [110, 48, 50, 14], "取消"),
    ];
    for (class, id, style, rect, text) in controls {
        if t.len() % 2 == 1 {
            t.push(0); // each control starts on a DWORD boundary
        }
        push_u32(&mut t, WS_CHILD | WS_VISIBLE | style);
        push_u32(&mut t, 0);
        t.extend(rect);
        t.extend([id, 0xFFFF, class]);
        push_str(&mut t, text);
        t.push(0); // no creation data
    }
    // DialogBoxIndirectParamW wants the template DWORD-aligned.
    t.chunks(2).map(|w| u32::from(w[0]) | u32::from(*w.get(1).unwrap_or(&0)) << 16).collect()
}

fn message(owner: HWND, text: &str, icon: u32) -> i32 {
    unsafe { MessageBoxW(owner, wide(text).as_ptr(), wide(TITLE).as_ptr(), icon | MB_SETFOREGROUND | MB_TOPMOST) }
}

/// The admin is the folder beside mili\ (the program, with its router.php) that holds an index.php: admin\, or the
/// name it was given to hide its address, as mili\router.php finds it.
fn admin_dir(root: &Path) -> Option<String> {
    if !root.join(r"mili\router.php").is_file() {
        return None;
    }
    fs::read_dir(root)
        .ok()?
        .flatten()
        .filter(|e| e.path().join("index.php").is_file())
        .map(|e| e.file_name().to_string_lossy().into_owned())
        .filter(|n| !["mili", "okmi", "template", "upload", "html"].contains(&n.to_ascii_lowercase().as_str()))
        .min()
}

/// %LOCALAPPDATA%\cms-debugger: the bundles, and the log without a site.
fn data_dir() -> io::Result<PathBuf> {
    let local = PathBuf::from(std::env::var_os("LOCALAPPDATA").unwrap_or_default());
    if local.to_string_lossy().is_ascii() {
        return Ok(local.join("cms-debugger"));
    }
    // PHP loads extensions with LoadLibraryExA, which cannot open a UTF-8 path such as C:\Users\张三\…, and the 8.3
    // name is no way out: on a Chinese Windows 张三 is a valid short name of itself. C:\ProgramData is ASCII on every
    // Windows, but every user may make folders there and add files to them. So each user gets a folder right under
    // it (nobody else may rename that away) which only this user may enter, see own_folder; any other is refused,
    // since its php.exe, or a DLL put next to it, would run as this user.
    let programs = PathBuf::from(std::env::var_os("ProgramData").unwrap_or_else(|| r"C:\ProgramData".into()));
    let dir = programs.join(format!("cms-debugger-{:016x}", fnv1a(local.to_string_lossy().to_lowercase().as_bytes())));
    if let Err(e) = fs::create_dir(&dir) {
        if e.kind() != io::ErrorKind::AlreadyExists {
            return Err(e);
        }
    }
    // FILE_ATTRIBUTE_REPARSE_POINT: a junction there could be pointed elsewhere after the check.
    if fs::symlink_metadata(&dir)?.file_attributes() & 0x400 != 0 || !own_folder(&dir)? {
        let text = format!("{} 是别的用户建的或放过文件，用它不安全：请删掉这个文件夹再打开。", dir.display());
        return Err(io::Error::other(text));
    }
    Ok(dir)
}

/// Whether only this user can change what is in the folder: it is owned by this user (or the administrators) and has
/// a protected DACL. One of this user's without that gets a DACL for this user alone, and passes if it is empty.
fn own_folder(dir: &Path) -> io::Result<bool> {
    const FILE_ALL_ACCESS: u32 = 0x1F_01FF;
    let check = |ok: i32| if ok == 0 { Err(io::Error::last_os_error()) } else { Ok(()) };
    let path = wide(dir);
    unsafe {
        let (mut token, mut user, mut len) = (null_mut(), [0u64; 64], 0);
        check(OpenProcessToken(GetCurrentProcess(), TOKEN_QUERY, &mut token))?;
        let got = GetTokenInformation(token, TokenUser, user.as_mut_ptr().cast(), 512, &mut len);
        CloseHandle(token);
        check(got)?;
        let me = (*user.as_ptr().cast::<TOKEN_USER>()).User.Sid;

        let mut old = [0u64; 512];
        let what = OWNER_SECURITY_INFORMATION | DACL_SECURITY_INFORMATION;
        check(GetFileSecurityW(path.as_ptr(), what, old.as_mut_ptr().cast(), 4096, &mut len))?;
        let (mut owner, mut defaulted, mut control, mut revision) = (null_mut(), 0, 0, 0);
        check(GetSecurityDescriptorOwner(old.as_mut_ptr().cast(), &mut owner, &mut defaulted))?;
        check(GetSecurityDescriptorControl(old.as_mut_ptr().cast(), &mut control, &mut revision))?;
        if EqualSid(owner, me) == 0 && IsWellKnownSid(owner, WinBuiltinAdministratorsSid) == 0 {
            return Ok(false);
        }
        if control & SE_DACL_PROTECTED != 0 {
            return Ok(true);
        }
        let mut acl = [0u64; 32];
        check(InitializeAcl(acl.as_mut_ptr().cast(), 256, ACL_REVISION))?;
        let inherit = OBJECT_INHERIT_ACE | CONTAINER_INHERIT_ACE;
        check(AddAccessAllowedAceEx(acl.as_mut_ptr().cast(), ACL_REVISION, inherit, FILE_ALL_ACCESS, me))?;
        let mut new: SECURITY_DESCRIPTOR = zeroed();
        let new = (&mut new as *mut SECURITY_DESCRIPTOR).cast();
        check(InitializeSecurityDescriptor(new, 1))?; // SECURITY_DESCRIPTOR_REVISION
        check(SetSecurityDescriptorDacl(new, 1, acl.as_ptr().cast(), 0))?;
        check(SetSecurityDescriptorControl(new, SE_DACL_PROTECTED, SE_DACL_PROTECTED))?;
        check(SetFileSecurityW(path.as_ptr(), DACL_SECURITY_INFORMATION, new))?;
    }
    // Locked now; anything already in it came while it was open to every user.
    Ok(fs::read_dir(dir)?.next().is_none())
}

/// Extracts a bundle of build.rs to data_dir()\<id>, unless the marker lists every file there at its size.
fn extract(bundle: &[u8], id: &str) -> io::Result<PathBuf> {
    let dir = data_dir()?.join(id);
    let marker = dir.join("extracted.ok");
    // "<size>\t<name>" per file: one gone (an antivirus took php8.dll) or cut short unpacks again.
    let intact = |list: String| {
        !list.is_empty()
            && list.lines().all(|line| {
                let Some((size, name)) = line.split_once('\t') else { return false };
                fs::metadata(dir.join(name)).is_ok_and(|m| m.len().to_string() == size)
            })
    };
    if fs::read_to_string(&marker).is_ok_and(intact) {
        return Ok(dir);
    }
    let blob = miniz_oxide::inflate::decompress_to_vec(bundle).map_err(|e| io::Error::other(format!("{e:?}")))?;
    let mut list = String::new();
    let mut rest = &blob[..];
    while !rest.is_empty() {
        let (name, after) = field(rest);
        let (data, after) = field(after);
        rest = after;
        let name = String::from_utf8_lossy(name);
        let path = dir.join(name.as_ref());
        list += &format!("{}\t{name}\n", data.len());
        // A file of the right size stays: another copy of this program may be running this php.exe.
        if fs::metadata(&path).is_ok_and(|m| m.len() == data.len() as u64) {
            continue;
        }
        fs::create_dir_all(path.parent().unwrap())?;
        fs::write(&path, data)?;
    }
    fs::write(&marker, list)?;
    Ok(dir)
}

/// One length-prefixed field of the bundle (see build.rs), and the bytes after it.
fn field(bytes: &[u8]) -> (&[u8], &[u8]) {
    let len = u32::from_le_bytes(bytes[..4].try_into().unwrap()) as usize;
    bytes[4..].split_at(len)
}

/// The php.ini of both servers (mili\启动后台.bat gave the admin the size limits with -d). OPcache makes the pages of the
/// admin come several times faster; it looks at every file's time at each request, so an edited one counts at once.
fn php_ini(php_dir: &Path) -> String {
    let ext = php_dir.join("ext").to_string_lossy().replace('\\', "/");
    format!(
        "; Written by MILICMS调试器.exe at every start.\n\
         extension_dir=\"{ext}\"\n\
         extension=fileinfo\nextension=gd\nextension=mbstring\nextension=openssl\nextension=pdo_sqlite\nextension=zip\n\
         zend_extension=opcache\nopcache.revalidate_freq=0\n\
         upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=512M\ndisplay_errors=Off\nlog_errors=On\n"
    )
}

/// The port of mili\data\debugger.ini (port=…; from before one port served both, admin_port=…); 8009 when missing or
/// invalid.
fn port_from(ini: &str) -> u16 {
    let (mut port, mut old) = (None, None);
    for line in ini.lines() {
        let Some((key, value)) = line.split_once('=') else { continue };
        let found = parse_port(value).filter(|p| !BLOCKED_PORTS.contains(p));
        match key.trim().trim_start_matches('\u{feff}') {
            "port" => port = found.or(port),
            "admin_port" => old = found.or(old),
            _ => {}
        }
    }
    port.or(old).unwrap_or(DEFAULT_PORT)
}

/// 局域网访问 of mili\data\debugger.ini: on with lan=1 only.
fn lan_from(ini: &str) -> bool {
    ini.lines().filter_map(|l| l.split_once('=')).any(|(k, v)| k.trim().trim_start_matches('\u{feff}') == "lan" && v.trim() == "1")
}

/// The IPv4 address other computers of the network reach this one at: the one Windows would send from. Connecting a UDP
/// socket sends nothing; it only makes Windows choose the network. None without a network.
fn lan_ip() -> Option<Ipv4Addr> {
    let socket = UdpSocket::bind((Ipv4Addr::UNSPECIFIED, 0)).ok()?;
    socket.connect((Ipv4Addr::new(192, 0, 2, 1), 9)).ok()?; // an address of no computer, kept for examples (RFC 5737)
    match socket.local_addr().ok()?.ip() {
        IpAddr::V4(ip) if !ip.is_loopback() && !ip.is_unspecified() => Some(ip),
        _ => None,
    }
}

/// A whole number from 1 to 65535, the range of the technical plan's port box.
fn parse_port(text: &str) -> Option<u16> {
    text.trim().parse().ok().filter(|p| *p > 0)
}

/// The wanted port or, when it is busy, the next free one, in 20 tries.
fn pick_port(wanted: u16, free: impl Fn(u16) -> bool) -> Option<u16> {
    (wanted..=u16::MAX).take(20).find(|&p| !BLOCKED_PORTS.contains(&p) && free(p))
}

/// Nothing answers on 127.0.0.1:port and it binds. The connect comes first: a server on [::] or 0.0.0.0
/// answers there, yet does not stop a bind to 127.0.0.1, which would then steal its connections.
fn is_free(port: u16) -> bool {
    let addr = SocketAddr::from((Ipv4Addr::LOCALHOST, port));
    // A refused connect takes Windows about a second, so do not wait for it.
    TcpStream::connect_timeout(&addr, Duration::from_millis(200)).is_err() && TcpListener::bind(addr).is_ok()
}

fn no_port(port: u16) -> String {
    format!("端口 {port} 到 {} 都被占用了。请在 mili\\data\\debugger.ini 里换一个端口（port=…）。", port.saturating_add(19))
}

/// Checks the port dialog: a whole number from 1 to 65535 that browsers open, free unless it is ours.
fn check_port(text: &str, ours: u16, free: impl Fn(u16) -> bool) -> Result<u16, String> {
    let port = parse_port(text).ok_or("端口要填 1 到 65535 之间的整数。")?;
    if BLOCKED_PORTS.contains(&port) {
        return Err(format!("端口 {port} 会被浏览器拦截，打不开网页，请换一个。"));
    }
    if port != ours && !free(port) {
        return Err(format!("端口 {port} 已被别的程序占用，请换一个。"));
    }
    Ok(port)
}

/// A job that kills its processes when its last handle closes, that is when this program ends.
fn kill_on_close_job() -> HANDLE {
    unsafe {
        let job = CreateJobObjectW(null(), null());
        let mut limits: JOBOBJECT_EXTENDED_LIMIT_INFORMATION = zeroed();
        limits.BasicLimitInformation.LimitFlags = JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE;
        SetInformationJobObject(
            job,
            JobObjectExtendedLimitInformation,
            (&limits as *const JOBOBJECT_EXTENDED_LIMIT_INFORMATION).cast(),
            size_of::<JOBOBJECT_EXTENDED_LIMIT_INFORMATION>() as u32,
        );
        job
    }
}

/// An icon of size pixels from ICO.ico: its smallest image at least that big, else its biggest;
/// of equal sizes, the one with the most colours.
fn load_icon(size: i32) -> HICON {
    let le32 = |at: usize| u32::from_le_bytes(ICON[at..at + 4].try_into().unwrap()) as usize;
    let count = usize::from(u16::from_le_bytes([ICON[4], ICON[5]]));
    // ICONDIRENTRY: width (0 means 256) at 0, bits per pixel at 6, image length at 8, image offset at 12.
    let images = (0..count).map(|i| 6 + 16 * i).map(|e| {
        let width = if ICON[e] == 0 { 256 } else { i32::from(ICON[e]) };
        (width, u16::from_le_bytes([ICON[e + 6], ICON[e + 7]]), le32(e + 8), le32(e + 12))
    });
    let (_, _, len, offset) = images
        .clone()
        .filter(|image| image.0 >= size)
        .min_by_key(|image| (image.0, Reverse(image.1)))
        .or_else(|| images.max_by_key(|image| (image.0, image.1)))
        .unwrap();
    unsafe { CreateIconFromResourceEx(ICON[offset..].as_ptr(), len as u32, 1, 0x0003_0000, size, size, LR_DEFAULTCOLOR) }
}

/// Appends a timestamped line to debugger.log, among the servers' lines. Before run() knows where it goes it
/// writes nothing and the message box is all there is.
fn log(text: &str) {
    let Some(path) = LOG.get() else { return };
    let logs = path.parent().unwrap();
    if !logs.parent().is_some_and(Path::is_dir) || fs::create_dir_all(logs).is_err() {
        return;
    }
    let mut t: SYSTEMTIME = unsafe { zeroed() };
    unsafe { GetLocalTime(&mut t) };
    let line = format!(
        "[{}-{:02}-{:02} {:02}:{:02}:{:02}] {TITLE}：{text}\n",
        t.wYear, t.wMonth, t.wDay, t.wHour, t.wMinute, t.wSecond
    );
    if let Ok(mut file) = OpenOptions::new().create(true).append(true).open(path) {
        let _ = file.write_all(line.as_bytes());
    }
}

/// The last n lines of a log.
fn tail(log: &Path, n: usize) -> String {
    let text = String::from_utf8_lossy(&fs::read(log).unwrap_or_default()).into_owned();
    let lines: Vec<&str> = text.lines().collect();
    lines[lines.len().saturating_sub(n)..].join("\n")
}

/// Copies text into a fixed NOTIFYICONDATAW field, cut to fit; the zeroed field keeps the terminator.
fn fill(field: &mut [u16], text: &str) {
    let room = field.len() - 1;
    for (slot, unit) in field.iter_mut().zip(text.encode_utf16().take(room)) {
        *slot = unit;
    }
}

/// A NUL-terminated UTF-16 string, for every Win32 call: paths may hold any character.
fn wide(text: impl AsRef<OsStr>) -> Vec<u16> {
    text.as_ref().encode_wide().chain([0]).collect()
}

/// FNV-1a, 64 bit: stable across builds, so every copy of the exe names the mutex alike.
fn fnv1a(data: &[u8]) -> u64 {
    data.iter().fold(0xcbf2_9ce4_8422_2325, |h, b| (h ^ u64::from(*b)).wrapping_mul(0x0100_0000_01b3))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn ports() {
        assert_eq!(parse_port(" 8000 "), Some(8000));
        assert_eq!(parse_port("80"), Some(80));
        assert_eq!(parse_port("0"), None);
        assert_eq!(parse_port("65536"), None);
        assert_eq!(parse_port("80a"), None);
        assert_eq!(port_from("\u{feff}port = 9000\r\n"), 9000);
        assert_eq!(port_from("admin_port=9100\r\nsite_port=8080\r\n"), 9100); // the file of an older debugger
        assert_eq!(port_from("port=9000\nadmin_port=9100"), 9000);
        assert_eq!(port_from("port=6000\nadmin_port=abc"), DEFAULT_PORT); // browsers refuse 6000
        assert_eq!(port_from(""), DEFAULT_PORT);
        assert_eq!(port_from("port=9000\r\nlan=1\r\n"), 9000);
        // 局域网访问 is off unless the file says 1.
        assert!(lan_from("port=9000\r\nlan=1\r\n") && lan_from("\u{feff}lan = 1"));
        assert!(!lan_from("") && !lan_from("port=1") && !lan_from("lan=0") && !lan_from("lan=") && !lan_from("plan=1"));

        // 8000 and 8001 are busy.
        let free = |p: u16| p != 8000 && p != 8001;
        assert_eq!(pick_port(8000, free), Some(8002));
        assert_eq!(pick_port(6665, free), Some(6670)); // 6665 to 6669 are blocked
        assert_eq!(pick_port(65530, |_| false), None);

        assert_eq!(check_port("8000", 8000, free), Ok(8000)); // busy, but ours
        assert_eq!(check_port(" 80 ", 8000, free), Ok(80));
        assert!(check_port("8001", 8000, free).is_err());
        assert!(check_port("6000", 8000, free).is_err());
        assert!(check_port("0", 8000, free).is_err());
        assert!(check_port("", 8000, free).is_err());
    }

    /// The admin's folder is found by its index.php, under the name it has now (安全向导 renames it); not without a site.
    #[test]
    fn admin_dir_follows_a_rename() {
        let root = std::env::temp_dir().join(format!("cms-debugger-admin-{}", std::process::id()));
        for dir in ["mili", "html", "admin"] {
            fs::create_dir_all(root.join(dir)).unwrap();
            fs::write(root.join(dir).join("index.php"), "").unwrap();
        }
        let before = admin_dir(&root);
        fs::write(root.join(r"mili\router.php"), "").unwrap();
        let found = admin_dir(&root);
        fs::rename(root.join("admin"), root.join("k7m2xq9dw4")).unwrap();
        let renamed = admin_dir(&root);
        fs::remove_dir_all(&root).unwrap();
        assert_eq!((before, found.as_deref(), renamed.as_deref()), (None, Some("admin"), Some("k7m2xq9dw4")));
    }

    /// 开机自启动 on a scratch key, never the real Run key: a stray value there would start the test exe at login.
    #[test]
    fn autostart_round_trip() {
        use windows_sys::Win32::System::Registry::RegDeleteKeyW;
        let key = r"Software\cms-debugger-selftest";
        let steps = [
            autostart_on(key),
            set_autostart(key, true),
            autostart_on(key),
            set_autostart(key, false),
            autostart_on(key),
        ];
        unsafe { RegDeleteKeyW(HKEY_CURRENT_USER, wide(key).as_ptr()) };
        assert_eq!(steps, [false, true, true, true, false]);
    }

    /// own_folder on scratch folders: an empty one is locked to this user and then trusted with files in it; one that
    /// had a file before it was locked is not.
    #[test]
    fn own_folder_locks() {
        let dir = std::env::temp_dir().join("cms-debugger-own-folder");
        let _ = fs::remove_dir_all(&dir);
        fs::create_dir(&dir).unwrap();
        let empty = own_folder(&dir).unwrap();
        fs::write(dir.join("php.exe"), "").unwrap();
        let locked = own_folder(&dir).unwrap(); // passes only if the protected DACL stuck
        let planted = dir.join("planted");
        fs::create_dir(&planted).unwrap();
        fs::write(planted.join("php8.dll"), "").unwrap();
        let open = own_folder(&planted).unwrap();
        fs::remove_dir_all(&dir).unwrap();
        assert_eq!([empty, locked, open], [true, true, false]);
    }

    /// The in-memory template parses into its five controls. Created hidden, never shown.
    #[test]
    fn dialog_template_parses() {
        extern "system" fn silent(_: HWND, _: u32, _: WPARAM, _: LPARAM) -> isize {
            0
        }
        let template = dialog_template();
        unsafe {
            let dialog = CreateDialogIndirectParamW(null_mut(), template.as_ptr().cast(), null_mut(), Some(silent), 0);
            assert!(!dialog.is_null());
            assert_eq!(item_text(dialog, IDOK), "确定");
            assert_eq!(item_text(dialog, IDCANCEL), "取消");
            assert!(!GetDlgItem(dialog, PORT_EDIT).is_null());
            DestroyWindow(dialog);
        }
    }
}
