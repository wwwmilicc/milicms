//! The window of MILICMS调试器.exe. A sidebar lists the pages: 模板标签, the tags of a template by the part of the site
//! they are for (from `php mili/debugger.php tags`: mili/app/admin/snippets.php, the same for every site), and the
//! tools 生成模板, 调试 and 说明, written here. The middle shows the cards of the page (a click on a tag copies its
//! code), the right side the chosen card: a tag's code, highlighted, and how to use it, or what a tool did. The
//! header searches every tag. 生成模板 takes static pages dropped anywhere on the window and makes a theme of them
//! (`php mili/debugger.php make`). GDI+ draws the shapes, antialiased; GDI the text, with ClearType.

use super::*;
use std::collections::HashMap;
use std::ffi::c_void;
use std::io::{BufRead, BufReader, Read};
use std::os::windows::ffi::OsStringExt;
use std::sync::atomic::{AtomicI32, AtomicIsize, Ordering};
use std::sync::{mpsc, Mutex, Once};

use windows_sys::Win32::Foundation::{GlobalFree, POINT, RECT, SIZE};
use windows_sys::Win32::Graphics::Gdi::{
    BeginPaint, BitBlt, CreateCompatibleBitmap, CreateCompatibleDC, CreateFontW, CreateSolidBrush, DeleteDC,
    DeleteObject, DrawTextW, EndPaint, FillRect, GetDC, GetDeviceCaps, GetTextExtentPoint32W, GetTextMetricsW,
    IntersectClipRect, InvalidateRect, ReleaseDC, RestoreDC, SaveDC, SelectObject, SetBkColor, SetBkMode, SetTextAlign,
    SetTextColor, TextOutW, CLEARTYPE_QUALITY, CLIP_DEFAULT_PRECIS, DEFAULT_CHARSET, DEFAULT_PITCH, DT_CALCRECT,
    DT_CENTER, DT_END_ELLIPSIS, DT_LEFT, DT_NOPREFIX, DT_PATH_ELLIPSIS, DT_RIGHT, DT_SINGLELINE, DT_VCENTER,
    DT_WORDBREAK, FF_DONTCARE, FW_NORMAL, FW_SEMIBOLD, HBRUSH, HDC, HFONT, LOGPIXELSY, OUT_DEFAULT_PRECIS, PAINTSTRUCT,
    SRCCOPY, TA_BASELINE, TEXTMETRICW, TRANSPARENT,
};
use windows_sys::Win32::Graphics::GdiPlus::{
    FillModeAlternate, GdipAddPathArc, GdipAddPathRectangle, GdipClosePathFigure, GdipCreateBitmapFromStream,
    GdipCreateFromHDC, GdipCreatePath, GdipCreatePen1, GdipCreateSolidFill, GdipDeleteBrush, GdipDeleteGraphics,
    GdipDeletePath, GdipDeletePen, GdipDrawImageRectRectI, GdipDrawPath, GdipFillEllipse, GdipFillPath,
    GdipGetImageHeight, GdipGetImageWidth, GdipSetInterpolationMode, GdipSetPenDashArray, GdipSetPixelOffsetMode,
    GdipSetSmoothingMode, GdiplusStartup, GdiplusStartupInput, GpGraphics, GpImage, GpPath,
    InterpolationModeHighQualityBicubic, PixelOffsetModeHalf, SmoothingModeAntiAlias, UnitPixel,
};
use windows_sys::Win32::System::Com::CoTaskMemFree;
use windows_sys::Win32::System::DataExchange::{CloseClipboard, EmptyClipboard, OpenClipboard, SetClipboardData};
use windows_sys::Win32::System::Memory::{GlobalAlloc, GlobalLock, GlobalUnlock, GMEM_MOVEABLE};
use windows_sys::Win32::System::Ole::CF_UNICODETEXT;
use windows_sys::Win32::System::Threading::TerminateProcess;
use windows_sys::Win32::UI::Controls::{EM_SETCUEBANNER, EM_SETSEL, WM_MOUSELEAVE};
use windows_sys::Win32::UI::Input::KeyboardAndMouse::{
    GetFocus, GetKeyState, ReleaseCapture, SetCapture, SetFocus, TrackMouseEvent, TME_LEAVE, TRACKMOUSEEVENT, VK_CONTROL,
    VK_DOWN, VK_END, VK_ESCAPE, VK_HOME, VK_LEFT, VK_NEXT, VK_PRIOR, VK_RETURN, VK_RIGHT, VK_SHIFT, VK_SPACE, VK_TAB,
    VK_UP,
};
use windows_sys::Win32::UI::Shell::{
    DragAcceptFiles, DragFinish, DragQueryFileW, SHBrowseForFolderW, SHCreateMemStream, SHFileOperationW, SHGetPathFromIDListW,
    BIF_NEWDIALOGSTYLE, BIF_RETURNONLYFSDIRS, BROWSEINFOW, FOF_ALLOWUNDO, FOF_NOCONFIRMATION, FOF_NOERRORUI, FOF_SILENT,
    FOF_WANTNUKEWARNING, FO_DELETE, HDROP, SHFILEOPSTRUCTW,
};

/// 关于 MILICMS: the same as milicms_about() of the 开发手册 (mili/app/admin/manual.php).
const ABOUT: &str = "MILICMS 是一个定位企业展示型网站的开源网站管理系统，专门针对 AI 优化开发：标签清晰简洁，不仅方便 AI 理解制作网站模板，更加方便新手学习搭建属于自己的企业网站。名字里的 MILI，是作者的小狗米莉：MILICMS 为纪念米莉而做，开源给每一个想要自己网站的人。\n\n它顺着 AI 做网站的潮流来设计：让 AI 帮忙做企业网站。你说清楚想要什么样的网站，AI 照着这份手册写模板，MILICMS 把后台里填的公司信息、产品和新闻套进模板，生成整个网站。\n\nAI 反复打磨的安全 CMS，不用重复造轮子。后台、标签、模板和生成网站的程序都是现成的，由 AI 一遍遍检查、测试和修改过。PHP 兼容性和安全性一样看重：PHP 8.2、8.3 都能运行，普通的虚拟主机就能部署，不用另买服务器，部署网站的成本更低。\n\n标签一看就懂。{site:phone}、{list}…{/list} 这样的写法说的就是它做的事，AI 写起来不容易错；写错了，生成时会指出文件和行号，网站保持原样。\n\n手册写给 AI 读。这份手册还有 Markdown 版（后台「开发手册」页左边目录的下面），里面有一节「给 AI 的速查」：整份交给 AI，它就能写出一套模板。\n\n旧网页直接变模板。MILICMS 调试器的「生成模板」把现成的静态网页自动做成模板，栏目和内容一起带过来。\n\n网站是纯静态的。访客拿到的只有网页、样式和图片：打开快，也安全，放在任何主机上都能用。后台和数据库留在你自己手里。\n\n为搜索引擎做好了准备。自带的模板每一页都写好标题、描述、关键词、规范网址、各语言版本、分享图片和结构化数据；栏目和每条内容还能单独设 SEO 标题、关键词和描述。\n\n愿每一个用 MILICMS 做出来的网站，都像米莉一样招人喜欢。";
/// 打赏, as at the top of the 开发手册 (mili/views/help.twig), with the same WeChat Pay code.
const DONATE: &str = "MILICMS 免费开源，谁都可以用。如果它帮到了你，欢迎用微信扫一扫二维码打赏，支持作者为米莉买狗粮。\n\n打赏全凭心意，多少都是支持。谢谢你！";
const DONATE_PNG: &[u8] = include_bytes!("../../../cms/admin/assets/mili-wx.png");
/// 微信联系作者: the author's own code in WeChat, the one on 联系我们 of www.mili.cc.
const WECHAT: &str = "用微信扫一扫这个二维码，加作者为好友，使用中遇到问题或有建议，都可以直接说。\n\n也可以发邮件到 cxyx@qq.com。";
const WECHAT_PNG: &[u8] = include_bytes!("../assets/weixin.png");
/// 米莉 waving (admin/assets/millie.svg): its frames side by side, MILLIE_PX square each, and how long
/// each shows. GDI+ has no SVG: millie.js makes both from it.
const MILLIE_PNG: &[u8] = include_bytes!("../assets/millie.png");
const MILLIE_PX: i32 = 192;
const MILLIE_MS: [u32; 39] = [
    670, 110, 110, 110, 110, 110, 110, 110, 120, 110, 110, 110, 110, 110, 110, 110, 110, 120, 110, 110, 110, 110, 110, 110,
    110, 110, 120, 110, 110, 110, 110, 110, 110, 890, 110, 110, 110, 120, 330,
];
const MILLIE_TIMER: usize = 1;
/// Posted by a background job (a build, a check, the tags, 生成模板) when there is something for it in DONE.
const WM_DONE: u32 = WM_APP + 3;
const MAIN_CLASS: &str = "cms-debugger-main";
const CARDS_CLASS: &str = "cms-debugger-cards";
const DETAIL_CLASS: &str = "cms-debugger-detail";
/// Sizes at 96 dpi: the sidebar, the header, the status bar, a page in the sidebar, a card (its least width).
const SIDE: i32 = 216;
const HEAD: i32 = 76;
const STATUS: i32 = 30;
const ROW: i32 = 32;
const CARD_W: i32 = 170;
const CARD_H: i32 = 68;
const GAP: i32 = 12;

/// A COLORREF. The navy and gold are the admin's (admin/assets/admin.css).
const fn rgb(r: u8, g: u8, b: u8) -> u32 {
    r as u32 | (g as u32) << 8 | (b as u32) << 16
}
const SIDE_BG: u32 = rgb(0x13, 0x1F, 0x3A);
const SIDE_HOVER: u32 = rgb(0x1D, 0x2C, 0x4F);
const SIDE_ACTIVE: u32 = rgb(0x24, 0x36, 0x60);
const SIDE_TEXT: u32 = rgb(0xB4, 0xBE, 0xD3);
const SIDE_MUTE: u32 = rgb(0x6F, 0x7C, 0x99);
const SIDE_LINE: u32 = rgb(0x26, 0x34, 0x55);
const SIDE_LINE_STRONG: u32 = rgb(0x3A, 0x4B, 0x75);
const GOLD: u32 = rgb(0xD6, 0xB2, 0x6E);
const GOLD_HOVER: u32 = rgb(0xE2, 0xC4, 0x8A);
const NAVY: u32 = rgb(0x1B, 0x2B, 0x57);
const NAVY_DEEP: u32 = rgb(0x10, 0x1B, 0x30);
const PAPER: u32 = rgb(0xF5, 0xF6, 0xF9);
const CARD: u32 = rgb(0xFF, 0xFF, 0xFF);
const LINE: u32 = rgb(0xE4, 0xE7, 0xEE);
const LINE_STRONG: u32 = rgb(0xC9, 0xCF, 0xDA);
const LINE_HOVER: u32 = rgb(0xB9, 0xC4, 0xDA);
const INK: u32 = rgb(0x1C, 0x22, 0x33);
const INK_SOFT: u32 = rgb(0x45, 0x4D, 0x60);
const MUTE: u32 = rgb(0x6B, 0x73, 0x86);
const TINT: u32 = rgb(0xEE, 0xF2, 0xFA);
const SELECT_BG: u32 = rgb(0xFC, 0xF7, 0xEC);
const FOCUS: u32 = rgb(0x2F, 0x5F, 0xD0);
const GOOD: u32 = rgb(0x17, 0x73, 0x4A);
const GOOD_DOT: u32 = rgb(0x3D, 0xD6, 0x8C);
const GOOD_TINT: u32 = rgb(0xE6, 0xF4, 0xEC);
const BAD: u32 = rgb(0xB4, 0x23, 0x18);
const BAD_DOT: u32 = rgb(0xF0, 0x5A, 0x4A);
const BAD_TINT: u32 = rgb(0xFB, 0xEC, 0xEA);
const WARN: u32 = rgb(0x8A, 0x53, 0x00);
const WARN_TINT: u32 = rgb(0xFB, 0xF1, 0xDF);
const CODE_BG: u32 = rgb(0x16, 0x1E, 0x2E);
const CODE_BAR: u32 = rgb(0x1F, 0x29, 0x3D);
const CODE_HOVER: u32 = rgb(0x2A, 0x36, 0x50);
const CODE_LINE: u32 = rgb(0x26, 0x31, 0x48);
const CODE_MUTE: u32 = rgb(0x8E, 0x9A, 0xB3);
const BAR: u32 = rgb(0xC9, 0xCF, 0xDA);
const BAR_HOT: u32 = rgb(0x9A, 0xA3, 0xB5);
const WHITE: u32 = rgb(0xFF, 0xFF, 0xFF);

/// What a character of a code is: text, a tag of the CMS ({list}, {site:name}), a value of a list item
/// ([title], [list:title]), HTML, or a note ({# … #}). The palettes are by this order.
#[derive(Clone, Copy, PartialEq, Debug)]
enum Tok {
    Text,
    Tag,
    Item,
    Html,
    Note,
}
/// On the dark code block of the detail.
const DARK: [u32; 5] = [rgb(0xE3, 0xE8, 0xF1), rgb(0xF0, 0xC9, 0x7B), rgb(0x8C, 0xC8, 0xFF), rgb(0x8E, 0x9A, 0xB3), rgb(0x6F, 0x7C, 0x99)];
/// On a white card.
const LIGHT: [u32; 5] = [rgb(0x45, 0x4D, 0x60), rgb(0xA2, 0x6A, 0x0B), rgb(0x1F, 0x66, 0xC1), rgb(0x8A, 0x93, 0xA6), rgb(0xA0, 0xA7, 0xB5)];

const TAGS_HELP: &str = "点一个卡片，代码马上复制到剪贴板，粘贴到模板里就行；这里显示完整的代码和用法。\n\n\
    右上角的搜索框在全部标签里找（Ctrl+F）。方向键在卡片之间移动，回车复制。";
/// The maker's site and the copyright line, as the footer of the admin has them.
const WEBSITE: &str = "http://www.mili.cc";
const CREDIT: &str = "www.mili.cc · 版权归 cxyx@qq.com 所有";
const DEBUG_INTRO: &str ="点一个卡片运行它，结果显示在这里。生成全站、检查模板和检查服务在后台运行，运行时可以接着复制标签。";
const MAKER_HINT: &str = "可以拖进整个网站文件夹，也可以选几个 .html 文件。模板写到网页所在文件夹的 cms模板 里，原来的网页不动。";
const MAKER_ABOUT: &str = "把一套做好的静态网页（.html）做成这个 CMS 的模板：认出首页、栏目页、列表和详情页，把导航、列表、\
    正文和网站信息换成标签，样式、脚本和图片一起带上。网页是 UTF-8 还是 GBK 会自动认出。\n\n\
    写出来的有模板文件夹、栏目导入.csv（栏目的导入文件）和转换报告.txt。最后用新模板试生成一次，看和原网页有多像。";
const MAKER_NEXT: &str = "1. 看一下转换报告：每个网页认成了什么，和原网页有多像。\n\
    2. 点「装进网站」，模板复制到网站的 template 文件夹。\n\
    3. 到后台「网站 › 站点 › 模板」，在这套模板下勾上「同时导入它的初始内容」（栏目和网页里的内容），再点「使用这个模板」。只要栏目时，到「网站 › 栏目」点「导入」，选 栏目导入.csv。\n\
    4. 生成全站，打开网站看效果。";

/// What a card of 调试 or 说明 does instead of copying a code.
#[derive(Clone, Copy, PartialEq, Debug)]
enum Action {
    OpenAdmin,
    OpenSite,
    Manual,
    Website,
    CheckServers,
    Restart,
    Ports,
    Lan,
    Build,
    CheckTheme,
    Folder,
    Logs,
    Notepad,
    Autostart,
    Quit,
    Reload,
}

#[derive(Clone, Default, Debug, PartialEq)]
struct Item {
    name: String,
    code: String,
    text: String,
    /// A glyph of Segoe MDL2 Assets, 0 for none (the tags have none).
    icon: u16,
    action: Option<Action>,
    /// Shown in the detail under the name.
    picture: Option<Pic>,
}

/// The pictures of the window: 米莉 waving, the WeChat Pay code of 打赏, the author's code in WeChat.
#[derive(Clone, Copy, Debug, PartialEq)]
enum Pic {
    Millie,
    Donate,
    Wechat,
}

/// A picture of GDI+ and its size in pixels.
#[derive(Clone, Copy)]
struct Picture {
    image: *mut GpImage,
    w: i32,
    h: i32,
}

#[derive(Clone, Default, Debug, PartialEq)]
struct Group {
    name: String,
    items: Vec<Item>,
}

#[derive(Clone, Copy, Default, Debug, PartialEq)]
enum Kind {
    #[default]
    Tags,
    Maker,
    Debug,
    About,
}

/// A page of the sidebar; `note` is said above its cards (the tags are loading, or could not be read).
#[derive(Clone, Default, Debug, PartialEq)]
struct Page {
    name: String,
    icon: u16,
    about: String,
    note: String,
    groups: Vec<Group>,
    kind: Kind,
}

/// An item: its page, group and place in the group.
#[derive(Clone, Copy, PartialEq, Debug)]
struct Pick {
    page: usize,
    group: usize,
    item: usize,
}

#[derive(Clone, Copy, PartialEq, Debug)]
enum Tone {
    Plain,
    Good,
    Bad,
}

#[derive(Clone, Copy, PartialEq, Debug)]
enum Button {
    Folder,
    Install,
    OpenOut,
    Report,
    CopyCode,
    CopyLog,
}

/// What of the main window is under the mouse.
#[derive(Clone, Copy, PartialEq)]
enum Hot {
    Page(usize),
    Admin,
    Site,
    AdminUrl,
    SiteUrl,
    Clear,
}

/// What of the cards or the detail is under the mouse: a card, a button, the scroll bar.
#[derive(Clone, Copy, PartialEq, Debug)]
enum PaneHot {
    Card(usize),
    Button(Button),
    Bar,
}

/// A card: its item and where it is in the whole (scrolled) list.
struct Slot {
    pick: Pick,
    rect: RECT,
}

struct GroupHead {
    text: String,
    count: usize,
    rect: RECT,
}

/// The RESULT line of `debugger.php make`.
#[derive(Clone, Default, Debug, PartialEq)]
struct MakeResult {
    ok: bool,
    theme: String,
    theme_dir: String,
    out_dir: String,
    report: String,
    columns: u32,
    entries: u32,
    likeness: u32,
    error: String,
}

#[derive(Default)]
struct Maker {
    log: String,
    running: bool,
    result: Option<MakeResult>,
}

/// The last job of 调试 and its output; its name is the name of its card.
struct Job {
    name: &'static str,
    log: String,
    tone: Tone,
    running: bool,
}

/// What the detail shows, top to bottom.
enum Block {
    Crumb(String),
    Title(String),
    /// A small heading, and a word after it in its colour (正在运行…, 完成).
    Heading(String, String, u32),
    Text(String),
    /// A tag's code, highlighted, under a bar with 复制.
    Code(String),
    /// The output of a job.
    Log(String),
    Buttons(Vec<Button>),
    Picture(Pic),
}

struct Placed {
    block: Block,
    rect: RECT,
    lay: Lay,
    buttons: Vec<(Button, RECT)>,
}

/// The scrolling of the cards or of the detail, in a window w × h showing `content` pixels; the bar is drawn here.
#[derive(Default, Clone, Copy)]
struct Scroll {
    pos: i32,
    content: i32,
    w: i32,
    h: i32,
    /// While the thumb is dragged: where the mouse and the list were.
    drag: Option<(i32, i32)>,
    hot: bool,
}

/// A monospaced font for codes, and one for the Chinese in them, sharing a baseline.
struct Mono {
    latin: HFONT,
    cjk: HFONT,
    ascent: i32,
    line: i32,
}

/// A piece of a laid-out code: characters of one font and colour, one after another on a line.
struct Run {
    x: i32,
    y: i32,
    end: i32,
    font: HFONT,
    color: u32,
    text: Vec<u16>,
}

#[derive(Default)]
struct Lay {
    runs: Vec<Run>,
    height: i32,
}

struct Fonts {
    body: HFONT,
    bold: HFONT,
    small: HFONT,
    small_bold: HFONT,
    note: HFONT,
    h1: HFONT,
    h2: HFONT,
    brand: HFONT,
    big: HFONT,
    icon: HFONT,
    icon_small: HFONT,
    icon_big: HFONT,
    code: Mono,
    mini: Mono,
}

struct Ui {
    main: HWND,
    cards: HWND,
    detail: HWND,
    search: HWND,
    f: Fonts,
    edit_brush: HBRUSH,
    pages: Vec<Page>,
    page: usize,
    query: String,
    results: Vec<Pick>,
    // The main window.
    page_rects: Vec<RECT>,
    labels: Vec<(&'static str, RECT)>,
    service_top: i32,
    admin_row: RECT,
    site_row: RECT,
    admin_btn: RECT,
    site_btn: RECT,
    search_box: RECT,
    clear_btn: RECT,
    hot: Option<Hot>,
    tracking: bool,
    search_focus: bool,
    last_focus: HWND,
    /// Whether the admin and the site preview answer (None: not known).
    health: [Option<bool>; 2],
    /// 米莉 in the free space of the sidebar (empty when there is none), its frame, whether it is moving.
    millie_rect: RECT,
    millie: Picture,
    donate: Picture,
    wechat: Picture,
    frame: usize,
    waving: bool,
    // The cards.
    slots: Vec<Slot>,
    heads: Vec<GroupHead>,
    note: Option<(String, u32, RECT)>,
    drop: Option<RECT>,
    result: Option<RECT>,
    card_buttons: Vec<(Button, RECT)>,
    cards_scroll: Scroll,
    card_hot: Option<PaneHot>,
    cards_tracking: bool,
    selected: Option<Pick>,
    focus: Option<usize>,
    cards_focused: bool,
    // The detail.
    blocks: Vec<Placed>,
    detail_scroll: Scroll,
    detail_hot: Option<PaneHot>,
    detail_tracking: bool,
    copied: bool,
    // What runs.
    status: (Tone, String),
    busy: Option<&'static str>,
    job: Option<Job>,
    maker: Maker,
    told_tray: bool,
}

thread_local! {
    static UI: RefCell<Option<Ui>> = const { RefCell::new(None) };
    /// The width of a character in a font, for laying out codes.
    static WIDTHS: RefCell<HashMap<(isize, char), i32>> = RefCell::new(HashMap::new());
}
/// The main window, for the threads of the jobs.
static MAIN: AtomicIsize = AtomicIsize::new(0);
static DPI: AtomicI32 = AtomicI32::new(96);

enum Done {
    /// The output of `debugger.php tags`.
    Catalog(Result<String, String>),
    /// A line of output: of 生成模板 (true) or of the job.
    Line(bool, String),
    /// A job's name, what to say when it worked, whether it did, what it said last.
    Job(&'static str, &'static str, bool, String),
    Make(MakeResult),
}
static DONE: Mutex<Vec<Done>> = Mutex::new(Vec::new());

fn post(done: Done) {
    DONE.lock().unwrap().push(done);
    unsafe { PostMessageW(MAIN.load(Ordering::Relaxed) as HWND, WM_DONE, 0, 0) };
}

/// The state, unless a message sent while it is in use comes back here: then nothing happens.
fn with_ui<R>(f: impl FnOnce(&mut Ui) -> R) -> Option<R> {
    UI.with(|cell| {
        let mut ui = cell.try_borrow_mut().ok()?;
        ui.as_mut().map(f)
    })
}

/// Pixels at 96 dpi to pixels of this screen.
fn s(v: i32) -> i32 {
    v * DPI.load(Ordering::Relaxed) / 96
}

fn rect(left: i32, top: i32, right: i32, bottom: i32) -> RECT {
    RECT { left, top, right, bottom }
}

fn inset(r: RECT, left: i32, top: i32, right: i32, bottom: i32) -> RECT {
    rect(r.left + left, r.top + top, r.right - right, r.bottom - bottom)
}

fn down_by(r: RECT, dy: i32) -> RECT {
    rect(r.left, r.top + dy, r.right, r.bottom + dy)
}

fn contains(r: &RECT, x: i32, y: i32) -> bool {
    x >= r.left && x < r.right && y >= r.top && y < r.bottom
}

/// The window position in an LPARAM of a mouse message.
fn point(lp: LPARAM) -> (i32, i32) {
    ((lp & 0xFFFF) as u16 as i16 as i32, ((lp >> 16) & 0xFFFF) as u16 as i16 as i32)
}

fn client_size(hwnd: HWND) -> (i32, i32) {
    let mut r: RECT = unsafe { zeroed() };
    unsafe { GetClientRect(hwnd, &mut r) };
    (r.right, r.bottom)
}

fn key_down(vk: u16) -> bool {
    unsafe { GetKeyState(vk as i32) < 0 }
}

/// Creates the main window, hidden. show() shows it.
pub fn create() {
    static GDIPLUS: Once = Once::new();
    GDIPLUS.call_once(|| unsafe {
        let input = GdiplusStartupInput { GdiplusVersion: 1, DebugEventCallback: 0, SuppressBackgroundThread: 0, SuppressExternalCodecs: 0 };
        let mut token = 0usize;
        GdiplusStartup(&mut token, &input, null_mut());
    });
    unsafe {
        let screen = GetDC(null_mut());
        DPI.store(GetDeviceCaps(screen, LOGPIXELSY as _).max(96), Ordering::Relaxed);
        ReleaseDC(null_mut(), screen);
        let instance = GetModuleHandleW(null());
        let big = load_icon(GetSystemMetrics(SM_CXICON));
        for (class, proc_) in [(MAIN_CLASS, main_proc as WndProc), (CARDS_CLASS, cards_proc as WndProc), (DETAIL_CLASS, detail_proc as WndProc)] {
            let name = wide(class);
            let wc = WNDCLASSW {
                style: CS_HREDRAW | CS_VREDRAW,
                lpfnWndProc: Some(proc_),
                hInstance: instance,
                hIcon: big,
                hCursor: LoadCursorW(null_mut(), IDC_ARROW),
                lpszClassName: name.as_ptr(),
                ..zeroed()
            };
            RegisterClassW(&wc);
        }
        let (sw, sh) = (GetSystemMetrics(SM_CXSCREEN), GetSystemMetrics(SM_CYSCREEN));
        let (w, h) = (s(1280).min(sw * 9 / 10), s(820).min(sh * 9 / 10));
        let main = CreateWindowExW(
            0,
            wide(MAIN_CLASS).as_ptr(),
            wide(TITLE).as_ptr(),
            WS_OVERLAPPEDWINDOW | WS_CLIPCHILDREN,
            (sw - w) / 2,
            (sh - h) / 2,
            w,
            h,
            null_mut(),
            null_mut(),
            instance,
            null(),
        );
        SendMessageW(main, WM_SETICON, ICON_BIG as usize, big as isize);
        SendMessageW(main, WM_SETICON, ICON_SMALL as usize, load_icon(GetSystemMetrics(SM_CXSMICON)) as isize);
        let child = |class: &str, style: u32| {
            CreateWindowExW(0, wide(class).as_ptr(), null(), WS_CHILD | WS_VISIBLE | style, 0, 0, 0, 0, main, null_mut(), instance, null())
        };
        let cards = child(CARDS_CLASS, WS_TABSTOP);
        let detail = child(DETAIL_CLASS, 0);
        let search = child("EDIT", WS_TABSTOP | ES_AUTOHSCROLL as u32);
        let f = fonts();
        SendMessageW(search, WM_SETFONT, f.body as usize, 0);
        SendMessageW(search, EM_SETCUEBANNER, 1, wide("搜索全部标签　Ctrl+F").as_ptr() as isize);
        for hwnd in [main, cards, detail] {
            DragAcceptFiles(hwnd, 1);
            // Run as administrator, the window still takes files from Explorer (WM_COPYGLOBALDATA is 0x49).
            for msg in [WM_DROPFILES, WM_COPYDATA, 0x0049] {
                ChangeWindowMessageFilterEx(hwnd, msg, MSGFLT_ALLOW, null_mut());
            }
        }
        MAIN.store(main as isize, Ordering::Relaxed);
        // The servers answered before the window is made (main.rs); without a site there are none.
        let site = APP.with_borrow(|a| a.as_ref().is_some_and(App::has_site));
        let health = if site { [Some(true); 2] } else { [None; 2] };
        let none = rect(0, 0, 0, 0);
        UI.set(Some(Ui {
            main,
            cards,
            detail,
            search,
            f,
            edit_brush: CreateSolidBrush(CARD),
            pages: loading_pages(),
            page: 0,
            query: String::new(),
            results: Vec::new(),
            page_rects: Vec::new(),
            labels: Vec::new(),
            service_top: 0,
            admin_row: none,
            site_row: none,
            admin_btn: none,
            site_btn: none,
            search_box: none,
            clear_btn: none,
            hot: None,
            tracking: false,
            search_focus: false,
            last_focus: cards,
            health,
            millie_rect: none,
            millie: picture(MILLIE_PNG),
            donate: picture(DONATE_PNG),
            wechat: picture(WECHAT_PNG),
            frame: 0,
            waving: false,
            slots: Vec::new(),
            heads: Vec::new(),
            note: None,
            drop: None,
            result: None,
            card_buttons: Vec::new(),
            cards_scroll: Scroll::default(),
            card_hot: None,
            cards_tracking: false,
            selected: None,
            focus: None,
            cards_focused: false,
            blocks: Vec::new(),
            detail_scroll: Scroll::default(),
            detail_hot: None,
            detail_tracking: false,
            copied: false,
            status: (Tone::Plain, if site { String::new() } else { NO_SITE.into() }),
            busy: None,
            job: None,
            maker: Maker::default(),
            told_tray: false,
        }));
    }
    layout_main();
}

type WndProc = unsafe extern "system" fn(HWND, u32, WPARAM, LPARAM) -> LRESULT;

fn make_font(px: i32, weight: u32, face: &str) -> HFONT {
    unsafe {
        CreateFontW(
            -s(px),
            0,
            0,
            0,
            weight as i32,
            0,
            0,
            0,
            DEFAULT_CHARSET as u32,
            OUT_DEFAULT_PRECIS as u32,
            CLIP_DEFAULT_PRECIS as u32,
            CLEARTYPE_QUALITY as u32,
            (DEFAULT_PITCH | FF_DONTCARE) as u32,
            wide(face).as_ptr(),
        )
    }
}

fn fonts() -> Fonts {
    let (ui, icons) = ("Microsoft YaHei UI", "Segoe MDL2 Assets");
    Fonts {
        body: make_font(14, FW_NORMAL, ui),
        bold: make_font(14, FW_SEMIBOLD, ui),
        small: make_font(12, FW_NORMAL, ui),
        small_bold: make_font(12, FW_SEMIBOLD, ui),
        note: make_font(13, FW_NORMAL, ui),
        h1: make_font(22, FW_SEMIBOLD, ui),
        h2: make_font(20, FW_SEMIBOLD, ui),
        brand: make_font(16, FW_SEMIBOLD, ui),
        big: make_font(17, FW_SEMIBOLD, ui),
        icon: make_font(16, FW_NORMAL, icons),
        icon_small: make_font(12, FW_NORMAL, icons),
        icon_big: make_font(28, FW_NORMAL, icons),
        code: Mono::new(13),
        mini: Mono::new(12),
    }
}

impl Mono {
    fn new(px: i32) -> Mono {
        let (latin, cjk) = (make_font(px, FW_NORMAL, "Consolas"), make_font(px, FW_NORMAL, "Microsoft YaHei UI"));
        let (mut ascent, mut descent) = (0, 0);
        unsafe {
            let dc = GetDC(null_mut());
            for font in [latin, cjk] {
                let old = SelectObject(dc, font);
                let mut tm: TEXTMETRICW = zeroed();
                GetTextMetricsW(dc, &mut tm);
                SelectObject(dc, old);
                ascent = ascent.max(tm.tmAscent);
                descent = descent.max(tm.tmDescent);
            }
            ReleaseDC(null_mut(), dc);
        }
        Mono { latin, cjk, ascent: ascent + s(1), line: ascent + descent + s(2) }
    }

    /// Consolas has no Chinese: those characters (and any not Latin) come from the other font.
    fn font(&self, ch: char) -> HFONT {
        let c = ch as u32;
        if c < 0x250 || (0x2000..0x2070).contains(&c) {
            self.latin
        } else {
            self.cjk
        }
    }
}

/// Shows the main window in front, also when it is minimized or in the tray.
pub fn show() {
    let main = main_window();
    if main.is_null() {
        return;
    }
    unsafe {
        ShowWindow(main, if IsIconic(main) != 0 { SW_RESTORE } else { SW_SHOW });
        SetForegroundWindow(main);
    }
}

/// The main window, to own the dialogs (null before it exists).
pub fn main_window() -> HWND {
    MAIN.load(Ordering::Relaxed) as HWND
}

/// Paints the main window again: the addresses in it changed.
pub fn refresh() {
    let main = main_window();
    if !main.is_null() {
        unsafe { InvalidateRect(main, null(), 0) };
    }
}

/// Says something in the status bar.
pub fn notice(text: &str) {
    set_status(Tone::Bad, text.to_string());
}

/// 开机自启动 changed (here or in the tray menu): the card says how it is now.
pub fn autostart_changed(on: bool) {
    with_ui(|u| {
        for item in u.pages.iter_mut().flat_map(|p| &mut p.groups).flat_map(|g| &mut g.items) {
            if item.action == Some(Action::Autostart) {
                item.name = autostart_name(on).into();
            }
        }
    });
    relayout_cards();
    relayout_detail();
    let text = if on { "开机自启动已打开：登录 Windows 时调试器在托盘里启动。" } else { "开机自启动已关闭。" };
    set_status(Tone::Good, text.into());
}

/// 局域网访问 changed (here or in the tray menu): the card says how it is now, the status bar the address.
pub fn lan_changed(on: bool) {
    with_ui(|u| {
        for item in u.pages.iter_mut().flat_map(|p| &mut p.groups).flat_map(|g| &mut g.items) {
            if item.action == Some(Action::Lan) {
                item.name = lan_name(on).into();
            }
        }
        u.health = [Some(true); 2]; // it was restarted and answers
    });
    relayout_cards();
    relayout_detail();
    let url = APP.with_borrow(|a| a.as_ref().map(App::lan_url)).unwrap_or_default();
    let text = match (on, url.is_empty()) {
        (true, false) => format!("局域网访问已打开：别的电脑和手机打开 {url} 看网站。"),
        (true, true) => "局域网访问已打开，但这台电脑现在没有连上网络。".into(),
        _ => "局域网访问已关闭：网站只能在这台电脑上打开。".into(),
    };
    set_status(Tone::Good, text);
}

fn lan_name(on: bool) -> &'static str {
    if on {
        "局域网访问：开"
    } else {
        "局域网访问：关"
    }
}

fn autostart_name(on: bool) -> &'static str {
    if on {
        "开机自启动：开"
    } else {
        "开机自启动：关"
    }
}

/// Reads the tags in the background: `php mili/debugger.php tags`.
pub fn load_catalog() {
    let Some((cmd, job)) = APP.with_borrow(|a| a.as_ref().map(|a| (a.php(&["mili/debugger.php", "tags"]), a.job as isize))) else {
        return;
    };
    std::thread::spawn(move || {
        let mut out = String::new();
        let (ok, errors) = run_php(cmd, job, |line| {
            out.push_str(line);
            out.push('\n');
        });
        post(Done::Catalog(if ok { Ok(out) } else { Err(join(&out, &errors)) }));
    });
}

/// Keys for the whole window, before the focused control sees them (the message loop of main.rs asks): Ctrl+F, Tab,
/// Esc, Ctrl+Tab and Ctrl+PageUp/PageDown, and Enter and ↓ in the search box. True when the key was used.
pub fn translate(msg: &MSG) -> bool {
    if msg.message != WM_KEYDOWN {
        return false;
    }
    let Some((main, search, cards, searching)) = with_ui(|u| (u.main, u.search, u.cards, !u.query.is_empty())) else { return false };
    if msg.hwnd.is_null() || unsafe { GetAncestor(msg.hwnd, GA_ROOT) } != main {
        return false;
    }
    let (vk, in_search) = (msg.wParam as u16, msg.hwnd == search);
    match vk {
        0x46 if key_down(VK_CONTROL) => unsafe {
            SetFocus(search);
            SendMessageW(search, EM_SETSEL, 0, -1);
        },
        VK_TAB | VK_NEXT | VK_PRIOR if key_down(VK_CONTROL) => {
            let back = vk == VK_PRIOR || vk == VK_TAB && key_down(VK_SHIFT);
            if let Some(next) = with_ui(|u| (u.page + if back { u.pages.len() - 1 } else { 1 }) % u.pages.len()) {
                select_page(next);
            }
        }
        VK_TAB => unsafe {
            SetFocus(if in_search { cards } else { search });
        },
        VK_ESCAPE if searching => {
            set_text(search, "");
            unsafe { SetFocus(cards) };
        }
        VK_ESCAPE if in_search => unsafe {
            SetFocus(cards);
        },
        VK_RETURN | VK_DOWN if in_search => {
            unsafe { SetFocus(cards) };
            let first = with_ui(|u| {
                let r = u.slots.first()?.rect;
                u.focus = Some(0);
                Some(r)
            });
            if let Some(r) = first.flatten() {
                show_card(r);
                if vk == VK_RETURN {
                    activate(0);
                }
            }
        }
        _ => return false,
    }
    true
}

// ---- The pages ----

/// The pages while the tags are read: a page that says so, and the tools.
fn loading_pages() -> Vec<Page> {
    let mut pages = vec![Page { name: "模板标签".into(), icon: 0xE8F1, about: "正在读取标签…".into(), note: "正在读取标签…".into(), ..Default::default() }];
    pages.extend(tool_pages());
    pages
}

/// The pages of the output of `debugger.php tags`: records end with \x1E, their fields with \x1F; T is a page (its
/// name, icon, line under its name), G a group, I a tag (name, code, how to use it).
fn parse_catalog(out: &str) -> Vec<Page> {
    let mut pages: Vec<Page> = Vec::new();
    for record in out.split('\u{1e}') {
        let fields: Vec<&str> = record.split('\u{1f}').collect();
        if let ["T", name, icon, about] = fields[..] {
            let icon = u16::from_str_radix(icon, 16).unwrap_or(0xE8A5);
            pages.push(Page { name: name.into(), icon, about: about.into(), ..Default::default() });
            continue;
        }
        let Some(page) = pages.last_mut() else { continue };
        match fields[..] {
            ["G", name] => page.groups.push(Group { name: name.into(), items: Vec::new() }),
            ["I", name, code, text] => {
                if page.groups.is_empty() {
                    page.groups.push(Group::default());
                }
                let item = Item { name: name.into(), code: code.into(), text: text.into(), ..Default::default() };
                page.groups.last_mut().unwrap().items.push(item);
            }
            _ => {}
        }
    }
    pages
}

/// 生成模板, 调试 and 说明.
fn tool_pages() -> Vec<Page> {
    let a = |name: &str, icon: u16, action: Action, text: &str| Item { name: name.into(), icon, action: Some(action), text: text.into(), ..Default::default() };
    let t = |name: &str, icon: u16, text: String| Item { name: name.into(), icon, text, ..Default::default() };
    let p = |name: &str, icon: u16, text: &str, pic: Pic| Item { name: name.into(), icon, text: text.into(), picture: Some(pic), ..Default::default() };
    let group = |name: &str, items: Vec<Item>| Group { name: name.into(), items };
    vec![
        Page { name: "生成模板".into(), icon: 0xE945, about: "把做好的静态网页拖进来，自动做成这个 CMS 的模板。".into(), kind: Kind::Maker, ..Default::default() },
        Page {
            name: "调试".into(),
            icon: 0xEBE8,
            about: "打开后台和网站、生成全站、检查模板和服务、看日志。".into(),
            kind: Kind::Debug,
            groups: vec![
                group("服务", vec![
                    a("打开后台", 0xE7EF, Action::OpenAdmin, "在默认浏览器里打开后台，地址在左下角。第一次打开时建管理员账号。"),
                    a("打开网站", 0xE774, Action::OpenSite, "在浏览器里打开生成好的网站（html 文件夹）。改了模板或内容以后，先「生成全站」再看。"),
                    a("检查服务", 0xE9D9, Action::CheckServers, "检查后台、网站预览、访客统计（visit.php）和表单留言（form.php）能不能打开，结果显示在右边。"),
                    a("重启服务", 0xE72C, Action::Restart, "停止再启动网站和后台的服务。服务没有反应时用。"),
                    a("修改端口…", 0xE713, Action::Ports, "换网站和后台共用的端口，保存在 mili\\data\\debugger.ini。端口被别的程序占用时用。"),
                    a(lan_name(APP.with_borrow(|a| a.as_ref().is_some_and(|a| a.lan))), 0xE968, Action::Lan, "打开以后，同一网络里的电脑和手机可以用 http://这台电脑的IP:端口/ 看网站预览（「检查服务」写着完整的地址），表单和统计也能用；后台仍然只能在这台电脑上打开。这台电脑连着的每个网络（包括 VPN）都能打开网站，在公共场所的网络里请关掉。别的电脑打不开时，在 Windows 防火墙里允许这个端口。点一下切换。"),
                ]),
                group("网站", vec![
                    a("生成全站", 0xE768, Action::Build, "运行 mili\\build.php，把网站重新生成到 html 文件夹，和后台的「生成全站」一样，也会备份一次数据库。结果显示在右边。"),
                    a("检查模板", 0xE73E, Action::CheckTheme, "用网站现在的模板试着生成一次：生成到临时文件夹，网站不变。模板有错时，右边写着哪个文件第几行。"),
                    a("打开网站文件夹", 0xE838, Action::Folder, "在资源管理器里打开网站目录：template 是模板，upload 是上传的图片，html 是生成的网页，mili\\data 是数据库、备份和日志。"),
                ]),
                group("日志", vec![
                    a("查看日志", 0xE81C, Action::Logs, "在右边显示最近的日志：调试器和 PHP 服务（mili\\data\\logs\\debugger.log）、后台出错（admin-errors.log）、表单和统计出错（mili\\data\\inbox\\php-errors.log）。"),
                    a("用记事本打开日志", 0xE70F, Action::Notepad, "用记事本打开完整的 debugger.log。"),
                ]),
                group("程序", vec![
                    a(autostart_name(autostart_on(RUN_KEY)), 0xE823, Action::Autostart, "登录 Windows 时自动启动调试器，只在托盘里，不打开窗口。点一下切换。"),
                    a("关闭程序", 0xE7E8, Action::Quit, "停止网站和后台的服务，退出调试器。关掉窗口只是藏到托盘，服务还在运行。"),
                ]),
            ],
            ..Default::default()
        },
        Page {
            name: "说明".into(),
            icon: 0xE946,
            about: "MILICMS 的由来，作者的微信和打赏，怎么用这个调试器，和它的文件、端口、版本。".into(),
            kind: Kind::About,
            groups: vec![
                group("使用", vec![
                    t("复制标签", 0xE8C8, "左边「模板标签」下的每一页是模板的一部分：网页是每个网页都有的页头、页脚，后面是首页、单页、列表页、详情页，最后是表单搜索、语法和标签速查。点一个卡片，代码马上复制到剪贴板，右边显示代码和用法。把代码粘贴到 template\\模板名\\ 里的 .twig 文件：pages 里是页面，partials 里是页头、页脚这样的片段。".into()),
                    t("搜索", 0xE721, "在右上角的搜索框里输入词，比如 导航、分页、图片、表单：名称、代码和说明里有这些词的标签都列出来。Ctrl+F 到搜索框，回车复制第一个，Esc 清空。".into()),
                    t("改模板的步骤", 0xE70F, "1. 用编辑器打开 template\\模板名\\ 里的文件。\n2. 粘贴标签，保存。\n3. 「调试 › 检查模板」：有错时写出文件和行号。\n4. 「调试 › 生成全站」，再「打开网站」看效果。".into()),
                    t("生成模板", 0xE945, format!("{MAKER_ABOUT}\n\n把网页拖到窗口的任何地方都行，会转到「生成模板」页开始生成。")),
                    a("开发手册", 0xE8F1, Action::Manual, "在浏览器里打开后台的开发手册：每个标签的写法和例子。要先登录后台。"),
                    t("键盘", 0xE765, "Ctrl+F 搜索，Esc 清空搜索。方向键在卡片之间移动，回车或空格复制或运行。Tab 在搜索框和卡片之间切换。Ctrl+Tab、Ctrl+Shift+Tab 换到下一页、上一页。".into()),
                ]),
                group("关于", vec![
                    p("关于 MILICMS", 0xEB51, ABOUT, Pic::Millie),
                    p("微信联系作者", 0xE8F2, WECHAT, Pic::Wechat),
                    p("打赏", 0xE7BF, DONATE, Pic::Donate),
                    t("文件和端口", 0xE8B7, "调试器放在网站目录的最外层（和 mili、admin、template、upload、html 在一起）才能调试；放在别处也能打开，模板标签和生成模板照常能用。网站和后台用同一个端口（网站在 /，后台在 /admin/：后台文件夹改了名，地址跟着变），端口和「局域网访问」存在 mili\\data\\debugger.ini，日志在 mili\\data\\logs\\debugger.log（没有网站时在 %LOCALAPPDATA%\\cms-debugger）。PHP 和 CMS 程序是调试器自带的，第一次启动时解压到 %LOCALAPPDATA%\\cms-debugger。".into()),
                    t("托盘", 0xE946, "关掉窗口时，调试器留在托盘里，后台和网站照常能打开。双击托盘图标再打开窗口；右键菜单里有「关闭程序」。".into()),
                    t("版本", 0xE946, format!("MILICMS 调试器 {}，自带 {BUNDLE_ID}。", env!("CARGO_PKG_VERSION"))),
                    a("www.mili.cc", 0xE774, Action::Website, "版权归 cxyx@qq.com 所有。有问题请联系 cxyx@qq.com。点一下在浏览器里打开 www.mili.cc。"),
                ]),
            ],
            ..Default::default()
        },
    ]
}

fn apply_catalog(output: Result<String, String>) {
    let mut pages = output.as_deref().map(parse_catalog).unwrap_or_default();
    if pages.is_empty() {
        let why = match &output {
            Err(e) => e.trim().to_string(),
            Ok(_) => "mili\\debugger.php 没有输出。".into(),
        };
        let reload = Item { name: "重新读取标签".into(), icon: 0xE72C, action: Some(Action::Reload), text: "再运行一次 mili\\debugger.php tags。".into(), ..Default::default() };
        pages.push(Page {
            name: "模板标签".into(),
            icon: 0xE8F1,
            about: "读不出标签。".into(),
            note: format!("读不出标签：{why}\n\n到「调试」点「查看日志」看原因。"),
            groups: vec![Group { name: String::new(), items: vec![reload] }],
            kind: Kind::Tags,
        });
    }
    pages.extend(tool_pages());
    with_ui(|u| {
        let current = u.pages.get(u.page).map(|p| p.name.clone());
        u.page = current.and_then(|name| pages.iter().position(|p| p.name == name)).unwrap_or(0);
        u.pages = pages;
        u.results = search_tags(&u.pages, &u.query);
        u.selected = None;
        u.focus = None;
        u.card_hot = None;
    });
    layout_main();
    relayout_cards();
    relayout_detail();
    if output.is_err() {
        set_status(Tone::Bad, "读不出标签，原因写在「模板标签」页。".into());
    }
}

/// The tags that have every word of the query in their name, code, text, group or page, in the order of the pages.
fn search_tags(pages: &[Page], query: &str) -> Vec<Pick> {
    let words: Vec<String> = query.to_lowercase().split_whitespace().map(String::from).collect();
    let mut found = Vec::new();
    if words.is_empty() {
        return found;
    }
    for (p, page) in pages.iter().enumerate().filter(|(_, p)| p.kind == Kind::Tags) {
        for (g, group) in page.groups.iter().enumerate() {
            for (i, item) in group.items.iter().enumerate().filter(|(_, i)| i.action.is_none()) {
                let hay = format!("{}\n{}\n{}\n{}\n{}", item.name, item.code, item.text, group.name, page.name).to_lowercase();
                if words.iter().all(|w| hay.contains(w.as_str())) {
                    found.push(Pick { page: p, group: g, item: i });
                }
            }
        }
    }
    found
}

fn item_at(u: &Ui, pick: Pick) -> &Item {
    &u.pages[pick.page].groups[pick.group].items[pick.item]
}

fn select_page(i: usize) {
    let Some((search, searching)) = with_ui(|u| (u.search, !u.query.is_empty())) else { return };
    if searching {
        set_text(search, ""); // EN_CHANGE: search_changed
    }
    with_ui(|u| {
        if i < u.pages.len() {
            u.page = i;
            u.selected = None;
            u.focus = None;
            u.card_hot = None;
            u.copied = false;
            u.cards_scroll.pos = 0;
            u.detail_scroll.pos = 0;
        }
    });
    relayout_cards();
    relayout_detail();
    refresh();
}

/// EN_CHANGE of the search box.
fn search_changed() {
    let Some(search) = with_ui(|u| u.search) else { return };
    let query = window_text(search).trim().to_string();
    let changed = with_ui(|u| {
        if query == u.query {
            return false;
        }
        u.results = search_tags(&u.pages, &query);
        u.query = query;
        u.selected = None;
        u.focus = None;
        u.card_hot = None;
        u.copied = false;
        u.cards_scroll.pos = 0;
        u.detail_scroll.pos = 0;
        true
    });
    if changed == Some(true) {
        relayout_cards();
        relayout_detail();
        refresh();
    }
}

fn window_text(hwnd: HWND) -> String {
    let len = unsafe { GetWindowTextLengthW(hwnd) };
    let mut buf = vec![0u16; len.max(0) as usize + 1];
    let got = unsafe { GetWindowTextW(hwnd, buf.as_mut_ptr(), buf.len() as i32) };
    String::from_utf16_lossy(&buf[..got.max(0) as usize])
}

// ---- The main window: the sidebar, the header with the search, the status bar ----

extern "system" fn main_proc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    unsafe {
        match msg {
            WM_PAINT => paint(hwnd, draw_main),
            WM_PRINTCLIENT => render(hwnd, wp as HDC, draw_main),
            WM_ERASEBKGND => return 1,
            WM_SIZE if wp as u32 != SIZE_MINIMIZED => {
                layout_main();
                wave(false);
            }
            WM_SHOWWINDOW => {
                if wp != 0 {
                    wave(false);
                }
                return DefWindowProcW(hwnd, msg, wp, lp);
            }
            WM_TIMER if wp == MILLIE_TIMER => wave(true),
            WM_GETMINMAXINFO => {
                let info = lp as *mut MINMAXINFO;
                (*info).ptMinTrackSize = POINT { x: s(980), y: s(700) };
            }
            WM_MOUSEMOVE => {
                let (x, y) = point(lp);
                let (changed, track) = with_ui(|u| {
                    let hot = main_hit(u, x, y);
                    let changed = hot != u.hot;
                    u.hot = hot;
                    (changed, !std::mem::replace(&mut u.tracking, true))
                })
                .unwrap_or((false, false));
                if track {
                    track_leave(hwnd);
                }
                if changed {
                    InvalidateRect(hwnd, null(), 0);
                }
            }
            WM_MOUSELEAVE => {
                with_ui(|u| {
                    u.tracking = false;
                    u.hot = None;
                });
                InvalidateRect(hwnd, null(), 0);
            }
            WM_SETCURSOR if wp as HWND == hwnd && (lp & 0xFFFF) as u32 == HTCLIENT && with_ui(|u| u.hot.is_some()) == Some(true) => {
                SetCursor(LoadCursorW(null_mut(), IDC_HAND));
                return 1;
            }
            WM_LBUTTONDOWN => click_main(point(lp)),
            WM_COMMAND => {
                let search = with_ui(|u| u.search).unwrap_or(null_mut());
                if lp as HWND == search {
                    match (wp >> 16) as u32 & 0xFFFF {
                        EN_CHANGE => search_changed(),
                        code @ (EN_SETFOCUS | EN_KILLFOCUS) => {
                            with_ui(|u| u.search_focus = code == EN_SETFOCUS);
                            InvalidateRect(hwnd, null(), 0);
                        }
                        _ => {}
                    }
                }
            }
            WM_CTLCOLOREDIT => {
                let dc = wp as HDC;
                SetTextColor(dc, INK);
                SetBkColor(dc, CARD);
                return with_ui(|u| u.edit_brush as LRESULT).unwrap_or(0);
            }
            // Back from another program, the focus goes where it was: the search box or the cards.
            WM_ACTIVATE => {
                if wp & 0xFFFF == 0 {
                    let focus = GetFocus();
                    with_ui(|u| u.last_focus = focus);
                }
                return DefWindowProcW(hwnd, msg, wp, lp);
            }
            WM_SETFOCUS => {
                if let Some(target) = with_ui(|u| if u.last_focus == u.search { u.search } else { u.cards }) {
                    SetFocus(target);
                }
            }
            WM_MOUSEWHEEL => wheel(wp, lp),
            WM_DROPFILES => dropped(wp as HDROP),
            WM_DONE => finish(),
            // Closing the window keeps the servers: the tray icon brings it back, its menu quits.
            WM_CLOSE => {
                ShowWindow(hwnd, SW_HIDE);
                if with_ui(|u| !std::mem::replace(&mut u.told_tray, true)) == Some(true) {
                    let text = "关掉的只是窗口：后台和网站照常能打开。双击托盘图标再打开窗口，右键菜单里可以关闭程序。";
                    APP.with_borrow(|a| a.iter().for_each(|a| a.notify(NIM_MODIFY, Some(("MILICMS 调试器还在运行", text)))));
                }
            }
            _ => return DefWindowProcW(hwnd, msg, wp, lp),
        }
    }
    0
}

/// Places the pages in the sidebar, the search box and the panes for the size of the main window.
fn layout_main() {
    let Some(main) = with_ui(|u| u.main) else { return };
    let (w, h) = client_size(main);
    let placed = with_ui(|u| {
        let side = s(SIDE);
        u.labels.clear();
        u.page_rects = vec![rect(0, 0, 0, 0); u.pages.len()];
        let mut y = s(64);
        let mut section = None;
        for (i, page) in u.pages.iter().enumerate() {
            let tags = page.kind == Kind::Tags;
            if section != Some(tags) {
                if section.is_some() {
                    y += s(8);
                }
                u.labels.push((if tags { "模板标签" } else { "工具" }, rect(s(22), y, side - s(16), y + s(24))));
                y += s(24);
                section = Some(tags);
            }
            u.page_rects[i] = rect(s(10), y, side - s(10), y + s(ROW));
            y += s(ROW) + s(2);
        }
        // At the bottom of the sidebar: the addresses, 打开后台 and 打开网站.
        let top = (h - s(120)).max(y + s(10));
        u.service_top = top;
        // 米莉 sits on the line above the addresses, when the space under the pages is big enough for it.
        let size = s(96);
        u.millie_rect = if top - y >= size + s(24) { rect((side - size) / 2, top - s(14) - size, (side + size) / 2, top - s(14)) } else { rect(0, 0, 0, 0) };
        u.admin_row = rect(s(12), top + s(10), side - s(12), top + s(34));
        u.site_row = rect(s(12), top + s(36), side - s(12), top + s(60));
        let half = (side - s(32) - s(8)) / 2;
        u.admin_btn = rect(s(16), top + s(70), s(16) + half, top + s(104));
        u.site_btn = rect(side - s(16) - half, top + s(70), side - s(16), top + s(104));
        let box_w = s(300).min((w - side) / 2);
        u.search_box = rect(w - s(24) - box_w, s(19), w - s(24), s(57));
        u.clear_btn = rect(u.search_box.right - s(34), u.search_box.top + s(4), u.search_box.right - s(4), u.search_box.bottom - s(4));
        let (middle, edit_h) = ((u.search_box.top + u.search_box.bottom) / 2, s(22));
        let edit = rect(u.search_box.left + s(36), middle - edit_h / 2, u.clear_btn.left, middle + edit_h / 2);
        let detail_w = ((w - side) * 36 / 100).clamp(s(300), s(460));
        let detail = rect(w - s(24) - detail_w, s(HEAD) + s(4), w - s(24), h - s(STATUS) - s(16));
        let cards = rect(side + s(12), s(HEAD), detail.left - s(8), h - s(STATUS));
        [(u.search, edit), (u.cards, cards), (u.detail, detail)]
    });
    for (hwnd, r) in placed.into_iter().flatten() {
        unsafe { MoveWindow(hwnd, r.left, r.top, (r.right - r.left).max(0), (r.bottom - r.top).max(0), 1) };
    }
    unsafe { InvalidateRect(main, null(), 0) };
}

fn main_hit(u: &Ui, x: i32, y: i32) -> Option<Hot> {
    let places = [(u.admin_btn, Hot::Admin), (u.site_btn, Hot::Site), (u.admin_row, Hot::AdminUrl), (u.site_row, Hot::SiteUrl)];
    if let Some((_, hot)) = places.iter().find(|(r, _)| contains(r, x, y)) {
        return Some(*hot);
    }
    if !u.query.is_empty() && contains(&u.clear_btn, x, y) {
        return Some(Hot::Clear);
    }
    u.page_rects.iter().position(|r| contains(r, x, y)).map(Hot::Page)
}

fn click_main((x, y): (i32, i32)) {
    let Some((hit, in_search, search)) = with_ui(|u| (main_hit(u, x, y), contains(&u.search_box, x, y), u.search)) else { return };
    match hit {
        Some(Hot::Page(i)) => select_page(i),
        Some(Hot::Admin) => run(Action::OpenAdmin),
        Some(Hot::Site) => run(Action::OpenSite),
        Some(Hot::AdminUrl) => copy_url(App::admin_url, "后台"),
        Some(Hot::SiteUrl) => copy_url(App::site_url, "网站"),
        Some(Hot::Clear) => {
            set_text(search, "");
            unsafe { SetFocus(search) };
        }
        None if in_search => unsafe {
            SetFocus(search);
        },
        None => {}
    }
}

fn copy_url(url: fn(&App) -> String, name: &str) {
    let Some(url) = APP.with_borrow(|a| a.as_ref().map(url)) else { return };
    if url.is_empty() {
        return set_status(Tone::Bad, NO_SITE.into());
    }
    if copy(main_window(), &url) {
        set_status(Tone::Good, format!("已复制{name}地址 {url}"));
    } else {
        set_status(Tone::Bad, "没能复制：别的程序正占用剪贴板，再点一次试试。".into());
    }
}

/// The title and the line under it: the page's, or what the search found.
fn header(u: &Ui) -> (String, String) {
    if !u.query.is_empty() {
        let about = match u.results.len() {
            0 => format!("没有找到「{}」", u.query),
            n => format!("「{}」：找到 {n} 个标签", u.query),
        };
        return ("搜索".into(), about);
    }
    let page = &u.pages[u.page];
    (page.name.clone(), page.about.clone())
}

fn draw_main(u: &Ui, dc: HDC, w: i32, h: i32) {
    let one = DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS;
    let center = DT_CENTER | DT_VCENTER | DT_SINGLELINE;
    let side = s(SIDE);
    let (admin, site, port) = APP.with_borrow(|a| a.as_ref().map(|a| (a.admin_url(), a.site_url(), a.port))).unwrap_or_default();

    // The sidebar: the name, the pages, the addresses and two buttons.
    fill(dc, rect(0, 0, side, h), SIDE_BG);
    draw_millie(u, dc, brand_millie());
    text(dc, u.f.brand, TITLE, rect(s(58), s(14), side - s(12), s(36)), WHITE, one);
    text(dc, u.f.small, "模板标签 · 生成模板 · 调试", rect(s(58), s(36), side - s(10), s(54)), SIDE_MUTE, one);
    for (label, r) in &u.labels {
        text(dc, u.f.small_bold, label, *r, SIDE_MUTE, one);
    }
    for (i, r) in u.page_rects.iter().enumerate() {
        let page = &u.pages[i];
        let active = u.query.is_empty() && i == u.page;
        let hot = u.hot == Some(Hot::Page(i));
        if active {
            round(dc, *r, s(8), SIDE_ACTIVE, None);
            round(dc, rect(r.left, r.top + s(9), r.left + s(3), r.bottom - s(9)), s(1), GOLD, None);
        } else if hot {
            round(dc, *r, s(8), SIDE_HOVER, None);
        }
        glyph(dc, u.f.icon, page.icon, rect(r.left + s(10), r.top, r.left + s(36), r.bottom), if active { GOLD } else if hot { SIDE_TEXT } else { SIDE_MUTE });
        let count: usize = if page.kind == Kind::Tags { page.groups.iter().map(|g| g.items.len()).sum() } else { 0 };
        let count = if count > 0 { count.to_string() } else { String::new() };
        let count_w = if count.is_empty() { 0 } else { text_width(dc, u.f.small, &count) + s(12) };
        let ink = if active || hot { WHITE } else { SIDE_TEXT };
        text(dc, if active { u.f.bold } else { u.f.body }, &page.name, rect(r.left + s(44), r.top, r.right - s(10) - count_w, r.bottom), ink, one);
        text(dc, u.f.small, &count, rect(r.right - s(10) - count_w, r.top, r.right - s(12), r.bottom), if active { SIDE_TEXT } else { SIDE_MUTE }, DT_RIGHT | DT_VCENTER | DT_SINGLELINE);
    }
    if u.millie_rect.right > 0 {
        draw_millie(u, dc, u.millie_rect);
    }
    fill(dc, rect(s(16), u.service_top, side - s(16), u.service_top + 1), SIDE_LINE);
    for (i, (r, name, url)) in [(u.admin_row, "后台", &admin), (u.site_row, "网站", &site)].into_iter().enumerate() {
        let hot = u.hot == Some(if i == 0 { Hot::AdminUrl } else { Hot::SiteUrl });
        if hot {
            round(dc, r, s(6), SIDE_HOVER, None);
        }
        let middle = (r.top + r.bottom) / 2;
        let health = match u.health[i] {
            Some(true) => GOOD_DOT,
            Some(false) => BAD_DOT,
            None => SIDE_MUTE,
        };
        dot(dc, rect(r.left + s(8), middle - s(4), r.left + s(16), middle + s(4)), health);
        text(dc, u.f.small, name, rect(r.left + s(24), r.top, r.left + s(56), r.bottom), SIDE_TEXT, one);
        let shown = if url.is_empty() { "没有网站" } else { url.trim_start_matches("http://").trim_end_matches('/') };
        text(dc, u.f.small, shown, rect(r.left + s(56), r.top, r.right - s(6), r.bottom), if hot { WHITE } else { SIDE_MUTE }, one);
    }
    round(dc, u.admin_btn, s(8), if u.hot == Some(Hot::Admin) { GOLD_HOVER } else { GOLD }, None);
    text(dc, u.f.bold, "打开后台", u.admin_btn, NAVY_DEEP, center);
    round(dc, u.site_btn, s(8), if u.hot == Some(Hot::Site) { SIDE_ACTIVE } else { SIDE_BG }, Some((SIDE_LINE_STRONG, 1.0)));
    text(dc, u.f.bold, "打开网站", u.site_btn, WHITE, center);

    // The header: the title, the line under it, the search box (its edit control draws the text).
    let (title, about) = header(u);
    let right = u.search_box.left - s(20);
    text(dc, u.f.h1, &title, rect(side + s(28), s(12), right, s(44)), INK, one);
    text(dc, u.f.note, &about, rect(side + s(28), s(45), right, s(66)), MUTE, one);
    let b = u.search_box;
    round(dc, b, s(10), CARD, Some(if u.search_focus { (FOCUS, 1.5) } else { (LINE_STRONG, 1.0) }));
    glyph(dc, u.f.icon_small, 0xE721, rect(b.left + s(12), b.top, b.left + s(30), b.bottom), MUTE);
    if !u.query.is_empty() {
        glyph(dc, u.f.icon_small, 0xE711, u.clear_btn, if u.hot == Some(Hot::Clear) { INK } else { MUTE });
    }

    // The status bar: what happened last, the port.
    let bar = rect(side, h - s(STATUS), w, h);
    fill(dc, bar, CARD);
    fill(dc, rect(side, bar.top, w, bar.top + 1), LINE);
    let port = if admin.is_empty() { "没有网站".to_string() } else { format!("端口 {port}") };
    let info = format!("{CREDIT} · {port} · v{}", env!("CARGO_PKG_VERSION"));
    let info_w = text_width(dc, u.f.small, &info);
    text(dc, u.f.small, &info, inset(bar, 0, 0, s(20), 0), MUTE, DT_RIGHT | DT_VCENTER | DT_SINGLELINE);
    let (icon, ink) = match u.status.0 {
        Tone::Plain => (0, INK_SOFT),
        Tone::Good => (0xE73E, GOOD),
        Tone::Bad => (0xE783, BAD),
    };
    let mut x = side + s(20);
    if icon != 0 && !u.status.1.is_empty() {
        glyph(dc, u.f.icon_small, icon, rect(x, bar.top, x + s(14), bar.bottom), ink);
        x += s(20);
    }
    text(dc, u.f.note, &u.status.1, rect(x, bar.top, w - info_w - s(40), bar.bottom), ink, one);
}

// ---- The cards and the detail: two panes with the same mouse, wheel and scroll bar ----

extern "system" fn cards_proc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    pane_proc(hwnd, msg, wp, lp, true)
}

extern "system" fn detail_proc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    pane_proc(hwnd, msg, wp, lp, false)
}

fn pane_proc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM, cards: bool) -> LRESULT {
    let draw: fn(&Ui, HDC, i32, i32) = if cards { draw_cards } else { draw_detail };
    unsafe {
        match msg {
            WM_PAINT => paint(hwnd, draw),
            WM_PRINTCLIENT => render(hwnd, wp as HDC, draw),
            WM_ERASEBKGND => return 1,
            WM_SIZE if cards => relayout_cards(),
            WM_SIZE => relayout_detail(),
            WM_MOUSEMOVE => {
                let (x, y) = point(lp);
                if !drag_to(hwnd, y, cards) {
                    hover(hwnd, cards, x, y);
                }
            }
            WM_MOUSELEAVE => {
                with_ui(|u| {
                    let (hot, tracking, scroll) = pane(u, cards);
                    *hot = None;
                    *tracking = false;
                    scroll.hot = false;
                });
                InvalidateRect(hwnd, null(), 0);
            }
            WM_SETCURSOR
                if (lp & 0xFFFF) as u32 == HTCLIENT
                    && with_ui(|u| matches!(*pane(u, cards).0, Some(PaneHot::Card(_) | PaneHot::Button(_)))) == Some(true) =>
            {
                SetCursor(LoadCursorW(null_mut(), IDC_HAND));
                return 1;
            }
            WM_LBUTTONDOWN => {
                if cards {
                    SetFocus(hwnd);
                }
                let (x, y) = point(lp);
                match with_ui(|u| if cards { card_hit(u, x, y) } else { detail_hit(u, x, y) }).flatten() {
                    Some(PaneHot::Card(i)) => activate(i),
                    Some(PaneHot::Button(b)) => press(b),
                    Some(PaneHot::Bar) => grab(hwnd, y, cards),
                    None => {}
                }
            }
            WM_LBUTTONUP | WM_CAPTURECHANGED => {
                if with_ui(|u| pane(u, cards).2.drag.take().is_some()) == Some(true) && msg == WM_LBUTTONUP {
                    ReleaseCapture();
                }
                InvalidateRect(hwnd, null(), 0);
            }
            WM_MOUSEWHEEL => wheel(wp, lp),
            WM_KEYDOWN if cards && card_key(wp as u16) => {}
            WM_SETFOCUS | WM_KILLFOCUS if cards => {
                with_ui(|u| u.cards_focused = msg == WM_SETFOCUS);
                InvalidateRect(hwnd, null(), 0);
            }
            WM_DROPFILES => dropped(wp as HDROP),
            _ => return DefWindowProcW(hwnd, msg, wp, lp),
        }
    }
    0
}

/// The hover, the mouse tracking and the scrolling of the cards (true) or of the detail.
fn pane(u: &mut Ui, cards: bool) -> (&mut Option<PaneHot>, &mut bool, &mut Scroll) {
    if cards {
        (&mut u.card_hot, &mut u.cards_tracking, &mut u.cards_scroll)
    } else {
        (&mut u.detail_hot, &mut u.detail_tracking, &mut u.detail_scroll)
    }
}

fn hover(hwnd: HWND, cards: bool, x: i32, y: i32) {
    let (changed, track) = with_ui(|u| {
        let hit = if cards { card_hit(u, x, y) } else { detail_hit(u, x, y) };
        let (hot, tracking, scroll) = pane(u, cards);
        let bar = hit == Some(PaneHot::Bar);
        let changed = hit != *hot || bar != scroll.hot;
        *hot = hit;
        scroll.hot = bar;
        (changed, !std::mem::replace(tracking, true))
    })
    .unwrap_or((false, false));
    if track {
        track_leave(hwnd);
    }
    if changed {
        unsafe { InvalidateRect(hwnd, null(), 0) };
    }
}

impl Scroll {
    fn max(&self) -> i32 {
        (self.content - self.h).max(0)
    }

    /// Scrolls to pos, kept in range; whether it moved.
    fn set(&mut self, pos: i32) -> bool {
        let pos = pos.clamp(0, self.max());
        std::mem::replace(&mut self.pos, pos) != pos
    }

    fn resize(&mut self, w: i32, h: i32, content: i32) {
        (self.w, self.h, self.content) = (w, h, content);
        self.set(self.pos);
    }

    /// The track and the thumb at the right edge, when not everything shows.
    fn bar(&self) -> Option<(RECT, RECT)> {
        if self.max() == 0 {
            return None;
        }
        let track = rect(self.w - s(10), s(6), self.w - s(4), self.h - s(6));
        let room = track.bottom - track.top;
        let size = (room * self.h / self.content.max(1)).clamp(s(36).min(room), room);
        let top = track.top + (room - size) * self.pos / self.max();
        Some((track, rect(track.left, top, track.right, top + size)))
    }
}

fn scroll_to(cards: bool, pos: i32) {
    let Some((hwnd, moved)) = with_ui(|u| (if cards { u.cards } else { u.detail }, pane(u, cards).2.set(pos))) else { return };
    if moved {
        unsafe { InvalidateRect(hwnd, null(), 0) };
    }
}

/// The wheel scrolls the cards or the detail, whichever is under the mouse.
fn wheel(wp: WPARAM, lp: LPARAM) {
    let delta = ((wp >> 16) & 0xFFFF) as u16 as i16 as i32;
    let (x, y) = point(lp);
    let Some((cards, detail)) = with_ui(|u| (u.cards, u.detail)) else { return };
    let under = unsafe { WindowFromPoint(POINT { x, y }) };
    let which = if under == cards {
        true
    } else if under == detail {
        false
    } else {
        return;
    };
    let pos = with_ui(|u| pane(u, which).2.pos).unwrap_or(0);
    scroll_to(which, pos - delta * s(72) / WHEEL_DELTA as i32);
}

/// A press on the scroll bar: on the thumb it starts a drag, above or below it scrolls a page.
fn grab(hwnd: HWND, y: i32, cards: bool) {
    let target = with_ui(|u| {
        let scroll = pane(u, cards).2;
        let (_, thumb) = scroll.bar()?;
        if y < thumb.top {
            Some(Some(scroll.pos - scroll.h))
        } else if y >= thumb.bottom {
            Some(Some(scroll.pos + scroll.h))
        } else {
            scroll.drag = Some((y, scroll.pos));
            Some(None)
        }
    })
    .flatten();
    match target {
        Some(Some(pos)) => scroll_to(cards, pos),
        Some(None) => unsafe {
            SetCapture(hwnd);
        },
        None => {}
    }
}

/// While the thumb is dragged, the mouse at y moves the list; false when nothing is dragged.
fn drag_to(_hwnd: HWND, y: i32, cards: bool) -> bool {
    let target = with_ui(|u| {
        let scroll = pane(u, cards).2;
        let (y0, pos0) = scroll.drag?;
        let (track, thumb) = scroll.bar()?;
        let room = (track.bottom - track.top) - (thumb.bottom - thumb.top);
        Some(pos0 + (y - y0) * scroll.max() / room.max(1))
    })
    .flatten();
    match target {
        Some(pos) => {
            scroll_to(cards, pos);
            true
        }
        None => false,
    }
}

fn draw_bar(dc: HDC, scroll: &Scroll) {
    if let Some((_, thumb)) = scroll.bar() {
        round(dc, thumb, s(3), if scroll.hot || scroll.drag.is_some() { BAR_HOT } else { BAR }, None);
    }
}

// ---- The cards ----

/// Lays out what the cards show: the results of the search, the groups of the page, or 生成模板.
fn relayout_cards() {
    let Some(cards) = with_ui(|u| u.cards) else { return };
    let (w, h) = client_size(cards);
    with_ui(|u| {
        let dc = unsafe { GetDC(u.cards) };
        let (pad, gap) = (s(16), s(GAP));
        let inner = (w - 2 * pad).max(s(120));
        u.slots.clear();
        u.heads.clear();
        u.card_buttons.clear();
        (u.note, u.drop, u.result) = (None, None, None);
        let mut y = s(6);
        let page = &u.pages[u.page];
        let sections: Vec<(String, Vec<Pick>)> = if !u.query.is_empty() {
            let mut out: Vec<(String, Vec<Pick>)> = Vec::new();
            for &pick in &u.results {
                let (page, group) = (&u.pages[pick.page], &u.pages[pick.page].groups[pick.group].name);
                let title = if group.is_empty() { page.name.clone() } else { format!("{} › {group}", page.name) };
                match out.last_mut() {
                    Some((last, picks)) if *last == title => picks.push(pick),
                    _ => out.push((title, vec![pick])),
                }
            }
            out
        } else {
            let p = u.page;
            let groups = page.groups.iter().enumerate().filter(|(_, g)| !g.items.is_empty());
            groups.map(|(g, group)| (group.name.clone(), (0..group.items.len()).map(|item| Pick { page: p, group: g, item }).collect())).collect()
        };
        let note = match (u.query.is_empty(), u.results.is_empty()) {
            (false, true) => Some((format!("没有找到「{}」。换个词试试，例如 导航、分页、图片、表单。", u.query), MUTE)),
            (true, _) if !page.note.is_empty() => Some((page.note.clone(), if page.groups.is_empty() { MUTE } else { BAD })),
            _ => None,
        };
        if let Some((text, color)) = note {
            let height = text_height(dc, u.f.body, &text, inner - 2 * s(20)) + 2 * s(18);
            u.note = Some((text, color, rect(pad, y, pad + inner, y + height)));
            y += height + s(16);
        }
        if u.query.is_empty() && page.kind == Kind::Maker {
            y = lay_maker(u, dc, pad, inner, y);
        }
        let cols = ((inner + gap) / (s(CARD_W) + gap)).max(1) as usize;
        let card_w = (inner - gap * (cols as i32 - 1)) / cols as i32;
        for (title, picks) in sections {
            if !title.is_empty() {
                u.heads.push(GroupHead { text: title, count: picks.len(), rect: rect(pad, y, pad + inner, y + s(34)) });
                y += s(34);
            }
            for (i, pick) in picks.iter().enumerate() {
                let (row, col) = ((i / cols) as i32, i % cols);
                let left = pad + col as i32 * (card_w + gap);
                let right = if col == cols - 1 { pad + inner } else { left + card_w };
                let top = y + row * (s(CARD_H) + gap);
                u.slots.push(Slot { pick: *pick, rect: rect(left, top, right, top + s(CARD_H)) });
            }
            y += picks.len().div_ceil(cols) as i32 * (s(CARD_H) + gap) + s(10);
        }
        unsafe { ReleaseDC(u.cards, dc) };
        u.cards_scroll.resize(w, h, y + s(12));
        if u.focus.is_some_and(|f| f >= u.slots.len()) {
            u.focus = None;
        }
    });
    unsafe { InvalidateRect(cards, null(), 0) };
}

/// 生成模板: the place to drop the pages (with 选择文件夹…), and under it what came out of the last run.
fn lay_maker(u: &mut Ui, dc: HDC, pad: i32, inner: i32, y: i32) -> i32 {
    let hint_h = text_height(dc, u.f.note, MAKER_HINT, (inner - s(64)).min(s(560)));
    let height = if u.maker.running { s(186) } else { s(222) + hint_h };
    let drop = rect(pad, y, pad + inner, y + height);
    u.drop = Some(drop);
    if !u.maker.running {
        let (bw, middle) = (text_width(dc, u.f.bold, "选择文件夹…") + s(44), (drop.left + drop.right) / 2);
        u.card_buttons.push((Button::Folder, rect(middle - bw / 2, drop.bottom - s(62), middle + bw / 2, drop.bottom - s(26))));
    }
    let mut y = drop.bottom + s(16);
    if let Some(r) = &u.maker.result {
        let left = pad + s(76);
        let line_h = text_height(dc, u.f.body, &result_line(r), pad + inner - s(20) - left).max(s(20));
        let buttons = result_buttons(r);
        let height = s(96) + line_h + if buttons.is_empty() { 0 } else { s(52) };
        let card = rect(pad, y, pad + inner, y + height);
        u.result = Some(card);
        let mut x = left;
        for b in buttons {
            let bw = text_width(dc, u.f.bold, button_label(u, b)) + s(36);
            u.card_buttons.push((b, rect(x, card.bottom - s(56), x + bw, card.bottom - s(20))));
            x += bw + s(10);
        }
        y = card.bottom + s(16);
    }
    y
}

/// The title of a run of 生成模板, its icon, and the colours of the icon.
fn result_title(r: &MakeResult) -> (String, u16, u32, u32) {
    if r.ok {
        (format!("模板 {} 已生成", r.theme), 0xE73E, GOOD_TINT, GOOD)
    } else if !r.theme.is_empty() {
        (format!("模板 {} 写出来了，但试生成没有通过", r.theme), 0xE7BA, WARN_TINT, WARN)
    } else {
        ("没能生成模板".into(), 0xE783, BAD_TINT, BAD)
    }
}

fn result_line(r: &MakeResult) -> String {
    match (r.ok, r.error.is_empty()) {
        (true, _) => format!("{} 个栏目 · {} 条内容 · 和原网页 {}% 相似", r.columns, r.entries, r.likeness),
        (false, false) => r.error.clone(),
        (false, true) => "原因在右边的过程里。".into(),
    }
}

fn result_buttons(r: &MakeResult) -> Vec<Button> {
    let mut buttons = Vec::new();
    if r.ok {
        buttons.push(Button::Install);
    }
    if !r.out_dir.is_empty() && Path::new(&r.out_dir).is_dir() {
        buttons.push(Button::OpenOut);
    }
    if !r.report.is_empty() && Path::new(&r.report).is_file() {
        buttons.push(Button::Report);
    }
    buttons
}

fn button_label(u: &Ui, b: Button) -> &'static str {
    match b {
        Button::Folder => "选择文件夹…",
        Button::Install => "装进网站",
        Button::OpenOut => "打开文件夹",
        Button::Report => "转换报告",
        Button::CopyCode if u.copied => "已复制",
        Button::CopyCode => "复制",
        Button::CopyLog => "复制输出",
    }
}

fn card_hit(u: &Ui, x: i32, y: i32) -> Option<PaneHot> {
    if let Some((track, _)) = u.cards_scroll.bar() {
        if x >= track.left - s(6) {
            return Some(PaneHot::Bar);
        }
    }
    let y = y + u.cards_scroll.pos;
    if let Some((b, _)) = u.card_buttons.iter().find(|(_, r)| contains(r, x, y)) {
        return Some(PaneHot::Button(*b));
    }
    u.slots.iter().position(|slot| contains(&slot.rect, x, y)).map(PaneHot::Card)
}

fn draw_cards(u: &Ui, dc: HDC, w: i32, h: i32) {
    fill(dc, rect(0, 0, w, h), PAPER);
    let dy = -u.cards_scroll.pos;
    if let Some((note, color, r)) = &u.note {
        let r = down_by(*r, dy);
        round(dc, r, s(10), CARD, Some((LINE, 1.0)));
        text(dc, u.f.body, note, inset(r, s(20), s(18), s(20), s(18)), *color, DT_LEFT | DT_WORDBREAK);
    }
    if let Some(r) = u.drop {
        draw_drop(u, dc, down_by(r, dy));
    }
    if let (Some(r), Some(result)) = (u.result, &u.maker.result) {
        draw_result(u, dc, down_by(r, dy), result);
    }
    for (b, r) in &u.card_buttons {
        draw_button(u, dc, *b, down_by(*r, dy), u.card_hot == Some(PaneHot::Button(*b)));
    }
    for head in &u.heads {
        let r = down_by(head.rect, dy);
        if r.bottom < 0 || r.top > h {
            continue;
        }
        let r = inset(r, s(2), s(8), 0, s(4));
        let text_w = text_width(dc, u.f.bold, &head.text);
        text(dc, u.f.bold, &head.text, r, INK_SOFT, DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS);
        text(dc, u.f.small, &head.count.to_string(), inset(r, text_w + s(8), 0, 0, 0), MUTE, DT_LEFT | DT_VCENTER | DT_SINGLELINE);
    }
    for (i, slot) in u.slots.iter().enumerate() {
        let r = down_by(slot.rect, dy);
        if r.bottom >= 0 && r.top <= h {
            draw_card(u, dc, i, slot, r);
        }
    }
    draw_bar(dc, &u.cards_scroll);
}

/// A card: the name, under it the first line of the code (highlighted) or of the text; an icon for the tools.
fn draw_card(u: &Ui, dc: HDC, i: usize, slot: &Slot, r: RECT) {
    let item = item_at(u, slot.pick);
    let (selected, hot) = (u.selected == Some(slot.pick), u.card_hot == Some(PaneHot::Card(i)));
    if hot && !selected {
        shadow(dc, r, s(10));
    }
    let line = if selected { (GOLD, 1.5) } else if hot { (LINE_HOVER, 1.0) } else { (LINE, 1.0) };
    round(dc, r, s(10), if selected { SELECT_BG } else { CARD }, Some(line));
    if u.cards_focused && u.focus == Some(i) {
        shape(dc, inset(r, -s(3), -s(3), -s(3), -s(3)), s(13), None, Some((argb(FOCUS, 255), 2.0)), false);
    }
    let quit = item.action == Some(Action::Quit);
    let mut left = r.left + s(14);
    if item.icon != 0 {
        let middle = (r.top + r.bottom) / 2;
        let tile = rect(left, middle - s(18), left + s(36), middle + s(18));
        round(dc, tile, s(9), if quit { BAD_TINT } else { TINT }, None);
        glyph(dc, u.f.icon, item.icon, tile, if quit { BAD } else { NAVY });
        left = tile.right + s(12);
    }
    let right = r.right - s(14);
    let one = DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS;
    text(dc, u.f.bold, &item.name, rect(left, r.top + s(13), right, r.top + s(35)), if quit { BAD } else { INK }, one);
    let second = rect(left, r.top + s(37), right, r.top + s(55));
    if item.code.is_empty() {
        text(dc, u.f.small, item.text.lines().next().unwrap_or(""), second, MUTE, one);
    } else {
        let mut lines = item.code.lines().map(str::trim).filter(|l| !l.is_empty());
        // The line with a tag says more than the HTML around it (<ul>).
        let first = lines.clone().find(|l| l.contains(['{', '['])).or_else(|| lines.next()).unwrap_or("");
        let lay = lay_code(dc, first, right - left, &u.f.mini, Some(&LIGHT), true);
        let top = (second.top + second.bottom - u.f.mini.line) / 2;
        draw_lay(dc, &lay, &u.f.mini, left, top, i32::MIN, i32::MAX);
    }
}

fn draw_drop(u: &Ui, dc: HDC, r: RECT) {
    round(dc, r, s(14), CARD, None);
    shape(dc, r, s(14), None, Some((argb(if u.maker.running { FOCUS } else { LINE_HOVER }, 255), 1.5)), true);
    let middle = (r.left + r.right) / 2;
    let circle = rect(middle - s(32), r.top + s(26), middle + s(32), r.top + s(90));
    dot(dc, circle, TINT);
    glyph(dc, u.f.icon_big, if u.maker.running { 0xE895 } else { 0xE896 }, circle, NAVY);
    let title = if u.maker.running { "正在生成模板…" } else { "把网页或文件夹拖到这里" };
    text(dc, u.f.big, title, rect(r.left + s(16), r.top + s(106), r.right - s(16), r.top + s(134)), INK, DT_CENTER | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS);
    let hint_w = (r.right - r.left - s(64)).min(s(560));
    let hint = rect(middle - hint_w / 2, r.top + s(140), middle + hint_w / 2, r.bottom - s(20));
    if u.maker.running {
        let last = u.maker.log.lines().last().unwrap_or("");
        text(dc, u.f.note, last, rect(hint.left, hint.top, hint.right, hint.top + s(20)), MUTE, DT_CENTER | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS);
    } else {
        text(dc, u.f.note, MAKER_HINT, hint, MUTE, DT_CENTER | DT_WORDBREAK);
    }
}

fn draw_result(u: &Ui, dc: HDC, card: RECT, r: &MakeResult) {
    round(dc, card, s(12), CARD, Some((LINE, 1.0)));
    let (title, icon, tint, ink) = result_title(r);
    let circle = rect(card.left + s(20), card.top + s(20), card.left + s(60), card.top + s(60));
    dot(dc, circle, tint);
    glyph(dc, u.f.icon, icon, circle, ink);
    let (left, right) = (card.left + s(76), card.right - s(20));
    text(dc, u.f.big, &title, rect(left, card.top + s(20), right, card.top + s(46)), INK, DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS);
    let line = result_line(r);
    let line_h = text_height(dc, u.f.body, &line, right - left).max(s(20));
    text(dc, u.f.body, &line, rect(left, card.top + s(52), right, card.top + s(52) + line_h), if r.ok { INK_SOFT } else { ink }, DT_LEFT | DT_WORDBREAK);
    let path = if r.theme_dir.is_empty() { &r.out_dir } else { &r.theme_dir };
    let path_r = rect(left, card.top + s(56) + line_h, right, card.top + s(76) + line_h);
    text(dc, u.f.small, path, path_r, MUTE, DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_PATH_ELLIPSIS);
}

fn draw_button(u: &Ui, dc: HDC, b: Button, r: RECT, hot: bool) {
    let center = DT_CENTER | DT_VCENTER | DT_SINGLELINE;
    if b == Button::Install {
        round(dc, r, s(8), if hot { GOLD_HOVER } else { GOLD }, None);
        text(dc, u.f.bold, button_label(u, b), r, NAVY_DEEP, center);
    } else {
        round(dc, r, s(8), if hot { PAPER } else { CARD }, Some((if hot { LINE_HOVER } else { LINE_STRONG }, 1.0)));
        text(dc, u.f.bold, button_label(u, b), r, INK, center);
    }
}

/// The keys of the cards: arrows, Home and End choose, Enter and Space use, PageUp and PageDown scroll.
fn card_key(vk: u16) -> bool {
    match vk {
        VK_LEFT | VK_RIGHT | VK_UP | VK_DOWN | VK_HOME | VK_END => {
            let moved = with_ui(|u| {
                let rects: Vec<RECT> = u.slots.iter().map(|slot| slot.rect).collect();
                let to = step(&rects, u.focus, vk)?;
                u.focus = Some(to);
                Some(rects[to])
            });
            if let Some(r) = moved.flatten() {
                show_card(r);
            }
        }
        VK_RETURN | VK_SPACE => {
            if let Some(i) = with_ui(|u| u.focus).flatten() {
                activate(i);
            }
        }
        VK_PRIOR | VK_NEXT => {
            let (pos, page) = with_ui(|u| (u.cards_scroll.pos, u.cards_scroll.h)).unwrap_or_default();
            scroll_to(true, if vk == VK_PRIOR { pos - page } else { pos + page });
        }
        _ => return false,
    }
    true
}

/// The card the key `vk` moves to from card `from`: left and right go along the list, up and down to the nearest
/// card of the row above or below, Home and End to the first and the last.
fn step(cards: &[RECT], from: Option<usize>, vk: u16) -> Option<usize> {
    let n = cards.len();
    if n == 0 {
        return None;
    }
    let Some(from) = from.filter(|f| *f < n) else { return Some(0) };
    Some(match vk {
        VK_LEFT => from.saturating_sub(1),
        VK_RIGHT => (from + 1).min(n - 1),
        VK_HOME => 0,
        VK_END => n - 1,
        VK_UP | VK_DOWN => {
            let here = cards[from];
            let tops = cards.iter().map(|r| r.top).filter(|t| if vk == VK_DOWN { *t > here.top } else { *t < here.top });
            let Some(top) = (if vk == VK_DOWN { tops.min() } else { tops.max() }) else { return Some(from) };
            let center = |r: &RECT| (r.left + r.right) / 2;
            (0..n).filter(|i| cards[*i].top == top).min_by_key(|i| (center(&cards[*i]) - center(&here)).abs()).unwrap_or(from)
        }
        _ => from,
    })
}

/// Scrolls the cards so that r (a card, in the coordinates of the whole list) shows.
fn show_card(r: RECT) {
    let target = with_ui(|u| {
        let (pos, page) = (u.cards_scroll.pos, u.cards_scroll.h);
        if r.top - s(12) < pos {
            r.top - s(12)
        } else if r.bottom + s(12) > pos + page {
            r.bottom + s(12) - page
        } else {
            pos
        }
    });
    if let Some(pos) = target {
        scroll_to(true, pos);
    }
    if let Some(cards) = with_ui(|u| u.cards) {
        unsafe { InvalidateRect(cards, null(), 0) };
    }
}

/// A click on card i: a tag is copied, an action runs, and the detail shows it.
fn activate(i: usize) {
    let picked = with_ui(|u| {
        let pick = u.slots.get(i)?.pick;
        u.selected = Some(pick);
        u.focus = Some(i);
        u.copied = false;
        u.detail_scroll.pos = 0;
        Some(item_at(u, pick).clone())
    });
    let Some(item) = picked.flatten() else { return };
    match item.action {
        Some(action) => run(action),
        None if !item.code.is_empty() => copy_code(&item.name, &item.code),
        None => {}
    }
    relayout_detail();
    if let Some(cards) = with_ui(|u| u.cards) {
        unsafe { InvalidateRect(cards, null(), 0) };
    }
}

fn copy_code(name: &str, code: &str) {
    if copy(main_window(), code) {
        with_ui(|u| u.copied = true);
        set_status(Tone::Good, format!("已复制「{name}」，粘贴到模板里就行。"));
    } else {
        set_status(Tone::Bad, "没能复制：别的程序正占用剪贴板，再点一次试试。".into());
    }
}

fn press(b: Button) {
    match b {
        Button::Folder => pick_folder(),
        Button::Install => install_theme(),
        Button::OpenOut | Button::Report => {
            if let Some(r) = with_ui(|u| u.maker.result.clone()).flatten() {
                shell_open(if b == Button::OpenOut { &r.out_dir } else { &r.report }, None);
            }
        }
        Button::CopyCode => {
            let picked = with_ui(|u| u.selected.map(|p| (item_at(u, p).name.clone(), item_at(u, p).code.clone())));
            if let Some((name, code)) = picked.flatten() {
                copy_code(&name, &code);
            }
        }
        Button::CopyLog => {
            let log = with_ui(|u| {
                u.blocks.iter().find_map(|p| match &p.block {
                    Block::Log(text) => Some(text.clone()),
                    _ => None,
                })
            });
            match log.flatten() {
                Some(text) if copy(main_window(), &text) => set_status(Tone::Good, "已复制输出。".into()),
                Some(_) => set_status(Tone::Bad, "没能复制：别的程序正占用剪贴板，再点一次试试。".into()),
                None => {}
            }
        }
    }
    if let Some(detail) = with_ui(|u| u.detail) {
        unsafe { InvalidateRect(detail, null(), 0) };
    }
}

// ---- The detail ----

/// What the detail shows: the chosen card, else what the page or the search is about; 生成模板 its run.
fn detail_blocks(u: &Ui) -> Vec<Block> {
    let page = &u.pages[u.page];
    if u.query.is_empty() && page.kind == Kind::Maker {
        return maker_blocks(&u.maker);
    }
    if let Some(pick) = u.selected {
        let (in_page, group, item) = (&u.pages[pick.page], &u.pages[pick.page].groups[pick.group], item_at(u, pick));
        let crumb = if group.name.is_empty() { in_page.name.clone() } else { format!("{} › {}", in_page.name, group.name) };
        let mut out = vec![Block::Crumb(crumb), Block::Title(item.name.clone())];
        out.extend(item.picture.map(Block::Picture));
        if !item.code.is_empty() {
            out.push(Block::Code(item.code.clone()));
            out.push(Block::Heading("用法".into(), String::new(), 0));
        }
        out.push(Block::Text(item.text.clone()));
        if let Some(job) = u.job.as_ref().filter(|j| j.name == item.name) {
            out.extend(job_blocks(job));
        }
        return out;
    }
    if !u.query.is_empty() {
        let found = match u.results.len() {
            0 => "没有找到。搜索查的是标签的名称、代码和说明，换个词试试。".to_string(),
            n => format!("找到 {n} 个标签，按页面和分组排在左边。点一个卡片，代码马上复制到剪贴板。"),
        };
        return vec![Block::Crumb("搜索".into()), Block::Title(format!("「{}」", u.query)), Block::Text(found)];
    }
    match page.kind {
        Kind::Debug => match &u.job {
            Some(job) => {
                let mut out = vec![Block::Crumb("调试 › 上一次".into()), Block::Title(job.name.into())];
                out.extend(job_blocks(job));
                out
            }
            None => vec![Block::Crumb("工具".into()), Block::Title(page.name.clone()), Block::Text(DEBUG_INTRO.into())],
        },
        Kind::About => vec![
            Block::Crumb("工具".into()),
            Block::Title(page.name.clone()),
            Block::Picture(Pic::Millie),
            Block::Text(format!("点一个卡片看说明。有问题或建议，点「微信联系作者」；喜欢 MILICMS，可以点「打赏」给米莉买狗粮。\n\nMILICMS 调试器 {}", env!("CARGO_PKG_VERSION"))),
        ],
        _ => vec![
            Block::Crumb("模板标签".into()),
            Block::Title(page.name.clone()),
            Block::Text(page.about.clone()),
            Block::Heading("怎么用".into(), String::new(), 0),
            Block::Text(TAGS_HELP.into()),
        ],
    }
}

fn job_blocks(job: &Job) -> Vec<Block> {
    let (state, color) = match (job.running, job.tone) {
        (true, _) => ("正在运行…", MUTE),
        (_, Tone::Good) => ("完成", GOOD),
        (_, Tone::Bad) => ("没有成功", BAD),
        (_, Tone::Plain) => ("", MUTE),
    };
    let log = if job.log.is_empty() { "…".to_string() } else { job.log.clone() };
    let mut out = vec![Block::Heading("输出".into(), state.into(), color), Block::Log(log)];
    if !job.running && !job.log.is_empty() {
        out.push(Block::Buttons(vec![Button::CopyLog]));
    }
    out
}

fn maker_blocks(m: &Maker) -> Vec<Block> {
    if m.log.is_empty() {
        return vec![
            Block::Crumb("工具".into()),
            Block::Title("生成模板".into()),
            Block::Text(MAKER_ABOUT.into()),
            Block::Heading("生成以后".into(), String::new(), 0),
            Block::Text(MAKER_NEXT.into()),
        ];
    }
    let ok = m.result.as_ref().is_some_and(|r| r.ok);
    let (title, state, color) = match &m.result {
        _ if m.running => ("正在生成模板…".to_string(), "正在运行…", MUTE),
        Some(r) if r.ok => (format!("模板 {} 已生成", r.theme), "完成", GOOD),
        _ => ("没有生成成功".to_string(), "没有成功", BAD),
    };
    let mut out = vec![Block::Crumb("生成模板".into()), Block::Title(title), Block::Heading("过程".into(), state.into(), color), Block::Log(m.log.clone())];
    if !m.running {
        out.push(Block::Buttons(vec![Button::CopyLog]));
    }
    if ok {
        out.push(Block::Heading("接下来".into(), String::new(), 0));
        out.push(Block::Text(MAKER_NEXT.into()));
    }
    out
}

fn relayout_detail() {
    let Some(detail) = with_ui(|u| u.detail) else { return };
    let (w, h) = client_size(detail);
    with_ui(|u| {
        let blocks = detail_blocks(u);
        let dc = unsafe { GetDC(u.detail) };
        let (placed, height) = place(u, dc, blocks, w);
        unsafe { ReleaseDC(u.detail, dc) };
        // Output that grows keeps its end in sight, unless the user scrolled up.
        let running = u.maker.running || u.job.as_ref().is_some_and(|j| j.running);
        let follow = running && u.detail_scroll.pos >= u.detail_scroll.max() - s(8);
        u.blocks = placed;
        u.detail_scroll.resize(w, h, height);
        if follow {
            let end = u.detail_scroll.max();
            u.detail_scroll.set(end);
        }
    });
    unsafe { InvalidateRect(detail, null(), 0) };
}

/// Measures the blocks for the width of the detail: where each is, the layout of the codes, the buttons.
fn place(u: &Ui, dc: HDC, blocks: Vec<Block>, w: i32) -> (Vec<Placed>, i32) {
    let pad = s(24);
    let inner = (w - 2 * pad).max(s(80));
    let mut y = s(22);
    let mut out = Vec::new();
    for block in blocks {
        let mut lay = Lay::default();
        let mut buttons = Vec::new();
        let (height, after) = match &block {
            Block::Crumb(_) => (s(18), s(4)),
            Block::Title(t) => (text_height(dc, u.f.h2, t, inner), s(16)),
            Block::Heading(..) => (s(22), s(6)),
            Block::Text(t) => (text_height(dc, u.f.body, t, inner), s(18)),
            Block::Code(code) => {
                lay = lay_code(dc, code, inner - 2 * s(16), &u.f.code, Some(&DARK), false);
                let bw = text_width(dc, u.f.small, "已复制") + s(40);
                buttons.push((Button::CopyCode, rect(pad + inner - s(8) - bw, y + s(6), pad + inner - s(8), y + s(32))));
                (s(38) + s(14) + lay.height + s(16), s(20))
            }
            Block::Log(t) => {
                lay = lay_code(dc, t, inner - 2 * s(16), &u.f.code, None, false);
                (s(14) + lay.height + s(14), s(12))
            }
            Block::Buttons(list) => {
                let mut x = pad;
                for b in list {
                    let bw = text_width(dc, u.f.bold, button_label(u, *b)) + s(36);
                    buttons.push((*b, rect(x, y, x + bw, y + s(34))));
                    x += bw + s(10);
                }
                (s(34), s(18))
            }
            Block::Picture(pic) => (picture_size(u, *pic, inner).1, s(18)),
        };
        let width = if let Block::Picture(pic) = &block { picture_size(u, *pic, inner).0 } else { inner };
        out.push(Placed { block, rect: rect(pad, y, pad + width, y + height), lay, buttons });
        y += height + after;
    }
    (out, y + s(6))
}

fn detail_hit(u: &Ui, x: i32, y: i32) -> Option<PaneHot> {
    if let Some((track, _)) = u.detail_scroll.bar() {
        if x >= track.left - s(6) {
            return Some(PaneHot::Bar);
        }
    }
    let y = y + u.detail_scroll.pos;
    u.blocks.iter().flat_map(|p| &p.buttons).find(|(_, r)| contains(r, x, y)).map(|(b, _)| PaneHot::Button(*b))
}

fn draw_detail(u: &Ui, dc: HDC, w: i32, h: i32) {
    fill(dc, rect(0, 0, w, h), PAPER);
    round(dc, rect(0, 0, w, h), s(12), CARD, Some((LINE, 1.0)));
    let saved = unsafe { SaveDC(dc) };
    unsafe { IntersectClipRect(dc, 1, s(3), w - 1, h - s(3)) };
    let dy = -u.detail_scroll.pos;
    let one = DT_LEFT | DT_VCENTER | DT_SINGLELINE | DT_END_ELLIPSIS;
    for p in &u.blocks {
        let r = down_by(p.rect, dy);
        if r.bottom < 0 || r.top > h {
            continue;
        }
        match &p.block {
            Block::Crumb(t) => text(dc, u.f.small, t, r, MUTE, one),
            Block::Title(t) => text(dc, u.f.h2, t, r, INK, DT_LEFT | DT_WORDBREAK),
            Block::Heading(t, state, color) => {
                text(dc, u.f.bold, t, r, INK, one);
                let after = text_width(dc, u.f.bold, t) + s(10);
                text(dc, u.f.small, state, inset(r, after, 0, 0, 0), *color, one);
            }
            Block::Text(t) => text(dc, u.f.body, t, r, INK_SOFT, DT_LEFT | DT_WORDBREAK),
            Block::Code(_) => {
                round(dc, r, s(10), CODE_BG, None);
                text(dc, u.f.small, "代码", rect(r.left + s(16), r.top, r.right, r.top + s(38)), CODE_MUTE, one);
                fill(dc, rect(r.left, r.top + s(38), r.right, r.top + s(39)), CODE_LINE);
                for (b, button) in &p.buttons {
                    draw_copy(u, dc, down_by(*button, dy), u.detail_hot == Some(PaneHot::Button(*b)));
                }
                draw_lay(dc, &p.lay, &u.f.code, r.left + s(16), r.top + s(52), 0, h);
            }
            Block::Log(_) => {
                round(dc, r, s(10), CODE_BG, None);
                draw_lay(dc, &p.lay, &u.f.code, r.left + s(16), r.top + s(14), 0, h);
            }
            Block::Buttons(_) => {
                for (b, button) in &p.buttons {
                    draw_button(u, dc, *b, down_by(*button, dy), u.detail_hot == Some(PaneHot::Button(*b)));
                }
            }
            Block::Picture(Pic::Millie) => draw_millie(u, dc, r),
            Block::Picture(Pic::Donate) => draw_picture(dc, u.donate, r, (0, 0, u.donate.w, u.donate.h)),
            Block::Picture(Pic::Wechat) => draw_picture(dc, u.wechat, r, (0, 0, u.wechat.w, u.wechat.h)),
        }
    }
    unsafe { RestoreDC(dc, saved) };
    draw_bar(dc, &u.detail_scroll);
}

/// The width and height of a picture in the detail, at most `inner` wide: 米莉 small, the two codes big enough for a
/// phone to scan off the screen.
fn picture_size(u: &Ui, pic: Pic, inner: i32) -> (i32, i32) {
    match pic {
        Pic::Millie => (s(120).min(inner), s(120).min(inner)),
        Pic::Donate | Pic::Wechat => {
            let p = if pic == Pic::Donate { u.donate } else { u.wechat };
            let w = s(240).min(inner);
            (w, w * p.h / p.w.max(1))
        }
    }
}

/// 复制 in the bar of a code; 已复制 once it is.
fn draw_copy(u: &Ui, dc: HDC, r: RECT, hot: bool) {
    round(dc, r, s(6), if hot { CODE_HOVER } else { CODE_BAR }, None);
    let (icon, ink) = if u.copied { (0xE73E, GOOD_DOT) } else { (0xE8C8, DARK[0]) };
    let label = button_label(u, Button::CopyCode);
    let width = s(18) + text_width(dc, u.f.small, label);
    let x = (r.left + r.right - width) / 2;
    glyph(dc, u.f.icon_small, icon, rect(x, r.top, x + s(12), r.bottom), ink);
    text(dc, u.f.small, label, rect(x + s(18), r.top, r.right, r.bottom), ink, DT_LEFT | DT_VCENTER | DT_SINGLELINE);
}

// ---- Codes: what each character is, and the characters laid out ----

/// What each character of a code is (Tok): a tag runs from { to its }, with the braces inside it; a value of a list
/// item from [name to ]; HTML from < to >; a note from {# to #}. A tag inside HTML is still a tag.
fn tokens(code: &str) -> Vec<Tok> {
    let c: Vec<char> = code.chars().collect();
    let mut out = Vec::with_capacity(c.len());
    let (mut braces, mut item, mut html, mut note) = (0usize, false, false, false);
    let mut i = 0;
    while i < c.len() {
        let next = c.get(i + 1).copied().unwrap_or(' ');
        let tok = match c[i] {
            _ if note => {
                if c[i] == '#' && next == '}' {
                    note = false;
                    out.push(Tok::Note);
                    i += 1;
                }
                Tok::Note
            }
            '{' if next == '#' && braces == 0 => {
                note = true;
                Tok::Note
            }
            '{' => {
                braces += 1;
                Tok::Tag
            }
            '}' if braces > 0 => {
                braces -= 1;
                Tok::Tag
            }
            _ if braces > 0 => Tok::Tag,
            ']' if item => {
                item = false;
                Tok::Item
            }
            _ if item => Tok::Item,
            '[' if is_item(&c[i + 1..]) => {
                item = true;
                Tok::Item
            }
            '>' if html => {
                html = false;
                Tok::Html
            }
            _ if html => Tok::Html,
            '<' if next.is_ascii_alphabetic() || next == '/' || next == '!' => {
                html = true;
                Tok::Html
            }
            _ => Tok::Text,
        };
        out.push(tok);
        i += 1;
    }
    out
}

/// `[title]`, `[title len=20]`, `[title|upper]`, `[list:title]`: a word that starts with a letter after the [, then one
/// of these characters.
fn is_item(rest: &[char]) -> bool {
    let word = rest.iter().take_while(|c| c.is_ascii_alphanumeric() || **c == '_').count();
    rest.first().is_some_and(|c| c.is_ascii_alphabetic()) && matches!(rest.get(word), Some(']' | ' ' | '|' | ':'))
}

impl Lay {
    fn put(&mut self, x: i32, y: i32, font: HFONT, color: u32, ch: char, w: i32) {
        let mut buf = [0u16; 2];
        let units = ch.encode_utf16(&mut buf);
        match self.runs.last_mut() {
            Some(run) if run.y == y && run.font == font && run.color == color && run.end == x => {
                run.text.extend_from_slice(units);
                run.end += w;
            }
            _ => self.runs.push(Run { x, y, end: x + w, font, color, text: units.to_vec() }),
        }
    }
}

/// Lays a code out in lines of `width`, coloured by `palette` (none: all in the text colour of DARK), wrapped as
/// wrap_points says. `one_line`: only the first line, ending with … when it does not fit.
fn lay_code(dc: HDC, code: &str, width: i32, mono: &Mono, palette: Option<&[u32; 5]>, one_line: bool) -> Lay {
    let chars: Vec<char> = code.chars().map(|c| if c == '\t' { ' ' } else { c }).collect();
    let toks = if palette.is_some() { tokens(code) } else { vec![Tok::Text; chars.len()] };
    let colors = palette.unwrap_or(&DARK);
    let width = width.max(s(40));
    let widths: Vec<i32> = chars.iter().map(|&c| if c == '\r' || c == '\n' { 0 } else { char_width(dc, mono.font(c), c) }).collect();
    let mut limit = width;
    if one_line {
        let total: i32 = chars.iter().zip(&widths).take_while(|(c, _)| **c != '\n').map(|(_, w)| w).sum();
        if total > width {
            limit = width - char_width(dc, mono.latin, '…');
        }
    }
    let wraps = if one_line { vec![false; chars.len()] } else { wrap_points(&chars, &widths, width) };
    let mut lay = Lay::default();
    let (mut x, mut y) = (0, 0);
    for (i, &ch) in chars.iter().enumerate() {
        match ch {
            '\r' => continue,
            '\n' if one_line => break,
            '\n' => {
                (x, y) = (0, y + mono.line);
                continue;
            }
            _ => {}
        }
        if one_line && x > 0 && x + widths[i] > limit {
            lay.put(x, y, mono.latin, colors[0], '…', 0);
            break;
        }
        if wraps[i] {
            (x, y) = (0, y + mono.line);
        }
        lay.put(x, y, mono.font(ch), colors[toks[i] as usize], ch, widths[i]);
        x += widths[i];
    }
    lay.height = y + mono.line;
    lay
}

/// Where a code wraps to fit `width`: true before each character that starts a new line. A line breaks after its
/// last space, before its last < or Chinese character; a word longer than the line breaks where it must.
fn wrap_points(chars: &[char], widths: &[i32], width: i32) -> Vec<bool> {
    let mut wraps = vec![false; chars.len()];
    let (mut x, mut start, mut brk) = (0, 0, None::<usize>);
    for (i, &c) in chars.iter().enumerate() {
        if c == '\n' {
            (x, start, brk) = (0, i + 1, None);
            continue;
        }
        let wide = c as u32 >= 0x2E80;
        if (c == '<' || wide) && i > start {
            brk = Some(i);
        }
        if x > 0 && x + widths[i] > width {
            let at = brk.filter(|b| *b > start).unwrap_or(i);
            wraps[at] = true;
            x = widths[at..i].iter().sum();
            (start, brk) = (at, None);
        }
        x += widths[i];
        if c == ' ' || wide {
            brk = Some(i + 1);
        }
    }
    wraps
}

fn char_width(dc: HDC, font: HFONT, ch: char) -> i32 {
    WIDTHS.with_borrow_mut(|cache| {
        *cache.entry((font as isize, ch)).or_insert_with(|| {
            let mut buf = [0u16; 2];
            extent(dc, font, ch.encode_utf16(&mut buf))
        })
    })
}

/// Draws a laid-out code with its top left at x, y; only its lines between top and bottom.
fn draw_lay(dc: HDC, lay: &Lay, mono: &Mono, x: i32, y: i32, top: i32, bottom: i32) {
    unsafe {
        let align = SetTextAlign(dc, TA_BASELINE);
        for run in &lay.runs {
            let line = y.saturating_add(run.y);
            if line.saturating_add(mono.line) < top || line > bottom {
                continue;
            }
            let old = SelectObject(dc, run.font);
            SetTextColor(dc, run.color);
            TextOutW(dc, x + run.x, line + mono.ascent, run.text.as_ptr(), run.text.len() as i32);
            SelectObject(dc, old);
        }
        SetTextAlign(dc, align);
    }
}

// ---- 调试 ----

fn run(action: Action) {
    let Some((root, port, lan, admin_dir)) = APP.with_borrow(|a| a.as_ref().map(|a| (a.root.clone(), a.port, a.lan, a.admin_now()))) else {
        return;
    };
    // Without a site only these work: the rest is the 调试 of a site.
    if admin_dir.is_empty() && !matches!(action, Action::Website | Action::Notepad | Action::Autostart | Action::Quit | Action::Reload) {
        return set_status(Tone::Bad, NO_SITE.into());
    }
    match action {
        Action::OpenAdmin => {
            open(App::admin_url);
            set_status(Tone::Good, "已在浏览器里打开后台。".into());
        }
        Action::OpenSite => {
            open(App::site_url);
            set_status(Tone::Good, "已在浏览器里打开网站。".into());
        }
        Action::Manual => {
            open(|a| format!("{}?r=help", a.admin_url()));
            set_status(Tone::Good, "已在浏览器里打开开发手册。".into());
        }
        Action::Website => {
            shell_open(WEBSITE, None);
            set_status(Tone::Good, "已在浏览器里打开 www.mili.cc。".into());
        }
        Action::CheckServers => {
            start_job("检查服务", "后台、网站预览、访客统计和表单留言都能打开。", move |_| check_servers(port, &admin_dir, lan));
        }
        Action::Restart => {
            if !idle() {
                return;
            }
            let started = APP.with_borrow_mut(|a| {
                a.as_mut().map(|app| {
                    app.stop();
                    app.start()
                })
            });
            let (ok, text) = match started {
                Some(Ok(())) => {
                    log("重启了网站和后台的服务");
                    (true, "网站和后台的服务已经重新启动。".to_string())
                }
                Some(Err(e)) => {
                    log(&format!("重启失败：{}", e.lines().next().unwrap_or_default()));
                    (false, e)
                }
                None => return,
            };
            with_ui(|u| {
                u.health = [Some(ok); 2];
                u.job = Some(Job { name: "重启服务", log: text, tone: if ok { Tone::Good } else { Tone::Bad }, running: false });
            });
            if ok {
                set_status(Tone::Good, "网站和后台的服务已经重新启动。".into());
            } else {
                set_status(Tone::Bad, "服务没能重新启动，原因在右边；可以「修改端口…」换一个端口再试。".into());
            }
        }
        Action::Ports => change_port(),
        Action::Lan => toggle_lan(),
        Action::Build => php_job("生成全站", "网站已经重新生成，数据库也备份了一份。可以「打开网站」看效果。", &["mili/build.php"]),
        Action::CheckTheme => php_job("检查模板", "模板没有问题，网站可以生成。", &["mili/debugger.php", "check"]),
        Action::Folder => {
            shell_open(&root, None);
            set_status(Tone::Good, "已打开网站文件夹。".into());
        }
        Action::Logs => {
            if !idle() {
                return;
            }
            let text = logs_text(&root);
            with_ui(|u| u.job = Some(Job { name: "查看日志", log: text, tone: Tone::Plain, running: false }));
            set_status(Tone::Plain, "日志的最后几十行在右边；完整的在 mili\\data\\logs 里。".into());
        }
        Action::Notepad => notepad_log(),
        Action::Autostart => toggle_autostart(),
        Action::Quit => quit(),
        Action::Reload => {
            load_catalog();
            set_status(Tone::Plain, "正在重新读取标签…".into());
        }
    }
}

/// False, and the status bar says why, while a job runs.
fn idle() -> bool {
    match with_ui(|u| u.busy).flatten() {
        Some(other) => {
            set_status(Tone::Bad, format!("正在{other}，等它完成再试。"));
            false
        }
        None => true,
    }
}

/// Marks `name` as running, unless another job runs: then the other's name.
fn claim(name: &'static str) -> Option<&'static str> {
    with_ui(|u| match u.busy {
        Some(other) => Some(other),
        None => {
            u.busy = Some(name);
            None
        }
    })
    .flatten()
}

fn php_job(name: &'static str, good: &'static str, args: &'static [&'static str]) {
    let Some((cmd, job)) = APP.with_borrow(|a| a.as_ref().map(|a| (a.php(args), a.job as isize))) else { return };
    start_job(name, good, move |say| run_php(cmd, job, |line| say(line.to_string())));
}

/// Runs `work` in the background, one job at a time; it hands each line of output to `say` as it comes, and returns
/// whether it worked and what else it has to say. The detail shows the output.
fn start_job(name: &'static str, good: &'static str, work: impl FnOnce(&dyn Fn(String)) -> (bool, String) + Send + 'static) {
    if let Some(other) = claim(name) {
        return set_status(Tone::Bad, format!("正在{other}，等它完成再试。"));
    }
    with_ui(|u| {
        u.job = Some(Job { name, log: String::new(), tone: Tone::Plain, running: true });
        u.detail_scroll.pos = 0;
    });
    set_status(Tone::Plain, format!("正在{name}…"));
    relayout_detail();
    std::thread::spawn(move || {
        let (ok, out) = work(&|line| post(Done::Line(false, line)));
        post(Done::Job(name, good, ok, out));
    });
}

/// Runs the bundled PHP in the job of the servers (it ends with this program), handing each line it prints to
/// `line` as it comes: whether it worked, and what it wrote to stderr. One still running after 10 minutes is killed,
/// or a hung job would hold up every other one until 关闭程序.
fn run_php(mut cmd: Command, job: isize, mut line: impl FnMut(&str)) -> (bool, String) {
    let mut child = match cmd.stdout(Stdio::piped()).stderr(Stdio::piped()).spawn() {
        Ok(child) => child,
        Err(e) => return (false, format!("无法运行 PHP：{e}")),
    };
    unsafe { AssignProcessToJobObject(job as HANDLE, child.as_raw_handle()) };
    let (done, wait) = mpsc::channel::<()>();
    let process = child.as_raw_handle() as isize;
    // Joined before `child` closes the handle, so it never kills through a reused one.
    let timer = std::thread::spawn(move || {
        let late = matches!(wait.recv_timeout(Duration::from_secs(600)), Err(mpsc::RecvTimeoutError::Timeout));
        if late {
            unsafe { TerminateProcess(process as HANDLE, 1) };
        }
        late
    });
    let mut stderr = child.stderr.take().unwrap();
    let errors = std::thread::spawn(move || {
        let mut bytes = Vec::new();
        let _ = stderr.read_to_end(&mut bytes);
        String::from_utf8_lossy(&bytes).into_owned()
    });
    for piece in BufReader::new(child.stdout.take().unwrap()).split(b'\n') {
        let Ok(piece) = piece else { break };
        line(String::from_utf8_lossy(&piece).trim_end_matches('\r'));
    }
    let ok = child.wait().is_ok_and(|status| status.success());
    drop(done);
    let mut errors = errors.join().unwrap_or_default();
    if timer.join().unwrap_or(false) {
        errors += "\nPHP 运行了 10 分钟还没完成，已经停掉。";
    }
    (ok, errors)
}

fn join(out: &str, err: &str) -> String {
    [out.trim_end(), err.trim_end()].into_iter().filter(|t| !t.is_empty()).collect::<Vec<_>>().join("\n")
}

/// WM_DONE: what the background work sent.
fn finish() {
    let done = std::mem::take(&mut *DONE.lock().unwrap());
    let (mut cards, mut detail) = (false, false);
    for result in done {
        match result {
            Done::Catalog(output) => apply_catalog(output),
            Done::Line(make, line) => {
                with_ui(|u| {
                    let log = if make {
                        &mut u.maker.log
                    } else {
                        match u.job.as_mut().filter(|j| j.running) {
                            Some(job) => &mut job.log,
                            None => return,
                        }
                    };
                    if !log.is_empty() {
                        log.push('\n');
                    }
                    log.push_str(&line);
                });
                (cards, detail) = (cards || make, true);
            }
            Done::Job(name, good, ok, out) => {
                with_ui(|u| {
                    u.busy = None;
                    if let Some(job) = u.job.as_mut().filter(|j| j.name == name) {
                        if !out.trim().is_empty() {
                            if !job.log.is_empty() {
                                job.log.push('\n');
                            }
                            job.log.push_str(out.trim_end());
                        }
                        if job.log.is_empty() {
                            job.log = if ok { good.into() } else { format!("{name}没有成功，也没有输出。到「查看日志」里看看。") };
                        }
                        job.tone = if ok { Tone::Good } else { Tone::Bad };
                        job.running = false;
                        if name == "检查服务" {
                            u.health = [Some(job.log.contains("正常  后台")), Some(job.log.contains("正常  网站预览"))];
                        }
                    }
                });
                set_status(if ok { Tone::Good } else { Tone::Bad }, if ok { good.to_string() } else { format!("{name}没有成功，原因在右边。") });
                detail = true;
            }
            Done::Make(result) => {
                let (tone, text) = if result.ok {
                    (Tone::Good, format!("模板 {} 已生成，和原网页 {}% 相似。", result.theme, result.likeness))
                } else if !result.theme.is_empty() {
                    (Tone::Bad, format!("模板 {} 写出来了，但试生成没有通过。", result.theme))
                } else {
                    (Tone::Bad, format!("没能生成模板：{}", result.error))
                };
                log(&format!("生成模板：{text}"));
                with_ui(|u| {
                    u.busy = None;
                    u.maker.running = false;
                    u.maker.result = Some(result);
                });
                set_status(tone, text);
                (cards, detail) = (true, true);
            }
        }
    }
    if cards {
        relayout_cards();
    }
    if detail {
        relayout_detail();
    }
}

/// 检查服务: each address of the one port answers as it should; with 局域网访问 on (lan) the site's address on the network too.
fn check_servers(port: u16, admin_dir: &str, lan: bool) -> (bool, String) {
    let here = Ipv4Addr::LOCALHOST;
    let mut checks = vec![
        ("后台", here, "127.0.0.1".to_string(), format!("/{admin_dir}/"), "GET", ""),
        ("网站预览", here, "localhost".to_string(), "/".to_string(), "GET", ""),
        ("访客统计", here, "localhost".to_string(), "/visit.php".to_string(), "GET", "ok"),
        // OPTIONS: GET would also send the daily mail of 表单留言 when it is due.
        ("表单留言", here, "localhost".to_string(), "/form.php".to_string(), "OPTIONS", ""),
    ];
    let ip = lan_ip().filter(|_| lan);
    if let Some(ip) = ip {
        checks.push(("局域网", ip, ip.to_string(), "/".to_string(), "GET", ""));
    }
    let mut all = true;
    let mut out = String::new();
    for (name, ip, host, path, method, want) in checks {
        let url = format!("http://{host}:{port}{path}");
        let line = match http(SocketAddr::from((ip, port)), &host, method, &path) {
            Ok((status, body, ms)) if (200..400).contains(&status) && (want.is_empty() || body.trim() == want) => {
                format!("正常  {name}  {url}  {status}，{ms} 毫秒")
            }
            Ok((503, ..)) if path == "/" => format!("正常  {name}  {url}  503：网站状态是「关闭」，访客看到的是关站页"),
            Ok((status, body, _)) => {
                all = false;
                format!("出错  {name}  {url}  {status}：{}", body.trim().lines().next().unwrap_or_default())
            }
            Err(e) => {
                all = false;
                format!("出错  {name}  {url}  打不开：{e}")
            }
        };
        out += &line;
        out.push('\n');
    }
    if !all {
        out += "\n出错时点「查看日志」看原因，或者「重启服务」。";
    } else if ip.is_some() {
        out += "\n别的电脑和手机用「局域网」这个地址看网站；后台只能在这台电脑上打开。它们打不开时，在这台电脑的 Windows 防火墙里允许这个端口。";
    } else if lan {
        out += "\n局域网访问开着，但这台电脑现在没有连上网络。";
    }
    (all, out)
}

/// One HTTP/1.0 request to addr for the name host (the admin's 127.0.0.1, the site's localhost or its address on the
/// network): the status, the body, the milliseconds it took.
fn http(addr: SocketAddr, host: &str, method: &str, path: &str) -> Result<(u16, String, u128), String> {
    let (start, port) = (Instant::now(), addr.port());
    let mut stream = TcpStream::connect_timeout(&addr, Duration::from_secs(2)).map_err(|e| e.to_string())?;
    stream.set_read_timeout(Some(Duration::from_secs(30))).map_err(|e| e.to_string())?;
    // In one piece: write! would send it bit by bit, and PHP's server takes a request line that comes in parts for a mistake.
    let request = format!("{method} {path} HTTP/1.0\r\nHost: {host}:{port}\r\nConnection: close\r\n\r\n");
    stream.write_all(request.as_bytes()).map_err(|e| e.to_string())?;
    let mut bytes = Vec::new();
    stream.take(1 << 20).read_to_end(&mut bytes).map_err(|e| e.to_string())?;
    let answer = String::from_utf8_lossy(&bytes);
    let status = answer.split(' ').nth(1).and_then(|s| s.parse().ok()).ok_or_else(|| "没有 HTTP 回答".to_string())?;
    let body = answer.split_once("\r\n\r\n").map_or("", |(_, body)| body).to_string();
    Ok((status, body, start.elapsed().as_millis()))
}

/// 查看日志: the end of each log of the site.
fn logs_text(root: &Path) -> String {
    let logs = [
        ("调试器和 PHP 服务", r"mili\data\logs\debugger.log", 40),
        ("后台出错", r"mili\data\logs\admin-errors.log", 20),
        ("表单和统计出错", r"mili\data\inbox\php-errors.log", 20),
    ];
    let parts: Vec<String> = logs
        .iter()
        .map(|(name, file, lines)| {
            let path = root.join(file);
            let body = if path.is_file() { tail(&path, *lines) } else { "（还没有这个文件）".to_string() };
            let body = if body.trim().is_empty() { "（空）".to_string() } else { body };
            format!("—— {name}：{file} 的最后 {lines} 行 ——\n{body}")
        })
        .collect();
    parts.join("\n\n")
}

// ---- 生成模板 ----

/// WM_DROPFILES: the files and folders dropped on the window go to 生成模板.
fn dropped(drop: HDROP) {
    let mut paths = Vec::new();
    unsafe {
        for i in 0..DragQueryFileW(drop, u32::MAX, null_mut(), 0) {
            let len = DragQueryFileW(drop, i, null_mut(), 0) as usize;
            let mut buf = vec![0u16; len + 1];
            DragQueryFileW(drop, i, buf.as_mut_ptr(), buf.len() as u32);
            paths.push(PathBuf::from(OsString::from_wide(&buf[..len])));
        }
        DragFinish(drop);
    }
    show();
    start_make(paths);
}

/// 选择文件夹…: a folder of pages for 生成模板.
fn pick_folder() {
    let title = wide("选择静态网页所在的文件夹");
    let mut name = [0u16; 260];
    let info = BROWSEINFOW {
        hwndOwner: main_window(),
        pidlRoot: null_mut(),
        pszDisplayName: name.as_mut_ptr(),
        lpszTitle: title.as_ptr(),
        ulFlags: BIF_RETURNONLYFSDIRS | BIF_NEWDIALOGSTYLE,
        lpfn: None,
        lParam: 0,
        iImage: 0,
    };
    let mut path = [0u16; 260];
    let picked = unsafe {
        let list = SHBrowseForFolderW(&info);
        if list.is_null() {
            return;
        }
        let ok = SHGetPathFromIDListW(list, path.as_mut_ptr()) != 0;
        CoTaskMemFree(list as *const c_void);
        ok
    };
    if picked {
        let len = path.iter().position(|c| *c == 0).unwrap_or(path.len());
        start_make(vec![PathBuf::from(OsString::from_wide(&path[..len]))]);
    }
}

/// Runs `php mili/debugger.php make` on the pages, on the page 生成模板: its lines go to the detail as they come,
/// its RESULT line to the card under the drop zone.
fn start_make(paths: Vec<PathBuf>) {
    if paths.is_empty() {
        return;
    }
    if let Some(maker) = with_ui(|u| u.pages.iter().position(|p| p.kind == Kind::Maker)).flatten() {
        select_page(maker);
    }
    if let Some(other) = claim("生成模板") {
        return set_status(Tone::Bad, format!("正在{other}，等它完成再试。"));
    }
    let Some((mut cmd, job)) = APP.with_borrow(|a| a.as_ref().map(|a| (a.php(&["mili/debugger.php", "make"]), a.job as isize))) else {
        with_ui(|u| u.busy = None);
        return;
    };
    cmd.args(&paths);
    let what = match &paths[..] {
        [one] => one.display().to_string(),
        many => format!("{} 个文件和文件夹，第一个是 {}", many.len(), many[0].display()),
    };
    with_ui(|u| {
        u.maker = Maker { log: format!("网页：{what}"), running: true, result: None };
        u.detail_scroll.pos = 0;
    });
    log(&format!("生成模板：{what}"));
    set_status(Tone::Plain, "正在生成模板…".into());
    relayout_cards();
    relayout_detail();
    std::thread::spawn(move || {
        let mut result = None;
        let (_, errors) = run_php(cmd, job, |line| match line.strip_prefix("RESULT\u{1f}") {
            Some(record) => result = Some(parse_result(record)),
            None if !line.trim().is_empty() => post(Done::Line(true, line.to_string())),
            None => {}
        });
        if !errors.trim().is_empty() {
            post(Done::Line(true, errors.trim_end().to_string()));
        }
        let missing = || MakeResult { error: "PHP 没有给出结果，原因在右边的过程里。".into(), ..Default::default() };
        post(Done::Make(result.unwrap_or_else(missing)));
    });
}

/// The fields after RESULT: ok, the theme's name, its folder, the output folder, the report, columns, entries,
/// likeness, the error. Paths come with / and are shown with \.
fn parse_result(record: &str) -> MakeResult {
    let fields: Vec<&str> = record.split('\u{1f}').collect();
    let get = |i: usize| fields.get(i).copied().unwrap_or("").trim().to_string();
    let path = |i: usize| get(i).replace('/', "\\");
    let number = |i: usize| get(i).parse().unwrap_or(0);
    MakeResult {
        ok: get(0) == "1",
        theme: get(1),
        theme_dir: path(2),
        out_dir: path(3),
        report: path(4),
        columns: number(5),
        entries: number(6),
        likeness: number(7),
        error: get(8),
    }
}

/// 装进网站: copies the theme to template\<name> of the site. One that is there already goes to the Recycle Bin, if
/// the user says so.
fn install_theme() {
    let Some(r) = with_ui(|u| u.maker.result.clone()).flatten() else { return };
    let Some(root) = APP.with_borrow(|a| a.as_ref().map(|a| a.root.clone())) else { return };
    if !APP.with_borrow(|a| a.as_ref().is_some_and(App::has_site)) {
        return set_status(Tone::Bad, format!("没有网站，装不进去：把 {} 文件夹复制到网站的 template 文件夹里。", r.theme_dir));
    }
    let name = r.theme.trim();
    // The name comes from the folder of the pages: a plain folder name, or nothing is copied.
    if name.is_empty() || name.contains(['\\', '/', ':']) || name.starts_with('.') {
        return set_status(Tone::Bad, format!("模板的名字「{name}」不能用作文件夹名。"));
    }
    let target = root.join("template").join(name);
    if target.exists() {
        let ask = format!(
            "template\\{name} 已经有了。换成新生成的模板吗？\n\n原来的文件夹会移到回收站；放不进回收站时（U 盘、网络文件夹、文件夹太大），Windows 会先问要不要直接删除。"
        );
        if message(main_window(), &ask, MB_YESNO | MB_ICONQUESTION) != IDYES {
            return;
        }
        if !recycle(&target) {
            return set_status(Tone::Bad, format!("原来的 template\\{name} 没有删掉（取消了，或者有文件正开着），新模板没有装进去。"));
        }
    }
    match copy_dir(Path::new(&r.theme_dir), &target) {
        Ok(()) => {
            log(&format!("生成模板：装进了 template\\{name}"));
            set_status(Tone::Good, format!("已装进 template\\{name}。到后台「网站 › 站点 › 模板」，勾上「同时导入它的初始内容」，再点「使用这个模板」。"));
        }
        Err(e) => set_status(Tone::Bad, format!("没能复制到 template\\{name}：{e}")),
    }
}

/// Moves a folder to the Recycle Bin; false when it is still there. Where it cannot be recycled (a USB stick, a network
/// folder, too big) Windows asks first whether to delete it for good.
fn recycle(path: &Path) -> bool {
    let from: Vec<u16> = path.as_os_str().encode_wide().chain([0, 0]).collect();
    let mut op = SHFILEOPSTRUCTW {
        hwnd: main_window(),
        wFunc: FO_DELETE,
        pFrom: from.as_ptr(),
        pTo: null(),
        fFlags: (FOF_ALLOWUNDO | FOF_NOCONFIRMATION | FOF_WANTNUKEWARNING | FOF_SILENT | FOF_NOERRORUI) as u16,
        fAnyOperationsAborted: 0,
        hNameMappings: null_mut(),
        lpszProgressTitle: null(),
    };
    unsafe { SHFileOperationW(&mut op) == 0 && op.fAnyOperationsAborted == 0 && !path.exists() }
}

fn copy_dir(from: &Path, to: &Path) -> io::Result<()> {
    fs::create_dir_all(to)?;
    for entry in fs::read_dir(from)? {
        let entry = entry?;
        let target = to.join(entry.file_name());
        if entry.file_type()?.is_dir() {
            copy_dir(&entry.path(), &target)?;
        } else {
            fs::copy(entry.path(), target)?;
        }
    }
    Ok(())
}

// ---- Drawing and the small things of Windows ----

fn paint(hwnd: HWND, draw: fn(&Ui, HDC, i32, i32)) {
    unsafe {
        let mut ps: PAINTSTRUCT = zeroed();
        let dc = BeginPaint(hwnd, &mut ps);
        render(hwnd, dc, draw);
        EndPaint(hwnd, &ps);
    }
}

/// Draws the client area with `draw` into dc, through a bitmap so nothing flickers. For WM_PAINT, and for
/// WM_PRINTCLIENT (a picture of the window, also when it is hidden).
fn render(hwnd: HWND, dc: HDC, draw: fn(&Ui, HDC, i32, i32)) {
    unsafe {
        let (w, h) = client_size(hwnd);
        let (w, h) = (w.max(1), h.max(1));
        let mem = CreateCompatibleDC(dc);
        let bitmap = CreateCompatibleBitmap(dc, w, h);
        let old = SelectObject(mem, bitmap);
        SetBkMode(mem, TRANSPARENT as _);
        fill(mem, rect(0, 0, w, h), PAPER);
        UI.with(|cell| {
            if let Ok(ui) = cell.try_borrow() {
                if let Some(u) = ui.as_ref() {
                    draw(u, mem, w, h);
                }
            }
        });
        BitBlt(dc, 0, 0, w, h, mem, 0, 0, SRCCOPY);
        SelectObject(mem, old);
        DeleteObject(bitmap);
        DeleteDC(mem);
    }
}

fn fill(dc: HDC, r: RECT, color: u32) {
    unsafe {
        let brush = CreateSolidBrush(color);
        FillRect(dc, &r, brush);
        DeleteObject(brush);
    }
}

/// An ARGB colour of GDI+ from a COLORREF.
fn argb(color: u32, alpha: u32) -> u32 {
    alpha << 24 | (color & 0xFF) << 16 | (color & 0xFF00) | (color >> 16) & 0xFF
}

/// GDI+ on a DC for one shape, antialiased; dropping it draws.
struct Canvas(*mut GpGraphics);

impl Canvas {
    fn new(dc: HDC) -> Canvas {
        let mut g = null_mut();
        unsafe {
            GdipCreateFromHDC(dc, &mut g);
            GdipSetSmoothingMode(g, SmoothingModeAntiAlias);
            GdipSetPixelOffsetMode(g, PixelOffsetModeHalf);
        }
        Canvas(g)
    }
}

impl Drop for Canvas {
    fn drop(&mut self) {
        unsafe { GdipDeleteGraphics(self.0) };
    }
}

/// A picture from the bytes of a PNG. GDI+ reads it from its stream whenever it draws, so neither is ever freed: the
/// window has two, for as long as it runs.
fn picture(png: &'static [u8]) -> Picture {
    let (mut bitmap, mut w, mut h) = (null_mut(), 0u32, 0u32);
    unsafe {
        let stream = SHCreateMemStream(png.as_ptr(), png.len() as u32);
        if !stream.is_null() && GdipCreateBitmapFromStream(stream, &mut bitmap) == 0 {
            GdipGetImageWidth(bitmap.cast(), &mut w);
            GdipGetImageHeight(bitmap.cast(), &mut h);
        }
    }
    Picture { image: bitmap.cast(), w: w as i32, h: h as i32 }
}

/// The part (x, y, width, height) of a picture into r, smoothly scaled; nothing for a picture that did not load.
fn draw_picture(dc: HDC, p: Picture, r: RECT, (x, y, w, h): (i32, i32, i32, i32)) {
    if p.image.is_null() {
        return;
    }
    let g = Canvas::new(dc);
    unsafe {
        GdipSetInterpolationMode(g.0, InterpolationModeHighQualityBicubic);
        GdipDrawImageRectRectI(g.0, p.image, r.left, r.top, r.right - r.left, r.bottom - r.top, x, y, w, h, UnitPixel, null(), 0, null_mut());
    }
}

/// 米莉 in the corner of the sidebar, before the name of the program.
fn brand_millie() -> RECT {
    rect(s(12), s(10), s(54), s(52))
}

/// 米莉 in r, at its frame now.
fn draw_millie(u: &Ui, dc: HDC, r: RECT) {
    draw_picture(dc, u.millie, r, (u.frame as i32 * MILLIE_PX, 0, MILLIE_PX, MILLIE_PX));
}

/// 米莉's next frame (`next`), or its start when the window shows. It stops while the window is hidden or minimized:
/// no timer runs in the tray.
fn wave(next: bool) {
    let Some(main) = with_ui(|u| u.main) else { return };
    let hidden = unsafe { IsWindowVisible(main) == 0 || IsIconic(main) != 0 };
    if next && hidden {
        with_ui(|u| u.waving = false);
        unsafe { KillTimer(main, MILLIE_TIMER) };
        return;
    }
    let Some((ms, side, detail)) = with_ui(|u| {
        if !next && u.waving {
            return None;
        }
        u.waving = true;
        if next {
            u.frame = (u.frame + 1) % MILLIE_MS.len();
        }
        let shown = u.blocks.iter().any(|p| matches!(p.block, Block::Picture(Pic::Millie)));
        Some((MILLIE_MS[u.frame], u.millie_rect, shown.then_some(u.detail)))
    })
    .flatten() else {
        return;
    };
    unsafe {
        SetTimer(main, MILLIE_TIMER, ms, None);
        if next {
            InvalidateRect(main, &brand_millie(), 0);
            InvalidateRect(main, &side, 0);
            if let Some(detail) = detail {
                InvalidateRect(detail, null(), 0);
            }
        }
    }
}

/// A rectangle from l, t to r, b with round corners.
unsafe fn round_path(l: f32, t: f32, r: f32, b: f32, radius: f32) -> *mut GpPath {
    let mut path = null_mut();
    GdipCreatePath(FillModeAlternate, &mut path);
    let d = (radius * 2.0).min(r - l).min(b - t);
    if d < 1.0 {
        GdipAddPathRectangle(path, l, t, r - l, b - t);
    } else {
        GdipAddPathArc(path, l, t, d, d, 180.0, 90.0);
        GdipAddPathArc(path, r - d, t, d, d, 270.0, 90.0);
        GdipAddPathArc(path, r - d, b - d, d, d, 0.0, 90.0);
        GdipAddPathArc(path, l, b - d, d, d, 90.0, 90.0);
        GdipClosePathFigure(path);
    }
    path
}

/// A rounded rectangle, filled with the ARGB `fill`, with a line of (ARGB, width at 96 dpi) inside its edge, dashed
/// or not.
fn shape(dc: HDC, r: RECT, radius: i32, fill: Option<u32>, line: Option<(u32, f32)>, dashed: bool) {
    let g = Canvas::new(dc);
    let (l, t, right, b, radius) = (r.left as f32, r.top as f32, r.right as f32, r.bottom as f32, radius as f32);
    unsafe {
        if let Some(color) = fill {
            let path = round_path(l, t, right, b, radius);
            let mut brush = null_mut();
            GdipCreateSolidFill(color, &mut brush);
            GdipFillPath(g.0, brush.cast(), path);
            GdipDeleteBrush(brush.cast());
            GdipDeletePath(path);
        }
        if let Some((color, width)) = line {
            let width = width * DPI.load(Ordering::Relaxed) as f32 / 96.0;
            let half = width / 2.0;
            let path = round_path(l + half, t + half, right - half, b - half, (radius - half).max(0.0));
            let mut pen = null_mut();
            GdipCreatePen1(color, width, UnitPixel, &mut pen);
            if dashed {
                let pattern = [4.0f32, 3.0];
                GdipSetPenDashArray(pen, pattern.as_ptr(), 2);
            }
            GdipDrawPath(g.0, pen, path);
            GdipDeletePen(pen);
            GdipDeletePath(path);
        }
    }
}

/// A rounded rectangle of an opaque colour, with a line (colour, width at 96 dpi) inside its edge.
fn round(dc: HDC, r: RECT, radius: i32, color: u32, line: Option<(u32, f32)>) {
    shape(dc, r, radius, Some(argb(color, 255)), line.map(|(c, w)| (argb(c, 255), w)), false);
}

/// A soft shadow under a card the mouse is on.
fn shadow(dc: HDC, r: RECT, radius: i32) {
    shape(dc, rect(r.left, r.top + s(2), r.right, r.bottom + s(2)), radius, Some(argb(INK, 0x12)), None, false);
    shape(dc, rect(r.left - s(1), r.top + s(3), r.right + s(1), r.bottom + s(5)), radius + s(2), Some(argb(INK, 0x08)), None, false);
}

fn dot(dc: HDC, r: RECT, color: u32) {
    let g = Canvas::new(dc);
    unsafe {
        let mut brush = null_mut();
        GdipCreateSolidFill(argb(color, 255), &mut brush);
        let (w, h) = ((r.right - r.left) as f32, (r.bottom - r.top) as f32);
        GdipFillEllipse(g.0, brush.cast(), r.left as f32, r.top as f32, w, h);
        GdipDeleteBrush(brush.cast());
    }
}

/// A glyph of Segoe MDL2 Assets in the middle of r.
fn glyph(dc: HDC, font: HFONT, code: u16, r: RECT, color: u32) {
    if code != 0 {
        text(dc, font, &String::from_utf16_lossy(&[code]), r, color, DT_CENTER | DT_VCENTER | DT_SINGLELINE);
    }
}

fn text(dc: HDC, font: HFONT, s: &str, mut r: RECT, color: u32, format: u32) {
    // An empty Vec's pointer dangles, and DrawTextW reads it even for no characters.
    if s.is_empty() {
        return;
    }
    let units: Vec<u16> = s.encode_utf16().collect();
    unsafe {
        let old = SelectObject(dc, font);
        SetTextColor(dc, color);
        DrawTextW(dc, units.as_ptr(), units.len() as i32, &mut r, format | DT_NOPREFIX);
        SelectObject(dc, old);
    }
}

fn extent(dc: HDC, font: HFONT, units: &[u16]) -> i32 {
    if units.is_empty() {
        return 0;
    }
    let mut size = SIZE { cx: 0, cy: 0 };
    unsafe {
        let old = SelectObject(dc, font);
        GetTextExtentPoint32W(dc, units.as_ptr(), units.len() as i32, &mut size);
        SelectObject(dc, old);
    }
    size.cx
}

fn text_width(dc: HDC, font: HFONT, s: &str) -> i32 {
    extent(dc, font, &s.encode_utf16().collect::<Vec<u16>>())
}

/// The height of s wrapped to width.
fn text_height(dc: HDC, font: HFONT, s: &str, width: i32) -> i32 {
    if s.is_empty() {
        return 0;
    }
    let units: Vec<u16> = s.encode_utf16().collect();
    let mut r = rect(0, 0, width, 0);
    unsafe {
        let old = SelectObject(dc, font);
        DrawTextW(dc, units.as_ptr(), units.len() as i32, &mut r, DT_CALCRECT | DT_WORDBREAK | DT_NOPREFIX);
        SelectObject(dc, old);
    }
    r.bottom - r.top
}

fn track_leave(hwnd: HWND) {
    let mut track = TRACKMOUSEEVENT { cbSize: size_of::<TRACKMOUSEEVENT>() as u32, dwFlags: TME_LEAVE, hwndTrack: hwnd, dwHoverTime: 0 };
    unsafe { TrackMouseEvent(&mut track) };
}

fn set_status(tone: Tone, text: String) {
    with_ui(|u| u.status = (tone, text));
    refresh();
}

/// Text into an edit control, with the line ends it shows.
fn set_text(edit: HWND, text: &str) {
    unsafe { SetWindowTextW(edit, wide(crlf(text)).as_ptr()) };
}

fn crlf(text: &str) -> String {
    text.replace("\r\n", "\n").replace('\n', "\r\n")
}

/// Puts text on the clipboard; false when another program holds it.
fn copy(owner: HWND, text: &str) -> bool {
    let units: Vec<u16> = crlf(text).encode_utf16().chain([0]).collect();
    unsafe {
        // Another program may hold the clipboard for a moment.
        let opened = (0..10).any(|i| {
            if i > 0 {
                std::thread::sleep(Duration::from_millis(15));
            }
            OpenClipboard(owner) != 0
        });
        if !opened {
            return false;
        }
        EmptyClipboard();
        let mem = GlobalAlloc(GMEM_MOVEABLE, units.len() * 2);
        let mut ok = false;
        if !mem.is_null() {
            let target = GlobalLock(mem).cast::<u16>();
            if !target.is_null() {
                std::ptr::copy_nonoverlapping(units.as_ptr(), target, units.len());
                GlobalUnlock(mem);
                ok = !SetClipboardData(CF_UNICODETEXT as u32, mem).is_null();
            }
            if !ok {
                GlobalFree(mem); // the clipboard owns it only once SetClipboardData took it
            }
        }
        CloseClipboard();
        ok
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn catalog() {
        let out = "T\x1fA\x1fE80F\x1fabout A\x1eI\x1fn1\x1fc1\x1ft1\x1eG\x1fg\x1eI\x1fn2\x1f{a}\nb\x1ft2\x1eT\x1fB\x1fnope\x1f\x1e\n";
        let item = |n: &str, c: &str, t: &str| Item { name: n.into(), code: c.into(), text: t.into(), ..Default::default() };
        let groups = vec![
            Group { name: String::new(), items: vec![item("n1", "c1", "t1")] },
            Group { name: "g".into(), items: vec![item("n2", "{a}\nb", "t2")] },
        ];
        assert_eq!(
            parse_catalog(out),
            vec![
                Page { name: "A".into(), icon: 0xE80F, about: "about A".into(), groups, ..Default::default() },
                Page { name: "B".into(), icon: 0xE8A5, ..Default::default() },
            ]
        );
        assert!(parse_catalog("PHP Fatal error: …").is_empty());
        assert_eq!(crlf("a\nb\r\nc"), "a\r\nb\r\nc");
    }

    #[test]
    fn highlight() {
        let code = "<a href=\"[nav:link]\">{nav:name}</a> {# note #} 1 < 2 [x] a[0]";
        let toks = tokens(code);
        assert_eq!(toks.len(), code.chars().count());
        let at = |part: &str| toks[code[..code.find(part).unwrap()].chars().count()];
        for (part, tok) in [
            ("<a", Tok::Html),
            ("href", Tok::Html),
            ("[nav", Tok::Item),
            ("link]", Tok::Item),
            ("\">{", Tok::Html),
            ("{nav:name", Tok::Tag),
            ("name}", Tok::Tag),
            ("</a", Tok::Html),
            ("note", Tok::Note),
            ("#}", Tok::Note),
            ("< 2", Tok::Text),
            ("[x]", Tok::Item),
            ("[0]", Tok::Text),
        ] {
            assert_eq!(at(part), tok, "{part}");
        }
        // In a tag everything is the tag's, a value of a list too.
        assert!(tokens("{nav [scode]}").iter().all(|t| *t == Tok::Tag));
    }

    #[test]
    fn search() {
        let item = |n: &str, c: &str, t: &str| Item { name: n.into(), code: c.into(), text: t.into(), ..Default::default() };
        let page = |name: &str, kind, items| Page { name: name.into(), kind, groups: vec![Group { name: "g".into(), items }], ..Default::default() };
        let pages = vec![
            page("列表页", Kind::Tags, vec![item("分页条", "{page:bar}", "分页"), item("新闻列表", "{list news}", "最新的文章")]),
            page("调试", Kind::Debug, vec![item("分页", "", "not a tag")]),
        ];
        let names = |q: &str| search_tags(&pages, q).iter().map(|p| item_name(&pages, *p)).collect::<Vec<_>>();
        assert_eq!(names("分页"), ["分页条"]);
        assert_eq!(names("LIST news"), ["新闻列表"]); // any case, every word
        assert_eq!(names("列表页"), ["分页条", "新闻列表"]); // the name of the page
        assert!(names("没有").is_empty());
        assert!(names("  ").is_empty());
    }

    fn item_name(pages: &[Page], p: Pick) -> String {
        pages[p.page].groups[p.group].items[p.item].name.clone()
    }

    #[test]
    fn arrows() {
        // Two rows of three, the second short, then one card of another group further down.
        let r = |x: i32, y: i32| rect(x, y, x + 100, y + 60);
        let cards = [r(0, 0), r(110, 0), r(220, 0), r(0, 70), r(110, 70), r(0, 200)];
        assert_eq!(step(&cards, None, VK_DOWN), Some(0));
        assert_eq!(step(&cards, Some(1), VK_DOWN), Some(4));
        assert_eq!(step(&cards, Some(2), VK_DOWN), Some(4)); // the nearest of the row below
        assert_eq!(step(&cards, Some(4), VK_DOWN), Some(5));
        assert_eq!(step(&cards, Some(5), VK_DOWN), Some(5));
        assert_eq!(step(&cards, Some(5), VK_UP), Some(3));
        assert_eq!(step(&cards, Some(2), VK_RIGHT), Some(3));
        assert_eq!(step(&cards, Some(0), VK_LEFT), Some(0));
        assert_eq!(step(&cards, Some(3), VK_END), Some(5));
        assert_eq!(step(&[], None, VK_DOWN), None);
    }

    #[test]
    fn wrap() {
        // Every character 1 wide (Chinese 2), lines of 10: where each line starts.
        let starts = |code: &str| {
            let chars: Vec<char> = code.chars().collect();
            let widths: Vec<i32> = chars.iter().map(|c| if *c as u32 >= 0x2E80 { 2 } else { 1 }).collect();
            let wraps = wrap_points(&chars, &widths, 10);
            (0..chars.len()).filter(|i| wraps[*i]).collect::<Vec<_>>()
        };
        assert_eq!(starts("{list num=12 order=1}"), [6, 13]); // after a space
        assert_eq!(starts("<li><li><li>"), [8]); // before a <
        assert_eq!(starts("abcdefghijklmnopqrstuvwxy"), [10, 20]); // no place to break
        assert_eq!(starts("short\nline two is long"), [15]); // a new line starts its own count
        assert_eq!(starts("<p>暂无内容啊</p>"), [6]); // before a Chinese character
    }

    #[test]
    fn make_result() {
        let r = parse_result("1\x1fgbk-table\x1fC:/s/cms模板/gbk-table\x1fC:/s/cms模板\x1fC:/s/cms模板/转换报告.txt\x1f7\x1f11\x1f97\x1f");
        let want = MakeResult {
            ok: true,
            theme: "gbk-table".into(),
            theme_dir: r"C:\s\cms模板\gbk-table".into(),
            out_dir: r"C:\s\cms模板".into(),
            report: r"C:\s\cms模板\转换报告.txt".into(),
            columns: 7,
            entries: 11,
            likeness: 97,
            error: String::new(),
        };
        assert_eq!(r, want);
        let r = parse_result("0\x1f\x1f\x1f\x1f\x1f0\x1f0\x1f0\x1f没有网页");
        assert!(!r.ok && r.theme.is_empty() && r.error == "没有网页");
        assert_eq!(result_title(&r).0, "没能生成模板");
    }

    /// The window is made hidden and laid out: every card of 调试 has a place inside the cards, a card of 说明 shows
    /// its text on the right, and 生成模板 has its drop zone. (A click on a tag would also overwrite the clipboard of
    /// whoever runs the tests.)
    #[test]
    fn window_lays_out() {
        create();
        let main = main_window();
        unsafe { SetWindowPos(main, null_mut(), 0, 0, s(1000), s(700), SWP_NOMOVE | SWP_NOZORDER | SWP_NOACTIVATE) };
        let page = |kind| with_ui(|u| u.pages.iter().position(|p| p.kind == kind).unwrap()).unwrap();
        select_page(page(Kind::Debug));
        let (slots, items, width) = with_ui(|u| (u.slots.len(), u.pages[u.page].groups.iter().map(|g| g.items.len()).sum::<usize>(), u.cards_scroll.w)).unwrap();
        assert!(slots > 0 && slots == items, "{slots} cards for {items} items");
        assert!(with_ui(|u| u.slots.iter().all(|slot| slot.rect.left >= 0 && slot.rect.right <= width)).unwrap());

        select_page(page(Kind::About));
        activate(0);
        assert!(with_ui(|u| u.blocks.iter().any(|p| matches!(&p.block, Block::Title(t) if t == "复制标签"))).unwrap());
        assert_eq!(with_ui(|u| u.selected.map(|p| p.item)).unwrap(), Some(0));

        select_page(page(Kind::Maker));
        assert!(with_ui(|u| u.drop.is_some() && u.card_buttons.iter().any(|(b, _)| *b == Button::Folder)).unwrap());
        unsafe { DestroyWindow(main) };
    }

    /// 检查服务 against the PHP server of cms\ on a free port, as App::start runs it with 局域网访问 on; the admin does not
    /// open at the address on the network, whatever name is asked for:
    /// `cargo test check_servers -- --ignored`.
    #[test]
    #[ignore]
    fn check_servers_source() {
        let port = pick_port(18000, is_free).unwrap();
        let address = format!("0.0.0.0:{port}");
        let mut server = Command::new("php")
            .args(["-S", &address, "-t", "html", "mili/router.php"])
            .current_dir("../../cms")
            .stdout(Stdio::null())
            .stderr(Stdio::null())
            .spawn()
            .unwrap();
        // As App::start waits: the first start of PHP can take a while.
        let until = Instant::now() + Duration::from_secs(10);
        while TcpStream::connect((Ipv4Addr::LOCALHOST, port)).is_err() && Instant::now() < until {
            std::thread::sleep(Duration::from_millis(100));
        }
        let (ok, out) = check_servers(port, "admin", true);
        let ip = lan_ip();
        let forged = ip.map(|ip| http(SocketAddr::from((ip, port)), "127.0.0.1", "GET", "/admin/?r=login").map(|a| a.0));
        drop(server.kill());
        assert!(ok && out.lines().filter(|l| l.starts_with("正常")).count() == 4 + usize::from(ip.is_some()), "{out}");
        assert!(matches!(forged, None | Some(Ok(403))), "{forged:?}");
    }

    /// Pictures of the window, to look at the layout: `cargo test snapshot -- --ignored` writes
    /// %TEMP%\cms-debugger-*.bmp, with the tags of `php ../../cms/mili/debugger.php tags`. The window stays hidden: WM_PRINT.
    #[test]
    #[ignore]
    fn snapshot() {
        use windows_sys::Win32::Graphics::Gdi::{GetDIBits, BITMAPINFO, BITMAPINFOHEADER, BI_RGB, DIB_RGB_COLORS};
        let pump = || unsafe {
            let until = Instant::now() + Duration::from_millis(300);
            let mut msg: MSG = zeroed();
            while Instant::now() < until {
                while PeekMessageW(&mut msg, null_mut(), 0, 0, PM_REMOVE) != 0 {
                    TranslateMessage(&msg);
                    DispatchMessageW(&msg);
                }
                std::thread::sleep(Duration::from_millis(20));
            }
        };
        let shot = |main: HWND, name: &str| unsafe {
            pump();
            let mut r: RECT = zeroed();
            GetWindowRect(main, &mut r);
            let (w, h) = (r.right - r.left, r.bottom - r.top);
            let screen = GetDC(null_mut());
            let mem = CreateCompatibleDC(screen);
            let bitmap = CreateCompatibleBitmap(screen, w, h);
            let old = SelectObject(mem, bitmap);
            SendMessageW(main, WM_PRINT, mem as usize, (PRF_NONCLIENT | PRF_CLIENT | PRF_CHILDREN | PRF_ERASEBKGND) as isize);
            SelectObject(mem, old);
            let mut info: BITMAPINFO = zeroed();
            info.bmiHeader = BITMAPINFOHEADER {
                biSize: size_of::<BITMAPINFOHEADER>() as u32,
                biWidth: w,
                biHeight: h,
                biPlanes: 1,
                biBitCount: 32,
                biCompression: BI_RGB,
                ..zeroed()
            };
            let mut pixels = vec![0u8; (w * h * 4) as usize];
            GetDIBits(mem, bitmap, 0, h as u32, pixels.as_mut_ptr().cast(), &mut info, DIB_RGB_COLORS);
            DeleteObject(bitmap);
            DeleteDC(mem);
            ReleaseDC(null_mut(), screen);
            let mut file = b"BM".to_vec();
            file.extend((54 + pixels.len() as u32).to_le_bytes());
            file.extend([0; 4]);
            file.extend(54u32.to_le_bytes());
            file.extend(40u32.to_le_bytes());
            file.extend(w.to_le_bytes());
            file.extend(h.to_le_bytes());
            file.extend(1u16.to_le_bytes());
            file.extend(32u16.to_le_bytes());
            file.extend([0; 24]);
            file.extend(pixels);
            fs::write(std::env::temp_dir().join(format!("cms-debugger-{name}.bmp")), file).unwrap();
        };

        let tags = Command::new("php").args(["../../cms/mili/debugger.php", "tags"]).output().unwrap();
        APP.set(Some(App {
            root: "../../cms".into(),
            admin_dir: "admin".into(),
            php: "php".into(),
            ini: PathBuf::new(),
            log: PathBuf::new(),
            job: null_mut(),
            hwnd: null_mut(),
            icon: null_mut(),
            port: 8000,
            lan: true,
            servers: Vec::new(),
        }));
        create();
        let main = main_window();
        apply_catalog(Ok(String::from_utf8(tags.stdout).unwrap()));
        unsafe { SetWindowPos(main, null_mut(), 0, 0, s(1280), s(820), SWP_NOMOVE | SWP_NOZORDER | SWP_NOACTIVATE) };
        let page = |name: &str| with_ui(|u| u.pages.iter().position(|p| p.name == name).unwrap()).unwrap();

        // A tag chosen and copied, the mouse on another.
        select_page(page("首页"));
        with_ui(|u| {
            u.selected = Some(u.slots[1].pick);
            u.card_hot = Some(PaneHot::Card(4));
            u.copied = true;
            u.status = (Tone::Good, "已复制「幻灯片」，粘贴到模板里就行。".into());
        });
        relayout_detail();
        shot(main, "1-tags");
        // The pages whose tags have no group (单页, 详情页).
        select_page(page("单页"));
        shot(main, "1-single");
        select_page(page("详情页"));
        shot(main, "1-item");

        let search = with_ui(|u| u.search).unwrap();
        set_text(search, "分页");
        with_ui(|u| u.selected = Some(u.slots[0].pick));
        relayout_detail();
        shot(main, "2-search");
        set_text(search, "");

        let report = std::env::temp_dir().join("cms-debugger-report.txt");
        fs::write(&report, "report").unwrap();
        with_ui(|u| {
            u.maker = Maker {
                log: "网页：C:\\sites\\gbk-table\n读取了 9 个网页\n首页：index.html\n识别出 7 个栏目\n写出模板：C:\\sites\\gbk-table\\cms模板\\gbk-table\n试生成通过：17 个网页".into(),
                running: false,
                result: Some(MakeResult {
                    ok: true,
                    theme: "gbk-table".into(),
                    theme_dir: r"C:\sites\gbk-table\cms模板\gbk-table".into(),
                    out_dir: std::env::temp_dir().display().to_string(),
                    report: report.display().to_string(),
                    columns: 7,
                    entries: 11,
                    likeness: 97,
                    error: String::new(),
                }),
            }
        });
        select_page(page("生成模板"));
        shot(main, "3-maker");

        select_page(page("调试"));
        with_ui(|u| {
            let log = "正常  后台  http://127.0.0.1:8009/admin/  200，12 毫秒\n出错  网站预览  http://localhost:8009/  404：Not Found";
            u.job = Some(Job { name: "检查服务", log: log.into(), tone: Tone::Bad, running: false });
            u.health = [Some(true), Some(false)];
        });
        relayout_detail();
        shot(main, "4-debug");

        // 说明 › 关于 MILICMS chosen.
        select_page(page("说明"));
        with_ui(|u| {
            u.job = None;
            u.selected = u.slots.iter().map(|s| s.pick).find(|&p| item_at(u, p).name == "关于 MILICMS");
        });
        assert!(with_ui(|u| u.selected.is_some()).unwrap(), "no card 关于 MILICMS");
        relayout_detail();
        shot(main, "7-about");
        // 打赏: the WeChat Pay code; 米莉 in the sidebar, one frame on.
        with_ui(|u| {
            u.selected = u.slots.iter().map(|s| s.pick).find(|&p| item_at(u, p).name == "打赏");
            u.frame = 5;
        });
        assert!(with_ui(|u| u.selected.is_some() && !u.donate.image.is_null() && u.donate.w > 0 && u.millie.w == MILLIE_PX * MILLIE_MS.len() as i32).unwrap(), "no 打赏 or pictures");
        // A taller window: 米莉 also in the space under the pages.
        unsafe { SetWindowPos(main, null_mut(), 0, 0, s(1280), s(1000), SWP_NOMOVE | SWP_NOZORDER | SWP_NOACTIVATE) };
        relayout_detail();
        assert!(with_ui(|u| u.millie_rect.right > 0).unwrap(), "no 米莉 under the pages");
        shot(main, "8-donate");
        // 微信联系作者: the author's code.
        with_ui(|u| u.selected = u.slots.iter().map(|s| s.pick).find(|&p| item_at(u, p).name == "微信联系作者"));
        assert!(with_ui(|u| u.selected.is_some() && !u.wechat.image.is_null() && u.wechat.w > 0).unwrap(), "no 微信联系作者 or its picture");
        relayout_detail();
        shot(main, "9-wechat");

        unsafe { SetWindowPos(main, null_mut(), 0, 0, s(980), s(700), SWP_NOMOVE | SWP_NOZORDER | SWP_NOACTIVATE) };
        select_page(page("列表页"));
        shot(main, "5-small");

        // Without a site: the tags work, the 调试 says why it does not.
        APP.with_borrow_mut(|a| a.as_mut().unwrap().admin_dir.clear());
        with_ui(|u| u.health = [None; 2]);
        select_page(page("调试"));
        run(Action::CheckServers);
        assert_eq!(with_ui(|u| u.status.1.clone()).unwrap(), NO_SITE);
        shot(main, "6-nosite");
        unsafe { DestroyWindow(main) };
        APP.take();
    }
}
