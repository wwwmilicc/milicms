/* 米莉动画 v3：一个身体，所有状态都在它上面变化，形象始终一致。
   数据来自 millie-data.js（build_millie.py 由参考图描摹生成）。
   - 表情：换脸（羽化融合），眨眼、看鼠标、说话张嘴
   - 动作：前爪抬起/挥动、笔记本滑入和敲键盘、尾巴在身体后面摆、整体蹦跳/歪头/摇晃
   用法：const m = Millie.create(el, {crop:'head', state:'idle'}); m.set('wave'); m.say('你好', {bubble});
   状态：idle listen think talk work wait happy wave celebrate surprise sorry sleep angry */
(function () {
  const NS = 'http://www.w3.org/2000/svg';
  const D = window.MILLIE_DATA;
  const INK = '#151515', GRAY = '#D3D3D8', DGRAY = '#8E8E94';
  const ST = {
    idle: {}, listen: {face: 'eager'}, think: {fx: 'think'}, talk: {}, work: {work: 1, fx: 'code'},
    wait: {fx: 'q'}, happy: {face: 'happy'}, wave: {face: 'eager', arm: 1}, celebrate: {face: 'happy', arm: 1, armR: 1, fx: 'confetti'},
    surprise: {fx: 'bang'}, sorry: {face: 'sorry'}, sleep: {face: 'sleep', fx: 'zzz'}, angry: {face: 'angry'}, calm: {face: 'calm'}};
  const VB = {full: '0 0 512 512', head: '92 40 328 328'};

  const layer = (p) => `<path fill="#fff" d="${p.fill}"/>${p.gray ? `<path fill="${GRAY}" fill-rule="evenodd" d="${p.gray}"/>` : ''}${p.dgray ? `<path fill="${DGRAY}" fill-rule="evenodd" d="${p.dgray}"/>` : ''}${(p.colors || []).map(([c, d]) => `<path fill="${c}" fill-rule="evenodd" d="${d}"/>`).join('')}<path fill="${INK}" fill-rule="evenodd" d="${p.ink}"/>`;
  const M = (m) => `matrix(${m.join(' ')})`;
  const fxOf = (p, cls) => [...(p.colors || []).flatMap(([c, d]) => d.split('Z').filter(Boolean).map(s => `<path class="${cls}" fill="${c}" d="${s}Z"/>`)),
    ...(p.ink ? [`<path fill="${INK}" fill-rule="evenodd" d="${p.ink}"/>`] : [])].join('');
  const ACC = 'var(--mly-accent,#2F6B55)', ACC2 = 'var(--mly-accent2,#E8914A)';
  // 前腿（蹲坐图坐标）：整条腿，含和后脚共用的那条外侧轮廓线。身体上挖掉这块，由腿部件来画
  const LEG = {L: 'M164 352H248V468H172V450L171 436L164 400Z', R: 'M264 352H350V400L343 436L342 450V468H264Z'};
  // 腿抬起后：外侧轮廓线留着当后腿的边，腿原来的位置补白，再补一条地面线
  // 腿部件的裁切比身体上的洞外扩 1.5px，深色底上不露缝
  const LEGX = {L: 'M162.5 350.5H249.5V469.5H170.5V450L169.5 436L162.5 400Z', R: 'M262.5 350.5H351.5V400L344.5 436L343.5 450V469.5H262.5Z'};
  const STRIP = {L: 'M187 350.5H162.5V400L169.5 436L170.5 450H182L187 440Z', R: 'M327 350.5H351.5V400L344.5 436L343.5 450H329V440H327Z'};
  const HOLE = {L: 'M185.5 350.5H264V449L210 454L172 451V450H182L185.5 440Z', R: 'M248 350.5H328.5V438.5H330.5V450H342V451L304 454L248 449Z'};
  const GROUND = {L: 'M168 453C192 454 225 449.5 248 449.5H266', R: 'M242 449.5H266C289 449.5 322 454 346 453.25'};
  // 笔记本：照参考图的样子画的道具，键盘正好在两只前爪下面，屏幕在左边
  const LAPTOP = `<g class="work">
        <path d="M50 464L212 494L346 466V477L212 505L50 475ZM212 494V505" fill="#fff" stroke="${INK}" stroke-width="5.5" stroke-linejoin="round"/>
        <path d="M50 464L150 416L320 420L346 466L212 494Z" fill="#ECECEF" stroke="${INK}" stroke-width="5.5" stroke-linejoin="round"/>
        <path d="M166 424L308 426L326 456L216 475L186 471Z" fill="#1E1E22"/>
        <path d="M172 432L311 434M178 444L317 445M192 457L300 457" stroke="#55555D" stroke-width="7" stroke-dasharray="11 4"/>
        <path d="M16 332L126 340L180 469L57 461Z" fill="#F4F4F6" stroke="${INK}" stroke-width="6.5" stroke-linejoin="round"/>
        <path d="M27 343L118 349L167 458L66 452Z" fill="${GRAY}"/>
      </g>`;

  let uid = 0, cssDone = false;
  const CSS = `
  .mly3{display:block;width:100%;height:100%;overflow:visible}
  .mly3 *{transform-box:view-box}
  .mly3 .all{transform-origin:256px 466px;transition:transform .5s cubic-bezier(.3,1.4,.5,1)}
  .mly3 .breath{transform-origin:256px 466px;animation:m3-breathe 3.8s ease-in-out infinite}
  .mly3 .face{opacity:0;transition:opacity .2s ease}
  .mly3 .face.on{opacity:1}
  .mly3 .eye{transform-box:fill-box;transform-origin:50% 55%;transition:transform .08s}
  .mly3.blink .eye{transform:scaleY(.1)}
  .mly3 .eyes{transition:transform .3s ease-out}
  .mly3 .mouth{opacity:0}
  .mly3 .tail{animation:m3-wag 2.6s ease-in-out infinite}
  /* 举手：前腿从地上抬起（淡出），同一侧的爪子从下往外、往上甩到举起的位置；放下时反过来 */
  .mly3 .arm,.mly3 .armR{opacity:0;transform:rotate(-160deg);transition:transform .45s cubic-bezier(.4,0,.6,1),opacity .18s .24s}
  .mly3[data-arm="1"] .arm,.mly3[data-armr="1"] .armR{opacity:1;transform:rotate(0);transition:transform .6s cubic-bezier(.3,1.25,.5,1),opacity .12s}
  .mly3 .legL,.mly3 .legR{transition:transform .35s cubic-bezier(.3,1.2,.5,1),opacity .2s .12s}
  .mly3[data-arm="1"] .legL,.mly3[data-armr="1"] .legR{opacity:0;transform:translateY(-34px) rotate(24deg);transition:transform .3s ease-in,opacity .14s}
  .mly3[data-armr="1"] .legR{transform:translateY(-34px) rotate(-24deg)}
  .mly3 .patch{opacity:0;transition:opacity .12s .22s}
  .mly3[data-arm="1"] .pL,.mly3[data-armr="1"] .pR{opacity:1;transition:opacity .1s}
  .mly3[data-armr="1"] .pv{opacity:0}
  .mly3[data-s=wave] .arm .swing{animation:m3-wave .62s ease-in-out .35s infinite}
  .mly3[data-s=celebrate] .arm .swing{animation:m3-wave .5s ease-in-out .35s infinite}
  .mly3[data-s=celebrate] .armR .swing{animation:m3-wave .5s ease-in-out .6s infinite}
  .mly3 .work{opacity:0;transform:translate(-26px,30px);transition:transform .45s cubic-bezier(.3,1.3,.5,1),opacity .25s}
  .mly3[data-work="1"] .work{opacity:1;transform:none}
  .mly3[data-work="1"] .legL{animation:m3-type .34s ease-in-out infinite}
  .mly3[data-work="1"] .legR{animation:m3-type .34s .17s ease-in-out infinite}
  .mly3[data-s=work] .hd{transform:translate(0,6px) rotate(-5deg)}
  .mly3 .fx>g{opacity:0;transition:opacity .25s}
  .mly3[data-fx=think] .fx .think,.mly3[data-fx=q] .fx .q,.mly3[data-fx=bang] .fx .bang,.mly3[data-fx=zzz] .fx .zzz,.mly3[data-fx=code] .fx .code,.mly3[data-fx=confetti] .fx .confetti{opacity:1}
  .mly3 .think .dots circle{animation:m3-dot 1.2s infinite}.mly3 .think .dots circle:nth-child(2){animation-delay:.2s}.mly3 .think .dots circle:nth-child(3){animation-delay:.4s}
  .mly3 .q>g{animation:m3-bob 1.6s ease-in-out infinite;transform-box:fill-box;transform-origin:50% 100%}
  .mly3 .bang>g{transform-box:fill-box;transform-origin:50% 100%}
    .mly3 .zzz>g>*{transform-box:fill-box;animation:m3-zzz 2.4s ease-in-out infinite}
  .mly3 .code text{animation:m3-rise 2.2s ease-out infinite}.mly3 .code text:nth-child(2){animation-delay:1.1s}
  .mly3 .cf{animation:m3-twinkle 1.4s ease-in-out infinite}.mly3 .cf:nth-child(2n){animation-delay:.45s}.mly3 .cf:nth-child(3n){animation-delay:.9s}
  .mly3 .hd,.mly3 .hd2{transform-origin:257px 289px}
  .mly3 .hd{transition:transform .55s cubic-bezier(.3,1.35,.5,1)}
  .mly3 .omouth,.mly3 .sweat,.mly3 .snot,.mly3 .vein,.mly3 .gloom{opacity:0;transition:opacity .2s}
  .mly3[data-s=surprise] .omouth,.mly3[data-s=sorry] .sweat,.mly3[data-s=sorry] .gloom,.mly3[data-s=sleep] .snot,.mly3[data-s=angry] .vein{opacity:1}
  .mly3 .fx .shock,.mly3 .fx .steam{opacity:0}
  .mly3[data-s=surprise] .fx .shock,.mly3[data-s=angry] .fx .steam{opacity:1}
  /* 等你点头：歪头 + 慢慢点头 */
  .mly3[data-s=wait] .hd{transform:rotate(12deg)}
  .mly3[data-s=wait] .hd2{animation:m3-nodq 1.8s ease-in-out .4s infinite}
  .mly3[data-s=wait] .eyes{transform:translate(5px,2px)}
  /* 惊讶：头往后一缩、眼睛放大、O 嘴、惊吓线 */
  .mly3[data-s=surprise] .hd{transform:translateY(-14px)}
  .mly3[data-s=surprise] .eye{transform:scale(1.45)}
  .mly3[data-s=surprise] .shock path{transform-box:fill-box;transform-origin:50% 50%;animation:m3-shock .5s cubic-bezier(.3,1.6,.5,1) both}
  .mly3[data-s=surprise] .bang>g{animation:m3-pop .45s cubic-bezier(.3,1.6,.5,1),m3-wobble .9s .45s ease-in-out infinite}
  /* 出错了：垂头、汗珠往下滑、头顶阴郁线 */
  .mly3[data-s=sorry] .hd{transform:translateY(14px) rotate(-7deg)}
  .mly3[data-s=sorry] .hd2{animation:m3-sigh 3.2s ease-in-out infinite}
  .mly3[data-s=sorry] .sweat{animation:m3-drip 1.8s ease-in infinite}
  .mly3[data-s=sorry] .gloom path{animation:m3-gloom 1.6s ease-in-out infinite}.mly3[data-s=sorry] .gloom path:nth-child(2){animation-delay:.3s}.mly3[data-s=sorry] .gloom path:nth-child(3){animation-delay:.6s}
  /* 睡着了：打瞌睡、鼻涕泡 */
  .mly3[data-s=sleep] .hd{transform:translateY(16px) rotate(5deg)}
  .mly3[data-s=sleep] .hd2{animation:m3-doze 4.2s ease-in-out infinite}
  .mly3[data-s=sleep] .snot circle:first-child{transform-box:fill-box;transform-origin:0 50%;animation:m3-bubble 2.1s ease-in-out infinite}
  /* 生气：摇头、青筋、冒热气 */
  .mly3[data-s=angry] .hd2{animation:m3-headshake 1.5s ease-in-out infinite}
  .mly3[data-s=angry] .vein{transform-box:fill-box;transform-origin:50% 50%;animation:m3-throb .5s ease-in-out infinite}
  .mly3[data-s=angry] .steam path{transform-box:fill-box;transform-origin:50% 100%;animation:m3-steam 1.1s ease-out infinite}.mly3[data-s=angry] .steam path:nth-child(2){animation-delay:.55s}
  @keyframes m3-nodq{0%,100%{transform:none}30%{transform:translateY(7px) rotate(-3deg)}50%{transform:translateY(-1px) rotate(1deg)}}
  @keyframes m3-shock{0%{opacity:0;transform:scale(.4)}100%{opacity:1;transform:none}}
  @keyframes m3-wobble{0%,100%{transform:rotate(-6deg)}50%{transform:rotate(6deg)}}
  @keyframes m3-sigh{0%,100%{transform:none}50%{transform:translateY(4px) rotate(-2deg)}}
  @keyframes m3-drip{0%{transform:translateY(-6px);opacity:0}20%{opacity:1}100%{transform:translateY(26px);opacity:0}}
  @keyframes m3-gloom{0%,100%{opacity:.35}50%{opacity:1}}
  @keyframes m3-doze{0%,100%{transform:none}60%{transform:translateY(12px) rotate(4deg)}72%{transform:translateY(14px) rotate(4deg)}80%{transform:translateY(-3px) rotate(-1deg)}}
  @keyframes m3-bubble{0%,100%{transform:scale(.3)}50%{transform:scale(1.2)}}
  @keyframes m3-headshake{0%,46%,100%{transform:none}6%{transform:rotate(-10deg)}14%{transform:rotate(10deg)}22%{transform:rotate(-9deg)}30%{transform:rotate(8deg)}38%{transform:rotate(-4deg)}}
  @keyframes m3-throb{0%,100%{transform:scale(.85)}50%{transform:scale(1.2)}}
  @keyframes m3-steam{0%{opacity:0;transform:translateY(10px) scale(.6)}30%{opacity:1}100%{opacity:0;transform:translateY(-34px) scale(1.15)}}
  /* 整体动作 */
  .mly3[data-s=happy] .all,.mly3[data-s=celebrate] .all{animation:m3-hop .9s cubic-bezier(.3,.7,.4,1) infinite}
  .mly3[data-s=surprise] .all{animation:m3-hop .55s cubic-bezier(.3,.7,.4,1) 1}
  .mly3[data-s=wait] .all{transform:rotate(2deg)}
  .mly3[data-s=listen] .all{transform:scale(1.02) translateY(-3px)}
  .mly3[data-s=talk] .all{animation:m3-nod .8s ease-in-out infinite}
  .mly3[data-s=sorry] .all{transform:scale(.985,.975);animation:m3-sway 3.4s ease-in-out infinite}
  .mly3[data-s=sleep] .all{transform:scale(1.01,.975)}
  .mly3[data-s=sleep] .breath{animation-duration:5.5s}
  .mly3[data-s=angry] .all{animation:m3-shake .12s linear 6}
  .mly3[data-s=listen] .tail,.mly3[data-s=happy] .tail,.mly3[data-s=wave] .tail,.mly3[data-s=celebrate] .tail{animation:m3-wagfast .34s ease-in-out infinite}
  .mly3[data-s=sleep] .tail,.mly3[data-s=sorry] .tail,.mly3[data-s=angry] .tail{animation:m3-wag 6s ease-in-out infinite}
  .mly3[data-s=think] .eyes{transform:translate(-3px,-5px)}
  .mly3[data-s=work] .eyes{transform:translate(-2px,5px)}
      @keyframes m3-breathe{50%{transform:scale(1.008,1.016)}}
  @keyframes m3-wag{0%,100%{transform:rotate(-6deg)}50%{transform:rotate(10deg)}}
  @keyframes m3-wagfast{0%,100%{transform:rotate(-12deg)}50%{transform:rotate(16deg)}}
  @keyframes m3-wave{0%,100%{transform:rotate(-4deg)}50%{transform:rotate(-16deg)}}
  @keyframes m3-type{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
  @keyframes m3-hop{0%,100%{transform:translateY(0)}35%{transform:translateY(-20px)}60%{transform:translateY(0) scale(1.03,.97)}78%{transform:translateY(-4px)}}
  @keyframes m3-nod{0%,100%{transform:rotate(0)}50%{transform:rotate(1.4deg)}}
  @keyframes m3-sway{0%,100%{transform:scale(.985,.975) rotate(-1deg)}50%{transform:scale(.985,.975) rotate(1deg)}}
  @keyframes m3-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}
  @keyframes m3-bob{0%,100%{transform:translateY(0) rotate(-6deg)}50%{transform:translateY(-8px) rotate(8deg)}}
  @keyframes m3-pop{0%{transform:scale(0)}100%{transform:scale(1)}}
  @keyframes m3-zzz{0%{transform:translate(-6px,12px) scale(.75);opacity:0}25%,75%{opacity:1}100%{transform:translate(12px,-14px) scale(1.08);opacity:0}}
  @keyframes m3-dot{0%,80%,100%{opacity:.25}40%{opacity:1}}
  @keyframes m3-rise{0%{opacity:0;transform:translateY(10px)}25%{opacity:1}100%{opacity:0;transform:translateY(-34px)}}
  @keyframes m3-twinkle{0%,100%{opacity:1}50%{opacity:.3}}
  .mly3.paused *{animation-play-state:paused!important}
  .mly3.head .patch,.mly3.head .vein,.mly3.head .gloom,.mly3.head .arm,.mly3.head .armR,.mly3.head .work,.mly3.head .fx,.mly3.head .shadow{display:none}
  .mly3.head .legL,.mly3.head .legR{opacity:1!important;transform:none!important}
  @media (prefers-reduced-motion:reduce){.mly3 *{animation:none!important;transition:none!important}}`;

  function build(id, head) {
    const B = D.base, F = D.faces, P = D.parts, X = D.fx;
    const t = P.tail, a = P.arm;
    const faces = Object.entries(F).map(([k, f]) => `<g class="face" data-f="${k}" mask="url(#${id}-fm)"><g transform="${M(f.m)}">${layer(f)}</g></g>`).join('');
    const arm = (cls, mirror) => `<g ${mirror ? 'transform="translate(512 0) scale(-1 1)"' : ''}><g class="${cls}" style="transform-origin:${a.o[0]}px ${a.o[1]}px"><g class="swing" style="transform-origin:${a.o[0]}px ${a.o[1]}px"><g transform="${M(a.m)}">${layer(a)}</g></g></g></g>`;
    return `<defs>
      <radialGradient id="${id}-fg"><stop offset=".911" stop-color="#fff"/><stop offset="1" stop-color="#000"/></radialGradient>
      <mask id="${id}-fm" maskUnits="userSpaceOnUse" x="0" y="0" width="512" height="512"><ellipse cx="257" cy="207" rx="92.4" ry="71.1" fill="url(#${id}-fg)"/></mask>
      <g id="${id}-b">${layer(B)}</g>
      <clipPath id="${id}-cb"><path clip-rule="evenodd" d="M0 280H172.5Q179 287 184.5 280.6L184.5 283.5L188 289L199 297L257 312L316 297L327 289L330.3 283.5L330.5 280Q336.5 287 343 280H512V512H0Z${LEG.L}${LEG.R}"/></clipPath>
      ${['L', 'R'].map(k => `<clipPath id="${id}-l${k}"><path d="${LEGX[k]}"/></clipPath><clipPath id="${id}-s${k}"><path d="${STRIP[k]}"/></clipPath>`).join('')}
      <clipPath id="${id}-ch"><path d="M-80 -80H592V280.3H343Q340.4 283.1 337.88 283.66L336 283L332 282.8L331 282.4L330.4 282.4L330.4 286.23L328.1 290L316.9 298.3L257 313.5L198.5 298.5L187 290.1L184.6 286.38L184.6 282.5L183.9 282.5L183.1 283.2L180.4 283.4L178.75 283.95Q175.75 283.8 172.5 280.3H-80Z"/></clipPath>
      <clipPath id="${id}-ck"><path d="M-80 -80H592V600H330.4V281H184.5V600H-80Z"/></clipPath>
      <clipPath id="${id}-cn"><path d="M-80 -80H592V281.5H343Q337.3 287.7 331.9 283L331.7 284.1L328.1 290L316.9 298.3L257 313.5L198.5 298.5L187 290.1L182.9 283.75Q177.7 287.1 172.5 281.5H-80Z"/></clipPath>
    </defs>
    <ellipse class="shadow" cx="256" cy="470" rx="150" ry="10" fill="#000" opacity=".07"/>
    <g class="all"><g class="breath">
      <g style="transform-origin:${t.o[0]}px ${t.o[1]}px" class="tail">${layer(t)}</g>
      <g clip-path="url(#${id}-cn)"><g class="hd"><g class="hd2"><path fill="#fff" d="M180 262H335V330H180Z"/></g></g><g clip-path="url(#${id}-ck)"><g class="hd"><g class="hd2"><path fill="${INK}" d="M173.2 279H184V330H173.2ZM330.8 279H342.6V330H330.8Z"/></g></g></g></g>
      <use href="#${id}-b" clip-path="url(#${id}-cb)"/>
      ${['L', 'R'].map(k => `<g class="patch p${k}"><path fill="#fff" d="${HOLE[k]}"/><use href="#${id}-b" clip-path="url(#${id}-s${k})"/><path d="${GROUND[k]}" fill="none" stroke="${INK}" stroke-width="7.5"/></g>`).join('')}
      ${LAPTOP}
      <g class="legL" style="transform-origin:206px 352px"><use href="#${id}-b" clip-path="url(#${id}-lL)"/></g>
      <g class="legR" style="transform-origin:308px 352px"><use href="#${id}-b" clip-path="url(#${id}-lR)"/></g>
      <path class="patch pL pv" fill="#fff" d="${B.gap || ''}"/>
      <g class="hd"><g class="hd2">
        <use href="#${id}-b" clip-path="url(#${id}-ch)"/>
        <g class="eyes">${B.eyes.map(d => `<path class="eye" fill="${INK}" fill-rule="evenodd" d="${d}"/>`).join('')}</g>
        ${faces}
        <g class="mouth">${layer(F.eager.mouthOnly)}</g>
        <g class="omouth"><ellipse cx="257" cy="254" rx="24" ry="11" fill="#fff"/><ellipse cx="257" cy="259" rx="10" ry="13" fill="#4A2228" stroke="${INK}" stroke-width="4.5"/><ellipse cx="257" cy="266" rx="5.5" ry="3.5" fill="#E58C98"/></g>
        <g class="sweat"><path d="M352 118c11 15 18 25 18 34a18 18 0 0 1-36 0c0-9 7-19 18-34Z" fill="#CDEBFF" stroke="#3E95D6" stroke-width="5"/><ellipse cx="345" cy="153" rx="3.5" ry="6" fill="#fff"/></g>
        <g class="snot"><circle cx="293" cy="240" r="18" fill="rgba(200,230,248,.65)" stroke="#5FA4D4" stroke-width="3.5"/><circle cx="288" cy="234" r="3.5" fill="#fff"/></g>
        <g class="vein"><path d="M-5-18Q-5-5-18-5M5-18Q5-5 18-5M18 5Q5 5 5 18M-18 5Q-5 5-5 18" fill="none" stroke="#E0464E" stroke-width="7" stroke-linecap="round" transform="translate(366 102)"/></g>
        <g class="gloom" fill="none" stroke="#7D8FA3" stroke-width="5" stroke-linecap="round"><path d="M214 6q-6 8 0 16t0 16"/><path d="M256 0q-6 8 0 16t0 16"/><path d="M298 6q-6 8 0 16t0 16"/></g>
      </g></g>
      ${arm('arm')}${arm('armR', 1)}
      ${head ? '' : `<g class="fx">
        <g class="think"><circle cx="402" cy="110" r="7" fill="#fff" stroke="${INK}" stroke-width="5"/><circle cx="426" cy="80" r="11" fill="#fff" stroke="${INK}" stroke-width="5"/><rect x="418" y="12" width="82" height="48" rx="24" fill="#fff" stroke="${INK}" stroke-width="5.5"/><g class="dots" fill="${INK}"><circle cx="441" cy="36" r="5.5"/><circle cx="459" cy="36" r="5.5"/><circle cx="477" cy="36" r="5.5"/></g></g>
        <g class="q"><g transform="translate(160 -32) scale(1.4)">${fxOf(X.wait, '')}</g></g>
        <g class="bang"><g><path d="M420 8 l-8 70" stroke="${ACC2}" stroke-width="17" stroke-linecap="round"/><circle cx="408" cy="104" r="10" fill="${ACC2}"/></g></g>
        <g class="zzz"><g transform="translate(60 -56) scale(1.3)">${fxOf(X.sleep, '')}</g></g>
        <g class="code" font-weight="800" font-family="Consolas,monospace"><text x="18" y="318" font-size="30" fill="${ACC}">&lt;/&gt;</text><text x="84" y="298" font-size="26" fill="${ACC2}">{ }</text></g>
        <g class="shock" stroke="${ACC2}" stroke-width="7" stroke-linecap="round"><path d="M100 76L76 50M86 112L56 104M412 76L436 50M426 112L456 104"/></g>
        <g class="steam" fill="#fff" stroke="${INK}" stroke-width="4"><path d="M69 77a13 13 0 0 1 18-15a16 16 0 0 1 27 5a12 12 0 0 1-3 24h-37a12 12 0 0 1-5-14Z"/><path d="M401 77a13 13 0 0 1 18-15a16 16 0 0 1 27 5a12 12 0 0 1-3 24h-37a12 12 0 0 1-5-14Z"/></g>
        <g class="confetti">${fxOf(X.celebrate, 'cf')}</g>
      </g>`}
    </g></g>`;
  }

  function create(host, opt = {}) {
    if (!D) throw new Error('先加载 millie-data.js');
    if (!cssDone) { const st = document.createElement('style'); st.textContent = CSS; document.head.appendChild(st); cssDone = true; }
    const id = 'm3x' + (++uid), head = opt.crop === 'head';
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', head ? VB.head : VB.full);
    svg.setAttribute('class', 'mly3' + (head ? ' head' : ''));
    svg.innerHTML = build(id, head);
    host.appendChild(svg);
    const faces = [...svg.querySelectorAll('.face')], eyes = svg.querySelector('.eyes'), mouth = svg.querySelector('.mouth'), all = svg.querySelector('.all');
    let alive = true;

    // 眨眼（只在用本来的脸时）
    (function blink() {
      if (!alive) return;
      setTimeout(() => {
        if (!svg.dataset.face) {
          svg.classList.add('blink'); setTimeout(() => svg.classList.remove('blink'), 110);
          if (Math.random() < .25) setTimeout(() => { svg.classList.add('blink'); setTimeout(() => svg.classList.remove('blink'), 100); }, 240);
        }
        blink();
      }, 2400 + Math.random() * 3600);
    })();

    // 待机时眼睛跟着鼠标
    const onMove = e => {
      if (svg.dataset.s !== 'idle') { eyes.style.transform = ''; return; }
      const r = svg.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height * (head ? .5 : .38);
      const dx = e.clientX - cx, dy = e.clientY - cy, d = Math.hypot(dx, dy) || 1, k = Math.min(1, d / 300);
      eyes.style.transform = `translate(${(dx / d * 4 * k).toFixed(1)}px,${(dy / d * 3 * k).toFixed(1)}px)`;
    };
    if (opt.follow !== false) addEventListener('pointermove', onMove);
    // 待机时偶尔眯眼享受一下
    const calmT = setInterval(() => {
      if (svg.dataset.s === 'idle' && !document.hidden && Math.random() < .5) { face('calm'); setTimeout(() => svg.dataset.s === 'idle' && face(), 1800); }
    }, 9000);

    function face(k) {
      if (k) svg.dataset.face = k; else delete svg.dataset.face;
      faces.forEach(f => f.classList.toggle('on', f.dataset.f === k));
    }

    let talkT = null;
    function say(text, {bubble, speed = 70, then = 'idle', onDone} = {}) {
      clearTimeout(talkT); set('talk');
      let i = 0; if (bubble) bubble.textContent = '';
      const step = () => {
        if (i >= text.length) { mouth.style.opacity = 0; talkT = setTimeout(() => { set(then); onDone && onDone(); }, 300); return; }
        const ch = text[i++]; if (bubble) bubble.textContent += ch;
        const pause = /[，。！？、,.!?…～\s]/.test(ch);
        mouth.style.opacity = pause ? 0 : (mouth.style.opacity === '1' && Math.random() < .55 ? 0 : 1);
        talkT = setTimeout(step, pause ? speed * 4 : speed);
      };
      step();
    }

    function confetti(n = 26) {
      if (head || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      const colors = [ACC, ACC2, '#E9879A', '#F2C46B', '#7FB0E0'];
      const g = document.createElementNS(NS, 'g'); svg.appendChild(g);
      for (let k = 0; k < n; k++) {
        const p = document.createElementNS(NS, 'rect');
        p.setAttribute('x', 250); p.setAttribute('y', 150); p.setAttribute('width', 8); p.setAttribute('height', 16); p.setAttribute('rx', 3);
        p.setAttribute('fill', colors[k % colors.length]); g.appendChild(p);
        const ang = -Math.PI / 2 + (Math.random() - .5) * 2.6, v = 110 + Math.random() * 130, tx = Math.cos(ang) * v, ty = Math.sin(ang) * v;
        p.animate([{transform: 'translate(0,0) rotate(0)', opacity: 1}, {transform: `translate(${tx}px,${ty}px) rotate(${Math.random() * 360}deg)`, opacity: 1, offset: .45},
          {transform: `translate(${tx * 1.3}px,${ty + 240}px) rotate(${Math.random() * 720}deg)`, opacity: 0}], {duration: 1700 + Math.random() * 600, easing: 'cubic-bezier(.2,.7,.4,1)', fill: 'forwards'});
      }
      setTimeout(() => g.remove(), 2500);
    }

    function set(s) {
      if (!ST[s]) s = 'idle';
      const c = ST[s], prev = svg.dataset.s;
      if (s !== 'talk') { clearTimeout(talkT); mouth.style.opacity = 0; }
      svg.dataset.s = s;
      face(c.face);
      svg.dataset.arm = c.arm ? 1 : 0; svg.dataset.armr = c.armR ? 1 : 0; svg.dataset.work = c.work ? 1 : 0;
      if (c.fx) svg.dataset.fx = c.fx; else delete svg.dataset.fx;
      if (prev !== s) { all.style.animation = 'none'; void all.getBBox(); all.style.animation = ''; }
      if (prev !== s && s === 'celebrate') confetti(30);
      if (prev !== s && s === 'happy') confetti(12);
    }

    set(opt.state || 'idle');
    const vis = () => svg.classList.toggle('paused', document.hidden);
    document.addEventListener('visibilitychange', vis); vis();
    return {
      el: svg, set, say, confetti,
      get state() { return svg.dataset.s; },
      destroy() { alive = false; clearInterval(calmT); clearTimeout(talkT); removeEventListener('pointermove', onMove); document.removeEventListener('visibilitychange', vis); svg.remove(); }
    };
  }
  window.Millie = {create};
})();
