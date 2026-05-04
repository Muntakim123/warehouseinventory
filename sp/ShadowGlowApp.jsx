import { useState, useEffect, useRef, useCallback } from "react";

// ══════════════════════════════════════════════════════════════════
// ⚙️  CONFIG — শুধু এই URL পরিবর্তন করুন
// ══════════════════════════════════════════════════════════════════
const API_BASE = "https://shadowgl.com"; // আপনার domain
const GEOFENCE_RADIUS = 200; // meters (dashboard_shop.php এ 200 আছে)

// ══════════════════════════════════════════════════════════════════
// 🔌 API HELPER
// ══════════════════════════════════════════════════════════════════
async function api(endpoint, data = null, method = "POST") {
  const url = `${API_BASE}/app_api.php?action=${endpoint}`;
  const opts = {
    method,
    credentials: "include",
    headers: { "Content-Type": "application/json" },
  };
  if (data) opts.body = JSON.stringify(data);
  try {
    const res = await fetch(url, opts);
    return await res.json();
  } catch (e) {
    return { success: false, error: "Network error: " + e.message };
  }
}

// ══════════════════════════════════════════════════════════════════
// 📐 UTILS
// ══════════════════════════════════════════════════════════════════
function getDistance(lat1, lon1, lat2, lon2) {
  const R = 6371000;
  const dLat = ((lat2 - lat1) * Math.PI) / 180;
  const dLon = ((lon2 - lon1) * Math.PI) / 180;
  const a =
    Math.sin(dLat / 2) ** 2 +
    Math.cos((lat1 * Math.PI) / 180) *
      Math.cos((lat2 * Math.PI) / 180) *
      Math.sin(dLon / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}
function fmtTime(dt) {
  if (!dt) return "—";
  return new Date(dt).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit" });
}
function fmtDate(dt) {
  if (!dt) return "—";
  return new Date(dt).toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "2-digit" });
}
function fmtDateTime(dt) {
  if (!dt) return "—";
  return new Date(dt).toLocaleDateString("en-GB", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" });
}
function today() { return new Date().toISOString().split("T")[0]; }
function nowISO() { return new Date().toISOString(); }

// ══════════════════════════════════════════════════════════════════
// 🎨 GLOBAL CSS
// ══════════════════════════════════════════════════════════════════
const CSS = `
@import url('https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@300;400;600;700;800&display=swap');
*{box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;}
body{font-family:'Noto Sans Bengali','Segoe UI',sans-serif;background:#0b0b14;color:#f0f0f0;-webkit-font-smoothing:antialiased;}
::-webkit-scrollbar{width:3px;height:3px}
::-webkit-scrollbar-thumb{background:#e91e8c;border-radius:4px}
input,button,select,textarea{font-family:inherit;}
@keyframes slideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
@keyframes fadeIn{from{opacity:0}to{opacity:1}}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.5}}
@keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
@keyframes blink{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
.screen{animation:slideUp .3s ease;}
.card{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.09);border-radius:16px;padding:16px;}
.card-dark{background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06);border-radius:14px;padding:14px;}
.btn{border:none;border-radius:12px;padding:13px 18px;font-size:14px;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:6px;width:100%;}
.btn-primary{background:linear-gradient(135deg,#e91e8c,#9c27b0);color:#fff;}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(233,30,140,.4);}
.btn-primary:disabled{opacity:.45;cursor:not-allowed;transform:none;box-shadow:none;}
.btn-blue{background:linear-gradient(135deg,#1565c0,#0d47a1);color:#fff;}
.btn-green{background:linear-gradient(135deg,#2e7d32,#1b5e20);color:#fff;}
.btn-green:hover{transform:translateY(-1px);}
.btn-green:disabled{opacity:.4;cursor:not-allowed;transform:none;}
.btn-danger{background:linear-gradient(135deg,#c62828,#b71c1c);color:#fff;}
.btn-orange{background:linear-gradient(135deg,#e65100,#bf360c);color:#fff;}
.btn-ghost{background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:#ccc;border-radius:12px;padding:11px 16px;cursor:pointer;font-weight:600;font-size:13px;transition:all .2s;}
.btn-ghost:hover{background:rgba(255,255,255,.13);}
.inp{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:10px;color:#fff;padding:12px 14px;font-size:14px;width:100%;outline:none;transition:border .2s;}
.inp:focus{border-color:#e91e8c;}
.inp::placeholder{color:rgba(255,255,255,.3);}
.inp-light{background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:10px;color:#1e293b;padding:12px 14px;font-size:14px;width:100%;outline:none;transition:border .2s;}
.inp-light:focus{border-color:#3b82f6;}
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;}
.bg-green{background:rgba(76,175,80,.2);color:#81c784;border:1px solid rgba(76,175,80,.3);}
.bg-red{background:rgba(244,67,54,.2);color:#e57373;border:1px solid rgba(244,67,54,.3);}
.bg-yellow{background:rgba(255,193,7,.2);color:#ffd54f;border:1px solid rgba(255,193,7,.3);}
.bg-blue{background:rgba(33,150,243,.2);color:#64b5f6;border:1px solid rgba(33,150,243,.3);}
.bg-purple{background:rgba(156,39,176,.2);color:#ce93d8;border:1px solid rgba(156,39,176,.3);}
label{color:rgba(255,255,255,.55);font-size:12px;margin-bottom:5px;display:block;}
h2{color:#fff;font-size:21px;font-weight:800;}
h3{color:#fff;font-size:15px;font-weight:700;}
p{color:rgba(255,255,255,.58);font-size:13px;line-height:1.5;}
.divider{height:1px;background:rgba(255,255,255,.07);margin:12px 0;}
.row{display:flex;align-items:center;gap:8px;}
.flex1{flex:1;}
.tab-bar{display:flex;background:rgba(10,10,20,.9);border-top:1px solid rgba(255,255,255,.08);position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:430px;z-index:200;backdrop-filter:blur(12px);}
.tab-item{flex:1;display:flex;flex-direction:column;align-items:center;padding:9px 4px;cursor:pointer;color:rgba(255,255,255,.38);font-size:10px;font-weight:600;gap:3px;transition:color .2s;}
.tab-item.active{color:#e91e8c;}
.tab-item.active-blue{color:#2196f3;}
.spinner{width:22px;height:22px;border:2px solid rgba(255,255,255,.2);border-top-color:#e91e8c;border-radius:50%;animation:spin .8s linear infinite;display:inline-block;}
.overlay{position:fixed;inset:0;z-index:999;background:rgba(5,5,15,.96);backdrop-filter:blur(8px);display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto;}
.modal-box{background:#fff;border-radius:24px;width:100%;max-width:400px;overflow:hidden;box-shadow:0 24px 80px rgba(0,0,0,.6);animation:slideUp .35s ease;}
.stat-card{border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:4px;position:relative;overflow:hidden;}
.product-card{background:#fff;border:1.5px solid #e2e8f0;border-radius:16px;padding:10px;display:flex;flex-direction:column;align-items:center;text-align:center;cursor:pointer;transition:all .15s;}
.product-card:hover{border-color:#3b82f6;transform:translateY(-2px);}
.product-card:active{background:#eff6ff;}
`;

// ══════════════════════════════════════════════════════════════════
// 🏠 APP ROOT
// ══════════════════════════════════════════════════════════════════
export default function App() {
  const [user, setUser] = useState(() => {
    try { return JSON.parse(localStorage.getItem("sg_user")); } catch { return null; }
  });
  const [screen, setScreen] = useState(user ? (user.role === "asm" ? "asm" : "bp") : "login");
  const [toast, setToast] = useState(null);

  const showToast = useCallback((msg, type = "success") => {
    setToast({ msg, type, id: Date.now() });
    setTimeout(() => setToast(null), 3500);
  }, []);

  function onLogin(u) {
    localStorage.setItem("sg_user", JSON.stringify(u));
    setUser(u);
    setScreen(u.role === "asm" ? "asm" : "bp");
  }
  function onLogout() {
    localStorage.removeItem("sg_user");
    localStorage.removeItem("sg_asm_session");
    setUser(null);
    setScreen("login");
  }

  return (
    <div style={{ fontFamily: "'Noto Sans Bengali',sans-serif", background: "#0b0b14", minHeight: "100vh", display: "flex", justifyContent: "center" }}>
      <style>{CSS}</style>
      <div style={{ width: "100%", maxWidth: 430, position: "relative", minHeight: "100vh", background: "#0b0b14" }}>

        {/* Toast */}
        {toast && (
          <div key={toast.id} style={{
            position: "fixed", top: 14, left: "50%", transform: "translateX(-50%)",
            background: toast.type === "error" ? "#b71c1c" : toast.type === "info" ? "#0d47a1" : "#1b5e20",
            color: "#fff", padding: "11px 20px", borderRadius: 12, zIndex: 9999,
            fontSize: 13, fontWeight: 700, maxWidth: 390, textAlign: "center",
            boxShadow: "0 4px 24px rgba(0,0,0,.5)", animation: "fadeIn .2s ease",
            borderTop: `3px solid ${toast.type === "error" ? "#ef5350" : toast.type === "info" ? "#1e88e5" : "#43a047"}`
          }}>
            {toast.msg}
          </div>
        )}

        {screen === "login" && <LoginScreen onLogin={onLogin} showToast={showToast} />}
        {screen === "bp" && user && <BPApp user={user} showToast={showToast} onLogout={onLogout} />}
        {screen === "asm" && user && <ASMApp user={user} showToast={showToast} onLogout={onLogout} />}
      </div>
    </div>
  );
}

// ══════════════════════════════════════════════════════════════════
// 🔐 LOGIN
// ══════════════════════════════════════════════════════════════════
function LoginScreen({ onLogin, showToast }) {
  const [u, setU] = useState("");
  const [p, setP] = useState("");
  const [loading, setLoading] = useState(false);
  const [showPass, setShowPass] = useState(false);

  async function doLogin() {
    if (!u || !p) { showToast("Username ও Password দিন", "error"); return; }
    setLoading(true);
    const res = await api("login", { username: u, password: p });
    setLoading(false);
    if (res.success) {
      onLogin(res.user);
    } else {
      showToast(res.error || "ভুল Username/Password", "error");
    }
  }

  return (
    <div className="screen" style={{ minHeight: "100vh", display: "flex", flexDirection: "column", justifyContent: "center", padding: 24 }}>
      {/* Logo */}
      <div style={{ textAlign: "center", marginBottom: 40 }}>
        <div style={{
          width: 80, height: 80,
          background: "linear-gradient(135deg,#e91e8c,#9c27b0)",
          borderRadius: 24, display: "inline-flex", alignItems: "center", justifyContent: "center",
          fontSize: 36, marginBottom: 16, boxShadow: "0 16px 48px rgba(233,30,140,.45)"
        }}>✨</div>
        <h2 style={{ fontSize: 28, letterSpacing: -1 }}>ShadowGlow</h2>
        <p style={{ marginTop: 4, fontSize: 13 }}>Field Sales & Attendance App</p>
      </div>

      <div className="card" style={{ padding: 24, display: "flex", flexDirection: "column", gap: 16 }}>
        <div>
          <label>Username</label>
          <input className="inp" placeholder="Username লিখুন" value={u} onChange={e => setU(e.target.value)} autoCapitalize="none" />
        </div>
        <div style={{ position: "relative" }}>
          <label>Password</label>
          <input className="inp" type={showPass ? "text" : "password"} placeholder="Password দিন" value={p} onChange={e => setP(e.target.value)} onKeyDown={e => e.key === "Enter" && doLogin()} />
          <button onClick={() => setShowPass(!showPass)} style={{ position: "absolute", right: 12, bottom: 12, background: "none", border: "none", color: "rgba(255,255,255,.5)", cursor: "pointer", fontSize: 16 }}>
            {showPass ? "🙈" : "👁"}
          </button>
        </div>
        <button className="btn btn-primary" onClick={doLogin} disabled={loading}>
          {loading ? <span className="spinner" /> : "🚀 লগইন করুন"}
        </button>
      </div>

      <p style={{ textAlign: "center", marginTop: 20, fontSize: 11, opacity: .5 }}>
        ShadowGlow Skincare · Field App v2.0
      </p>
    </div>
  );
}

// ══════════════════════════════════════════════════════════════════
// 🛍️ BP APP
// ══════════════════════════════════════════════════════════════════
function BPApp({ user, showToast, onLogout }) {
  const [tab, setTab] = useState("pos"); // pos | history | stock | accounts
  const [dashData, setDashData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [attendanceDone, setAttendanceDone] = useState(false);
  const [showAttPopup, setShowAttPopup] = useState(false);

  const loadDash = useCallback(async () => {
    const res = await api("bp_dashboard", { shop_id: user.id });
    if (res.success) {
      setDashData(res);
      if (!res.needs_attendance) setAttendanceDone(true);
      else setShowAttPopup(true);
    }
    setLoading(false);
  }, [user.id]);

  useEffect(() => { loadDash(); }, [loadDash]);

  if (loading) return (
    <div style={{ height: "100vh", display: "flex", flexDirection: "column", alignItems: "center", justifyContent: "center", gap: 16 }}>
      <div className="spinner" style={{ width: 40, height: 40, borderTopColor: "#e91e8c" }} />
      <p>ডেটা লোড হচ্ছে...</p>
    </div>
  );

  return (
    <div style={{ paddingBottom: 68 }}>
      {/* Attendance Popup */}
      {showAttPopup && (
        <AttendancePopup
          user={user}
          showToast={showToast}
          onDone={() => { setShowAttPopup(false); setAttendanceDone(true); loadDash(); }}
          onManualDone={() => { setShowAttPopup(false); setAttendanceDone(true); loadDash(); }}
        />
      )}

      {/* Header */}
      <div style={{
        background: "linear-gradient(135deg,#1a0a2e,#2a1540)",
        padding: "18px 18px 14px",
        borderBottom: "1px solid rgba(255,255,255,.08)"
      }}>
        <div className="row">
          <div style={{ flex: 1 }}>
            <p style={{ fontSize: 10, color: "#e91e8c", fontWeight: 700, letterSpacing: 1, textTransform: "uppercase" }}>Beauty Point</p>
            <h3 style={{ fontSize: 16 }}>{user.shop_name || user.full_name}</h3>
            <p style={{ fontSize: 11 }}>{user.full_name}</p>
          </div>
          <div style={{ display: "flex", flexDirection: "column", alignItems: "flex-end", gap: 6 }}>
            <span className={`badge ${attendanceDone ? "bg-green" : "bg-red"}`}>
              {attendanceDone ? "● উপস্থিত" : "○ অনুপস্থিত"}
            </span>
          </div>
          <button onClick={onLogout} style={{ background: "rgba(255,255,255,.08)", border: "none", color: "#ccc", cursor: "pointer", borderRadius: 10, padding: "8px 12px", marginLeft: 8, fontSize: 13, fontWeight: 700 }}>
            লগআউট
          </button>
        </div>

        {/* Stats row */}
        <div style={{ display: "flex", gap: 8, marginTop: 14, overflowX: "auto" }}>
          {[
            { label: "Balance", value: `৳${Number(dashData?.balance || 0).toFixed(0)}`, color: "#4caf50" },
            { label: "আজকের বিক্রয়", value: `৳${Number(dashData?.today_sale || 0).toFixed(0)}`, color: "#2196f3" },
            { label: "মাসিক বিক্রয়", value: `৳${Number(dashData?.monthly_sale || 0).toFixed(0)}`, color: "#ce93d8" },
          ].map(s => (
            <div key={s.label} style={{ minWidth: 110, background: "rgba(255,255,255,.06)", borderRadius: 12, padding: "10px 12px", flex: 1 }}>
              <p style={{ fontSize: 10, marginBottom: 2 }}>{s.label}</p>
              <div style={{ fontSize: 16, fontWeight: 800, color: s.color }}>{s.value}</div>
            </div>
          ))}
        </div>
      </div>

      {/* Tabs */}
      <div style={{ display: "flex", gap: 6, padding: "12px 14px 0", background: "rgba(255,255,255,.03)", borderBottom: "1px solid rgba(255,255,255,.07)" }}>
        {[
          { key: "pos", icon: "🛍️", label: "POS" },
          { key: "history", icon: "📋", label: "History" },
          { key: "stock", icon: "📦", label: "Stock" },
          { key: "accounts", icon: "💰", label: "Accounts" },
        ].map(t => (
          <button key={t.key} onClick={() => setTab(t.key)} style={{
            flex: 1, padding: "8px 4px", background: tab === t.key ? "rgba(233,30,140,.18)" : "transparent",
            border: tab === t.key ? "1px solid rgba(233,30,140,.4)" : "1px solid transparent",
            borderRadius: 10, color: tab === t.key ? "#e91e8c" : "rgba(255,255,255,.45)",
            cursor: "pointer", fontSize: 12, fontWeight: 700, display: "flex", flexDirection: "column", alignItems: "center", gap: 2
          }}>
            <span style={{ fontSize: 16 }}>{t.icon}</span>
            <span>{t.label}</span>
          </button>
        ))}
      </div>

      <div style={{ padding: "14px 14px 0" }}>
        {tab === "pos" && <BPPos user={user} showToast={showToast} attendanceDone={attendanceDone} onSaleDone={loadDash} dashData={dashData} />}
        {tab === "history" && <BPHistory user={user} />}
        {tab === "stock" && <BPStock user={user} />}
        {tab === "accounts" && <BPAccounts user={user} showToast={showToast} dashData={dashData} onDone={loadDash} />}
      </div>
    </div>
  );
}

// ── Attendance Popup (exactly like dashboard_shop.php) ─────────────
function AttendancePopup({ user, showToast, onDone, onManualDone }) {
  const [mode, setMode] = useState("gps"); // gps | manual
  const [gpsStatus, setGpsStatus] = useState("loading"); // loading | verified | denied | no_target
  const [gpsMsg, setGpsMsg] = useState("GPS Signal নিচ্ছি...");
  const [gpsColor, setGpsColor] = useState("#94a3b8");
  const [mapSrc, setMapSrc] = useState("");
  const [currentLat, setCurrentLat] = useState(null);
  const [currentLng, setCurrentLng] = useState(null);
  const [loading, setLoading] = useState(false);
  const [manualTime, setManualTime] = useState("");
  const [manualReason, setManualReason] = useState("");

  useEffect(() => {
    if (!navigator.geolocation) { setGpsMsg("আপনার ব্রাউজারে GPS নেই। Manual Request করুন।"); setGpsColor("#dc2626"); setGpsStatus("denied"); return; }
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const lat = pos.coords.latitude, lng = pos.coords.longitude;
        setCurrentLat(lat); setCurrentLng(lng);
        setMapSrc(`https://www.openstreetmap.org/export/embed.html?bbox=${lng-0.003},${lat-0.003},${lng+0.003},${lat+0.003}&layer=mapnik&marker=${lat},${lng}`);
        const tLat = parseFloat(user.target_lat), tLng = parseFloat(user.target_lng);
        if (!tLat || !tLng) {
          setGpsMsg("Admin এখনও আপনার Map Area set করেননি। 'Manual Request' use করুন।");
          setGpsColor("#ea580c"); setGpsStatus("no_target");
        } else {
          const d = getDistance(lat, lng, tLat, tLng);
          if (d <= GEOFENCE_RADIUS) {
            setGpsMsg(`✅ Location Verified! দূরত্ব: ${Math.round(d)}m`);
            setGpsColor("#16a34a"); setGpsStatus("verified");
          } else {
            setGpsMsg(`❌ Access Denied! আপনি দোকান থেকে ${Math.round(d)}m দূরে (সর্বোচ্চ ${GEOFENCE_RADIUS}m)। Manual Request করুন।`);
            setGpsColor("#dc2626"); setGpsStatus("denied");
          }
        }
      },
      (err) => {
        const msgs = { 1: "Permission Denied। GPS চালু করুন।", 2: "Position Unavailable।", 3: "Timeout।" };
        setGpsMsg(msgs[err.code] || "GPS Error।"); setGpsColor("#dc2626"); setGpsStatus("denied");
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
    );
  }, [user]);

  async function giveAttendance() {
    setLoading(true);
    const res = await api("bp_attendance", { shop_id: user.id, lat: currentLat, lng: currentLng, type: "gps" });
    setLoading(false);
    if (res.success) { showToast("✅ উপস্থিতি সফলভাবে দেওয়া হয়েছে!"); onDone(); }
    else showToast(res.error || "Error হয়েছে", "error");
  }

  async function manualAttendance() {
    if (!manualTime) { showToast("সময় দিন", "error"); return; }
    if (!manualReason) { showToast("কারণ লিখুন", "error"); return; }
    setLoading(true);
    const res = await api("bp_attendance", { shop_id: user.id, manual_time: manualTime, note: manualReason, type: "manual" });
    setLoading(false);
    if (res.success) { showToast("📨 Manual Request পাঠানো হয়েছে!"); onManualDone(); }
    else showToast(res.error || "Error হয়েছে", "error");
  }

  return (
    <div className="overlay" style={{ alignItems: "flex-start" }}>
      <div className="modal-box" style={{ marginTop: 8 }}>
        {/* Header */}
        <div style={{ background: "#1d4ed8", padding: "20px 20px 16px", textAlign: "center" }}>
          <div style={{ fontSize: 36, marginBottom: 6 }}>📍</div>
          <div style={{ color: "#fff", fontSize: 20, fontWeight: 800 }}>Daily Attendance</div>
          <p style={{ color: "#bfdbfe", fontSize: 12, marginTop: 4 }}>Please verify your location to access the dashboard.</p>
        </div>

        {mode === "gps" && (
          <div style={{ padding: "20px" }}>
            {/* Map */}
            <div style={{ width: "100%", height: 180, borderRadius: 14, overflow: "hidden", background: "#e2e8f0", marginBottom: 14, border: "1.5px solid #e2e8f0", position: "relative" }}>
              {mapSrc ? <iframe src={mapSrc} width="100%" height="100%" frameBorder="0" title="map" /> :
                <div style={{ height: "100%", display: "flex", flexDirection: "column", alignItems: "center", justifyContent: "center", gap: 6 }}>
                  <div style={{ fontSize: 28, animation: "pulse 1.4s infinite" }}>🛰️</div>
                  <span style={{ fontSize: 11, color: "#64748b", fontWeight: 700 }}>GPS Signal নিচ্ছি...</span>
                </div>}
            </div>

            {/* Status */}
            <div style={{
              padding: "12px 14px", borderRadius: 12, marginBottom: 16,
              background: gpsColor + "18", border: `1px solid ${gpsColor}44`,
              color: gpsColor, fontSize: 13, fontWeight: 600, textAlign: "center"
            }}>
              {gpsStatus === "loading" ? <><span style={{ animation: "pulse 1s infinite", display: "inline-block" }}>⏳</span> {gpsMsg}</> : gpsMsg}
            </div>

            <button className="btn btn-green" onClick={giveAttendance} disabled={gpsStatus !== "verified" || loading} style={{ padding: "15px", fontSize: 16 }}>
              {loading ? <span className="spinner" /> : <><span>🖐️</span> Give Attendance</>}
            </button>

            <div style={{ marginTop: 16, textAlign: "center", borderTop: "1px solid #e2e8f0", paddingTop: 14 }}>
              <p style={{ color: "#94a3b8", fontSize: 12, marginBottom: 6 }}>Are you far away or GPS failing?</p>
              <button onClick={() => setMode("manual")} style={{ background: "none", border: "none", color: "#1d4ed8", fontWeight: 700, fontSize: 13, cursor: "pointer" }}>
                Switch to Manual Request →
              </button>
            </div>
          </div>
        )}

        {mode === "manual" && (
          <div style={{ padding: "20px" }}>
            <div style={{ background: "#fff7ed", border: "1px solid #fed7aa", borderRadius: 12, padding: "12px 14px", marginBottom: 16 }}>
              <p style={{ color: "#c2410c", fontSize: 13, fontWeight: 700, marginBottom: 4 }}>⏰ Manual Request</p>
              <p style={{ color: "#ea580c", fontSize: 12 }}>
                Manual attendance request submit করুন। System আপনার দেওয়া সময় থেকে <strong>4 মিনিট আগে</strong> save করবে।
              </p>
            </div>

            <div style={{ display: "flex", flexDirection: "column", gap: 12, marginBottom: 16 }}>
              <div>
                <label style={{ color: "#475569", fontSize: 12, fontWeight: 700 }}>Attendance Time বেছে নিন</label>
                <input type="time" className="inp-light" value={manualTime} onChange={e => setManualTime(e.target.value)} />
              </div>
              <div>
                <label style={{ color: "#475569", fontSize: 12, fontWeight: 700 }}>কারণ লিখুন</label>
                <textarea className="inp-light" rows={2} placeholder="যেমন: GPS কাজ করছিল না, বাইরে ছিলাম..." value={manualReason} onChange={e => setManualReason(e.target.value)} />
              </div>
            </div>

            <button className="btn btn-orange" onClick={manualAttendance} disabled={loading}>
              {loading ? <span className="spinner" /> : <><span>📨</span> Submit Request & Login</>}
            </button>

            <div style={{ marginTop: 14, textAlign: "center" }}>
              <button onClick={() => setMode("gps")} style={{ background: "none", border: "none", color: "#64748b", fontSize: 13, fontWeight: 700, cursor: "pointer" }}>
                ← GPS Map-এ ফিরে যান
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

// ── BP POS ────────────────────────────────────────────────────────
function BPPos({ user, showToast, attendanceDone, onSaleDone, dashData }) {
  const [products, setProducts] = useState([]);
  const [cart, setCart] = useState([]);
  const [search, setSearch] = useState("");
  const [custName, setCustName] = useState("");
  const [custPhone, setCustPhone] = useState("");
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [qtyModal, setQtyModal] = useState(null);
  const [qtyVal, setQtyVal] = useState(1);
  const [successMsg, setSuccessMsg] = useState(null);

  useEffect(() => {
    api("bp_stock", { shop_id: user.id }).then(res => {
      if (res.success) setProducts(res.products || []);
      setLoading(false);
    });
  }, [user.id]);

  const filtered = products.filter(p =>
    p.name.toLowerCase().includes(search.toLowerCase()) ||
    (p.item_no && p.item_no.toLowerCase().includes(search.toLowerCase()))
  );

  function openQty(product) { setQtyModal(product); setQtyVal(1); }

  function addToCart() {
    const qty = parseInt(qtyVal) || 1;
    if (qty < 1) { showToast("Quantity কমপক্ষে 1 হতে হবে", "error"); return; }
    if (qty > parseInt(qtyModal.quantity)) { showToast(`Stock মাত্র ${qtyModal.quantity}টি আছে`, "error"); return; }
    setCart(prev => {
      const ex = prev.find(x => x.pid === qtyModal.pid);
      if (ex) {
        const total = ex.qty + qty;
        if (total > parseInt(qtyModal.quantity)) { showToast("Stock শেষ!", "error"); return prev; }
        return prev.map(x => x.pid === qtyModal.pid ? { ...x, qty: total } : x);
      }
      return [...prev, { pid: qtyModal.pid, name: qtyModal.name, price: parseFloat(qtyModal.sell_price), qty, max: parseInt(qtyModal.quantity), image: qtyModal.image }];
    });
    setQtyModal(null);
  }

  function removeCart(pid) { setCart(prev => prev.filter(x => x.pid !== pid)); }
  function updateQty(pid, v) {
    const qty = parseInt(v);
    if (isNaN(qty) || qty < 1) return;
    setCart(prev => prev.map(x => x.pid === pid ? { ...x, qty: Math.min(qty, x.max) } : x));
  }

  const total = cart.reduce((s, x) => s + x.price * x.qty, 0);

  async function submitSale() {
    if (cart.length === 0) { showToast("Cart খালি", "error"); return; }
    setSubmitting(true);
    const res = await api("bp_pos_sale", {
      shop_id: user.id,
      items: cart.map(c => ({ p_id: c.pid, p_qty: c.qty, p_price: c.price })),
      customer_name: custName, customer_phone: custPhone
    });
    setSubmitting(false);
    if (res.success) {
      setSuccessMsg({ total: res.total, ref: res.sale_ref });
      setCart([]); setCustName(""); setCustPhone("");
      onSaleDone();
      const fresh = await api("bp_stock", { shop_id: user.id });
      if (fresh.success) setProducts(fresh.products || []);
    } else {
      showToast(res.error || "বিক্রয় ব্যর্থ হয়েছে", "error");
    }
  }

  if (!attendanceDone) return (
    <div style={{ textAlign: "center", padding: "60px 20px" }}>
      <div style={{ fontSize: 56, marginBottom: 16 }}>🔒</div>
      <h3>উপস্থিতি দিন</h3>
      <p style={{ marginTop: 8 }}>POS ব্যবহার করতে হলে আগে attendance দিতে হবে</p>
    </div>
  );

  return (
    <div className="screen" style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      {/* Success banner */}
      {successMsg && (
        <div style={{ background: "rgba(46,125,50,.15)", border: "1px solid rgba(46,125,50,.5)", borderRadius: 14, padding: "14px 16px", display: "flex", justifyContent: "space-between", alignItems: "center" }}>
          <div>
            <p style={{ color: "#81c784", fontWeight: 700 }}>✅ বিক্রয় সফল! ৳{successMsg.total}</p>
            <p style={{ fontSize: 11, color: "#a5d6a7" }}>Ref: {successMsg.ref}</p>
          </div>
          <button onClick={() => setSuccessMsg(null)} style={{ background: "none", border: "none", color: "#81c784", cursor: "pointer", fontSize: 18 }}>✕</button>
        </div>
      )}

      {/* Search */}
      <div style={{ position: "relative" }}>
        <span style={{ position: "absolute", left: 12, top: "50%", transform: "translateY(-50%)", fontSize: 16 }}>🔍</span>
        <input className="inp" placeholder="পণ্য খুঁজুন..." value={search} onChange={e => setSearch(e.target.value)} style={{ paddingLeft: 38 }} />
      </div>

      {/* Product Grid */}
      <div style={{ background: "rgba(255,255,255,.03)", borderRadius: 16, padding: 12, maxHeight: "38vh", overflowY: "auto", border: "1px solid rgba(255,255,255,.07)" }}>
        {loading ? <div style={{ textAlign: "center", padding: 30 }}><div className="spinner" /></div> :
          filtered.length === 0 ? <p style={{ textAlign: "center", padding: 20 }}>কোনো পণ্য পাওয়া যায়নি</p> : (
            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(100px,1fr))", gap: 10 }}>
              {filtered.map(p => (
                <div key={p.pid} className="product-card" onClick={() => openQty(p)}>
                  <img
                    src={`${API_BASE}/uploads/products/${p.image}`}
                    onError={e => e.target.src = "https://placehold.co/80x80/e2e8f0/64748b?text=No+Img"}
                    alt={p.name}
                    style={{ width: 60, height: 60, objectFit: "cover", borderRadius: 10, marginBottom: 6 }}
                  />
                  <p style={{ color: "#334155", fontSize: 11, fontWeight: 700, lineHeight: 1.3, height: 30, overflow: "hidden" }}>{p.name}</p>
                  <div style={{ marginTop: 6, background: "#f1f5f9", borderRadius: 6, padding: "3px 6px", width: "100%", display: "flex", justifyContent: "space-between", fontSize: 10 }}>
                    <span style={{ color: "#1e293b", fontWeight: 700 }}>৳{p.sell_price}</span>
                    <span style={{ color: "#2563eb", fontWeight: 700 }}>{p.quantity}</span>
                  </div>
                </div>
              ))}
            </div>
          )}
      </div>

      {/* Cart */}
      <div className="card">
        <div className="row" style={{ marginBottom: 10 }}>
          <h3>🛒 Cart</h3>
          <span style={{ marginLeft: "auto", background: "rgba(233,30,140,.2)", color: "#f48fb1", borderRadius: 20, padding: "2px 10px", fontSize: 12, fontWeight: 700 }}>{cart.length}</span>
        </div>
        {cart.length === 0 ? <p style={{ textAlign: "center", padding: "16px 0" }}>Cart খালি। উপরে পণ্য যোগ করুন।</p> : (
          <>
            {cart.map(item => (
              <div key={item.pid} style={{ display: "flex", alignItems: "center", gap: 8, padding: "8px 0", borderBottom: "1px solid rgba(255,255,255,.06)" }}>
                <div style={{ flex: 1 }}>
                  <p style={{ color: "#e0e0e0", fontWeight: 600, fontSize: 12 }}>{item.name}</p>
                  <p style={{ fontSize: 11 }}>৳{item.price}</p>
                </div>
                <input type="number" min={1} max={item.max} value={item.qty}
                  onChange={e => updateQty(item.pid, e.target.value)}
                  style={{ width: 50, background: "rgba(255,255,255,.08)", border: "1px solid rgba(255,255,255,.15)", borderRadius: 8, color: "#fff", padding: "5px", textAlign: "center", fontSize: 14, fontWeight: 700 }}
                />
                <span style={{ color: "#fff", fontWeight: 700, minWidth: 50, textAlign: "right" }}>৳{(item.price * item.qty).toFixed(0)}</span>
                <button onClick={() => removeCart(item.pid)} style={{ background: "rgba(244,67,54,.15)", border: "none", color: "#e57373", borderRadius: 8, padding: "6px 8px", cursor: "pointer" }}>🗑</button>
              </div>
            ))}

            <div className="divider" />
            <div style={{ display: "flex", flexDirection: "column", gap: 8, marginTop: 4 }}>
              <input className="inp" placeholder="Customer Name (Optional)" value={custName} onChange={e => setCustName(e.target.value)} />
              <input className="inp" type="tel" placeholder="Mobile No (Optional)" value={custPhone} onChange={e => setCustPhone(e.target.value)} />
              <div className="row">
                <span style={{ color: "rgba(255,255,255,.6)", flex: 1 }}>মোট</span>
                <span style={{ color: "#e91e8c", fontWeight: 800, fontSize: 20 }}>৳{total.toFixed(0)}</span>
              </div>
              <button className="btn btn-primary" onClick={submitSale} disabled={submitting} style={{ padding: 15, fontSize: 15 }}>
                {submitting ? <span className="spinner" /> : <><span>✅</span> Confirm Sale</>}
              </button>
            </div>
          </>
        )}
      </div>

      {/* Qty Modal */}
      {qtyModal && (
        <div style={{ position: "fixed", inset: 0, zIndex: 500, background: "rgba(0,0,0,.7)", display: "flex", alignItems: "center", justifyContent: "center", padding: 20 }}>
          <div style={{ background: "#fff", borderRadius: 24, padding: 24, width: "100%", maxWidth: 300, textAlign: "center", animation: "slideUp .25s ease" }}>
            <img src={`${API_BASE}/uploads/products/${qtyModal.image}`} onError={e => e.target.src = "https://placehold.co/80x80"} style={{ width: 80, height: 80, borderRadius: 16, objectFit: "cover", marginBottom: 12 }} alt="" />
            <p style={{ color: "#1e293b", fontWeight: 700, fontSize: 14, marginBottom: 4 }}>{qtyModal.name}</p>
            <p style={{ color: "#3b82f6", fontSize: 12, marginBottom: 16 }}>Stock: {qtyModal.quantity}</p>
            <label style={{ color: "#64748b", fontSize: 11, fontWeight: 700 }}>Quantity</label>
            <input type="number" min={1} max={qtyModal.quantity} value={qtyVal} onChange={e => setQtyVal(e.target.value)}
              style={{ width: "100%", textAlign: "center", fontSize: 40, fontWeight: 800, color: "#1d4ed8", background: "#eff6ff", border: "2px solid #bfdbfe", borderRadius: 14, padding: 10, marginBottom: 16, outline: "none" }}
              autoFocus onKeyDown={e => e.key === "Enter" && addToCart()}
            />
            <div style={{ display: "flex", gap: 10 }}>
              <button onClick={() => setQtyModal(null)} style={{ flex: 1, padding: 12, background: "#f1f5f9", border: "none", borderRadius: 12, fontWeight: 700, cursor: "pointer", color: "#475569" }}>বাতিল</button>
              <button onClick={addToCart} style={{ flex: 2, padding: 12, background: "#1d4ed8", border: "none", borderRadius: 12, fontWeight: 700, cursor: "pointer", color: "#fff", fontSize: 14 }}>🛒 Cart-এ যোগ</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

// ── BP History ────────────────────────────────────────────────────
function BPHistory({ user }) {
  const [sales, setSales] = useState([]);
  const [loading, setLoading] = useState(true);
  const [invoice, setInvoice] = useState(null);

  useEffect(() => {
    api("bp_history", { shop_id: user.id }).then(res => {
      if (res.success) setSales(res.sales || []);
      setLoading(false);
    });
  }, [user.id]);

  return (
    <div className="screen">
      <div className="card">
        <h3 style={{ marginBottom: 12 }}>📋 বিক্রয়ের ইতিহাস</h3>
        {loading ? <div style={{ textAlign: "center", padding: 30 }}><div className="spinner" /></div> :
          sales.length === 0 ? <p style={{ textAlign: "center", padding: 20 }}>কোনো বিক্রয় নেই</p> :
            sales.map((s, i) => (
              <div key={i} style={{ padding: "10px 0", borderBottom: "1px solid rgba(255,255,255,.05)" }}>
                <div className="row">
                  <div style={{ flex: 1 }}>
                    <p style={{ color: "#3b82f6", fontSize: 11, fontWeight: 700 }}>{s.sale_ref}</p>
                    <p style={{ color: "#e0e0e0", fontWeight: 600, fontSize: 13 }}>{s.c_name || "Walk-in Customer"}</p>
                    <p style={{ fontSize: 11 }}>{fmtDateTime(s.s_date)}</p>
                  </div>
                  <div style={{ textAlign: "right" }}>
                    <p style={{ color: "#4caf50", fontWeight: 800, fontSize: 15 }}>৳{Number(s.total).toFixed(0)}</p>
                    <button onClick={() => setInvoice(s)} style={{ background: "rgba(33,150,243,.15)", border: "none", color: "#64b5f6", borderRadius: 8, padding: "5px 10px", fontSize: 11, cursor: "pointer", fontWeight: 700, marginTop: 4 }}>🖨 Print</button>
                  </div>
                </div>
              </div>
            ))}
      </div>

      {/* Invoice Modal */}
      {invoice && (
        <div style={{ position: "fixed", inset: 0, zIndex: 500, background: "rgba(0,0,0,.8)", display: "flex", alignItems: "center", justifyContent: "center", padding: 16 }}>
          <div style={{ background: "#fff", borderRadius: 20, width: "100%", maxWidth: 320, overflow: "hidden", animation: "slideUp .25s ease" }}>
            <div style={{ background: "#1e293b", padding: "14px 16px", display: "flex", justifyContent: "space-between", alignItems: "center" }}>
              <span style={{ color: "#fff", fontWeight: 700, fontSize: 14 }}>🧾 Thermal Receipt</span>
              <button onClick={() => setInvoice(null)} style={{ background: "none", border: "none", color: "#94a3b8", cursor: "pointer", fontSize: 18 }}>✕</button>
            </div>
            <div id="printReceipt" style={{ padding: 16, fontFamily: "monospace", color: "#000", fontSize: 12 }}>
              <div style={{ textAlign: "center", marginBottom: 10 }}>
                <div style={{ fontSize: 16, fontWeight: "bold", textTransform: "uppercase" }}>{user.shop_name}</div>
                <div style={{ fontSize: 11 }}>BP: {user.full_name}</div>
              </div>
              <div style={{ borderBottom: "1px dashed #000", margin: "8px 0" }} />
              <div style={{ marginBottom: 10, lineHeight: 1.6 }}>
                <div>Ref : <strong>{invoice.sale_ref}</strong></div>
                <div>Date: {fmtDateTime(invoice.s_date)}</div>
                <div>Cust: <strong>{invoice.c_name || "Walk-in"}</strong></div>
                {invoice.c_phone && <div>Phone: {invoice.c_phone}</div>}
              </div>
              <table style={{ width: "100%", borderCollapse: "collapse" }}>
                <thead><tr style={{ borderTop: "1px dashed #000", borderBottom: "1px dashed #000" }}>
                  <th style={{ textAlign: "left", padding: "3px 0" }}>Item</th>
                  <th style={{ textAlign: "center", padding: "3px 0" }}>Qty</th>
                  <th style={{ textAlign: "right", padding: "3px 0" }}>Tk</th>
                </tr></thead>
                <tbody>
                  {(invoice.items || []).map((it, j) => (
                    <tr key={j}>
                      <td style={{ padding: "3px 0", textAlign: "left" }}>{it.name.length > 18 ? it.name.slice(0, 16) + ".." : it.name}</td>
                      <td style={{ textAlign: "center" }}>{it.quantity}</td>
                      <td style={{ textAlign: "right", fontWeight: "bold" }}>{Number(it.total_amount).toFixed(0)}</td>
                    </tr>
                  ))}
                </tbody>
                <tfoot><tr style={{ borderTop: "1px dashed #000", fontWeight: "bold", fontSize: 14 }}>
                  <td colSpan={2} style={{ paddingTop: 6, textAlign: "right" }}>Total:</td>
                  <td style={{ paddingTop: 6, textAlign: "right" }}>৳{Number(invoice.total).toFixed(0)}</td>
                </tr></tfoot>
              </table>
              <div style={{ borderBottom: "1px dashed #000", margin: "8px 0" }} />
              <div style={{ textAlign: "center", fontSize: 11, marginTop: 6 }}>Thank you for shopping!<br />Software generated receipt.</div>
            </div>
            <div style={{ padding: "10px 14px", background: "#f8fafc", display: "flex", gap: 8 }}>
              <button onClick={() => setInvoice(null)} style={{ flex: 1, padding: 11, background: "#e2e8f0", border: "none", borderRadius: 10, fontWeight: 700, cursor: "pointer", color: "#475569" }}>বন্ধ</button>
              <button onClick={() => {
                const w = window.open("", "", "height=600,width=380");
                w.document.write(`<html><head><title>Receipt</title><style>body{font-family:monospace;font-size:12px;padding:8px}</style></head><body>${document.getElementById("printReceipt").innerHTML}</body></html>`);
                w.document.close(); setTimeout(() => w.print(), 200);
              }} style={{ flex: 1, padding: 11, background: "#1d4ed8", border: "none", borderRadius: 10, fontWeight: 700, cursor: "pointer", color: "#fff" }}>🖨 Print</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

// ── BP Stock ──────────────────────────────────────────────────────
function BPStock({ user }) {
  const [stock, setStock] = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api("bp_stock", { shop_id: user.id }).then(res => {
      if (res.success) setStock(res.products || []);
      setLoading(false);
    });
  }, [user.id]);

  return (
    <div className="screen">
      <div className="card" style={{ padding: 0, overflow: "hidden" }}>
        <div style={{ padding: "14px 16px", borderBottom: "1px solid rgba(255,255,255,.07)" }}>
          <h3>📦 আমার Stock</h3>
        </div>
        {loading ? <div style={{ textAlign: "center", padding: 30 }}><div className="spinner" /></div> :
          stock.length === 0 ? <p style={{ textAlign: "center", padding: 24 }}>কোনো stock নেই</p> :
            stock.map((s, i) => (
              <div key={i} style={{ display: "flex", alignItems: "center", gap: 12, padding: "10px 16px", borderBottom: "1px solid rgba(255,255,255,.04)" }}>
                <img src={`${API_BASE}/uploads/products/${s.image}`} onError={e => e.target.src = "https://placehold.co/40x40"} style={{ width: 40, height: 40, borderRadius: 10, objectFit: "cover" }} alt="" />
                <div style={{ flex: 1 }}>
                  <p style={{ color: "#e0e0e0", fontWeight: 600, fontSize: 13 }}>{s.name}</p>
                  <p style={{ fontSize: 11 }}>MRP: ৳{s.sell_price} | {s.item_no}</p>
                </div>
                <span className={`badge ${parseInt(s.quantity) > 3 ? "bg-green" : "bg-red"}`}>{s.quantity}টি</span>
              </div>
            ))}
      </div>
    </div>
  );
}

// ── BP Accounts ───────────────────────────────────────────────────
function BPAccounts({ user, showToast, dashData, onDone }) {
  const [amount, setAmount] = useState("");
  const [pass, setPass] = useState("");
  const [loading, setLoading] = useState(false);
  const [txns, setTxns] = useState([]);

  useEffect(() => {
    api("bp_transactions", { shop_id: user.id }).then(res => {
      if (res.success) setTxns(res.transactions || []);
    });
  }, [user.id]);

  async function doWithdraw() {
    if (!amount || !pass) { showToast("পরিমাণ ও Admin password দিন", "error"); return; }
    setLoading(true);
    const res = await api("bp_withdraw", { shop_id: user.id, amount, admin_password: pass });
    setLoading(false);
    if (res.success) { showToast("✅ Withdraw সফল!"); setAmount(""); setPass(""); onDone(); }
    else showToast(res.error || "Error", "error");
  }

  return (
    <div className="screen" style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      <div className="card" style={{ textAlign: "center" }}>
        <p style={{ fontSize: 12, marginBottom: 4 }}>বর্তমান Balance</p>
        <div style={{ fontSize: 32, fontWeight: 800, color: "#4caf50", marginBottom: 16 }}>
          ৳{Number(dashData?.balance || 0).toFixed(2)}
        </div>
        <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
          <input className="inp" type="number" placeholder="Withdraw পরিমাণ (৳)" value={amount} onChange={e => setAmount(e.target.value)} />
          <input className="inp" type="password" placeholder="Admin Password" value={pass} onChange={e => setPass(e.target.value)} />
          <button className="btn btn-danger" onClick={doWithdraw} disabled={loading}>
            {loading ? <span className="spinner" /> : "💸 Withdraw Request"}
          </button>
        </div>
      </div>

      <div className="card">
        <h3 style={{ marginBottom: 12 }}>Transaction ইতিহাস</h3>
        {txns.length === 0 ? <p style={{ textAlign: "center", padding: 16 }}>কোনো transaction নেই</p> :
          txns.map((t, i) => (
            <div key={i} style={{ display: "flex", justifyContent: "space-between", padding: "8px 0", borderBottom: "1px solid rgba(255,255,255,.05)" }}>
              <div>
                <p style={{ color: "#e0e0e0", fontWeight: 600, fontSize: 13, textTransform: "uppercase" }}>{t.type}</p>
                <p style={{ fontSize: 11 }}>{t.note} · {fmtDate(t.transaction_date)}</p>
              </div>
              <span style={{ color: "#e57373", fontWeight: 700 }}>-৳{Number(t.amount).toFixed(0)}</span>
            </div>
          ))}
      </div>
    </div>
  );
}

// ══════════════════════════════════════════════════════════════════
// 🗺️ ASM APP — persistent session, auto GPS tracking
// ══════════════════════════════════════════════════════════════════
function ASMApp({ user, showToast, onLogout }) {
  const [tab, setTab] = useState("visits");
  const [gps, setGps] = useState(null);
  const [gpsError, setGpsError] = useState(null);
  const [myShops, setMyShops] = useState([]);
  const [todayVisits, setTodayVisits] = useState([]);
  const [activeVisit, setActiveVisit] = useState(() => {
    try { return JSON.parse(localStorage.getItem("sg_active_visit")); } catch { return null; }
  });
  const watchRef = useRef(null);

  // Load shops
  useEffect(() => {
    api("asm_shops", { asm_id: user.id }).then(res => {
      if (res.success) setMyShops(res.shops || []);
    });
    loadVisits();
  }, [user.id]);

  async function loadVisits() {
    const res = await api("asm_visits_today", { asm_id: user.id });
    if (res.success) setTodayVisits(res.visits || []);
  }

  // GPS Watch — runs forever until logout
  useEffect(() => {
    if (!navigator.geolocation) { setGpsError("GPS সাপোর্ট নেই"); return; }
    watchRef.current = navigator.geolocation.watchPosition(
      async (pos) => {
        const loc = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        setGps(loc);
        setGpsError(null);
        await handleGeofence(loc);
      },
      (err) => setGpsError("GPS বন্ধ আছে"),
      { enableHighAccuracy: true, maximumAge: 8000, timeout: 15000 }
    );
    return () => { if (watchRef.current) navigator.geolocation.clearWatch(watchRef.current); };
  }, [myShops, activeVisit]);

  async function handleGeofence(loc) {
    for (const shop of myShops) {
      if (!shop.target_lat || !shop.target_lng) continue;
      const dist = getDistance(loc.lat, loc.lng, parseFloat(shop.target_lat), parseFloat(shop.target_lng));
      const inside = dist <= GEOFENCE_RADIUS;
      const alreadyHere = activeVisit?.shop_id === shop.id;

      if (inside && !alreadyHere) {
        // auto check-in
        const res = await api("asm_checkin", { asm_id: user.id, shop_id: shop.id, lat: loc.lat, lng: loc.lng });
        if (res.success) {
          const v = { visit_id: res.visit_id, shop_id: shop.id, shop_name: shop.shop_name, time_in: nowISO() };
          setActiveVisit(v);
          localStorage.setItem("sg_active_visit", JSON.stringify(v));
          showToast(`✅ Auto Check-In: ${shop.shop_name}`, "success");
          loadVisits();
        }
      } else if (!inside && alreadyHere) {
        // auto check-out
        const res = await api("asm_checkout", { visit_id: activeVisit.visit_id, lat: loc.lat, lng: loc.lng });
        if (res.success) {
          showToast(`🚪 Auto Check-Out: ${activeVisit.shop_name} (${res.duration}মিনিট)`, "info");
          setActiveVisit(null);
          localStorage.removeItem("sg_active_visit");
          loadVisits();
        }
      }
    }
  }

  return (
    <div style={{ paddingBottom: 68 }}>
      {/* Header */}
      <div style={{ background: "linear-gradient(135deg,#0a1628,#0d2040)", padding: "18px 18px 14px", borderBottom: "1px solid rgba(255,255,255,.08)" }}>
        <div className="row">
          <div style={{ flex: 1 }}>
            <p style={{ fontSize: 10, color: "#2196f3", fontWeight: 700, letterSpacing: 1, textTransform: "uppercase" }}>ASM Panel</p>
            <h3 style={{ fontSize: 16 }}>{user.full_name}</h3>
            <p style={{ fontSize: 11 }}>{myShops.length}টি দোকান তদারকি</p>
          </div>
          <div style={{ display: "flex", flexDirection: "column", alignItems: "flex-end", gap: 6 }}>
            {gpsError ? <span className="badge bg-red">📵 GPS বন্ধ</span>
              : activeVisit ? <span className="badge bg-green" style={{ animation: "blink 1.5s infinite" }}>● LIVE ট্র্যাকিং</span>
                : <span className="badge bg-blue">📡 ট্র্যাকিং চালু</span>}
          </div>
          <button onClick={onLogout} style={{ background: "rgba(255,255,255,.08)", border: "none", color: "#ccc", cursor: "pointer", borderRadius: 10, padding: "8px 12px", marginLeft: 8, fontSize: 13, fontWeight: 700 }}>
            লগআউট
          </button>
        </div>

        {/* Active visit banner */}
        {activeVisit && (
          <div style={{ marginTop: 10, background: "rgba(76,175,80,.15)", border: "1px solid rgba(76,175,80,.35)", borderRadius: 12, padding: "10px 14px" }}>
            <p style={{ color: "#81c784", fontWeight: 700, fontSize: 13 }}>
              📍 এখন {activeVisit.shop_name}-এ আছেন
            </p>
            <p style={{ fontSize: 11, color: "#a5d6a7" }}>Check-In: {fmtTime(activeVisit.time_in)}</p>
          </div>
        )}
        {gpsError && (
          <div style={{ marginTop: 10, background: "rgba(244,67,54,.15)", border: "1px solid rgba(244,67,54,.35)", borderRadius: 12, padding: "10px 14px" }}>
            <p style={{ color: "#e57373", fontWeight: 700, fontSize: 13 }}>⚠️ {gpsError} — Auto tracking বন্ধ আছে</p>
          </div>
        )}
      </div>

      {/* Tabs */}
      <div style={{ display: "flex", gap: 6, padding: "12px 14px 0", background: "rgba(255,255,255,.03)", borderBottom: "1px solid rgba(255,255,255,.07)" }}>
        {[
          { key: "visits", icon: "📍", label: "ভিজিট" },
          { key: "shops", icon: "🏪", label: "দোকান" },
          { key: "reports", icon: "📊", label: "রিপোর্ট" },
        ].map(t => (
          <button key={t.key} onClick={() => setTab(t.key)} style={{
            flex: 1, padding: "8px 4px",
            background: tab === t.key ? "rgba(33,150,243,.18)" : "transparent",
            border: tab === t.key ? "1px solid rgba(33,150,243,.4)" : "1px solid transparent",
            borderRadius: 10, color: tab === t.key ? "#2196f3" : "rgba(255,255,255,.45)",
            cursor: "pointer", fontSize: 12, fontWeight: 700, display: "flex", flexDirection: "column", alignItems: "center", gap: 2
          }}>
            <span style={{ fontSize: 16 }}>{t.icon}</span>
            <span>{t.label}</span>
          </button>
        ))}
      </div>

      <div style={{ padding: "14px 14px 0" }}>
        {tab === "visits" && <ASMVisits user={user} showToast={showToast} myShops={myShops} todayVisits={todayVisits} gps={gps} onRefresh={loadVisits} />}
        {tab === "shops" && <ASMShops myShops={myShops} todayVisits={todayVisits} gps={gps} activeVisit={activeVisit} />}
        {tab === "reports" && <ASMReports user={user} myShops={myShops} />}
      </div>
    </div>
  );
}

// ── ASM Visits ────────────────────────────────────────────────────
function ASMVisits({ user, showToast, myShops, todayVisits, gps, onRefresh }) {
  const [selShop, setSelShop] = useState("");
  const [timeIn, setTimeIn] = useState("");
  const [timeOut, setTimeOut] = useState("");
  const [loading, setLoading] = useState(false);

  async function addManual() {
    if (!selShop || !timeIn) { showToast("দোকান ও সময় দিন", "error"); return; }
    setLoading(true);
    const res = await api("asm_manual_visit", { asm_id: user.id, shop_id: selShop, time_in: timeIn, time_out: timeOut || null, lat: gps?.lat || null, lng: gps?.lng || null });
    setLoading(false);
    if (res.success) {
      const s = myShops.find(x => x.id === parseInt(selShop));
      showToast(`✅ Manual ভিজিট যোগ: ${s?.shop_name}`);
      setSelShop(""); setTimeIn(""); setTimeOut("");
      onRefresh();
    } else showToast(res.error || "Error", "error");
  }

  return (
    <div className="screen" style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      {/* GPS Status */}
      <div className="card" style={{ borderColor: gps ? "rgba(33,150,243,.35)" : "rgba(255,193,7,.3)" }}>
        <div className="row">
          <span style={{ fontSize: 26 }}>{gps ? "🛰️" : "📵"}</span>
          <div className="flex1">
            <h3 style={{ fontSize: 14 }}>Auto Location Tracking</h3>
            {gps ? <p style={{ color: "#81c784" }}>Active · {gps.lat.toFixed(5)}, {gps.lng.toFixed(5)}</p>
              : <p style={{ color: "#ffd54f" }}>GPS বন্ধ — Manual ভিজিট করুন</p>}
          </div>
        </div>
      </div>

      {/* Today's visits */}
      <div className="card">
        <h3 style={{ marginBottom: 12 }}>আজকের ভিজিট ({todayVisits.length}টি)</h3>
        {todayVisits.length === 0 ? <p style={{ textAlign: "center", padding: 16 }}>আজ কোনো ভিজিট নেই</p> :
          todayVisits.map((v, i) => {
            const dur = v.time_out ? Math.round((new Date(v.time_out) - new Date(v.time_in)) / 60000) : null;
            return (
              <div key={i} style={{ padding: "10px 0", borderBottom: "1px solid rgba(255,255,255,.05)" }}>
                <div className="row">
                  <div style={{ flex: 1 }}>
                    <p style={{ color: "#fff", fontWeight: 700, fontSize: 13 }}>{v.shop_name || `Shop #${v.shop_id}`}</p>
                    <p style={{ fontSize: 11 }}>{v.shop_address}</p>
                    <p style={{ fontSize: 11 }}>{fmtTime(v.time_in)} → {fmtTime(v.time_out)} {v.is_manual == 1 ? "· Manual" : "· Auto GPS"}</p>
                  </div>
                  <span className={`badge ${v.time_out ? "bg-blue" : "bg-green"}`} style={{ animation: !v.time_out ? "blink 1.5s infinite" : "none" }}>
                    {v.time_out ? `${dur}মি` : "চলছে ●"}
                  </span>
                </div>
              </div>
            );
          })}
      </div>

      {/* Manual add */}
      <div className="card">
        <h3 style={{ marginBottom: 12 }}>➕ Manual ভিজিট</h3>
        <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
          <div>
            <label>দোকান</label>
            <select className="inp" value={selShop} onChange={e => setSelShop(e.target.value)}>
              <option value="">দোকান বেছে নিন...</option>
              {myShops.map(s => <option key={s.id} value={s.id}>{s.shop_name}</option>)}
            </select>
          </div>
          <div className="row">
            <div className="flex1">
              <label>প্রবেশের সময়</label>
              <input type="time" className="inp" value={timeIn} onChange={e => setTimeIn(e.target.value)} />
            </div>
            <div className="flex1">
              <label>বের হওয়ার সময়</label>
              <input type="time" className="inp" value={timeOut} onChange={e => setTimeOut(e.target.value)} />
            </div>
          </div>
          <button className="btn btn-blue" onClick={addManual} disabled={loading}>
            {loading ? <span className="spinner" /> : "✅ ভিজিট Save করুন"}
          </button>
        </div>
      </div>
    </div>
  );
}

// ── ASM Shops ─────────────────────────────────────────────────────
function ASMShops({ myShops, todayVisits, gps, activeVisit }) {
  return (
    <div className="screen" style={{ display: "flex", flexDirection: "column", gap: 12 }}>
      <p style={{ color: "rgba(255,255,255,.5)", fontSize: 13 }}>মোট {myShops.length}টি দোকান</p>
      {myShops.map(shop => {
        const visits = todayVisits.filter(v => v.shop_id == shop.id);
        const isHere = activeVisit?.shop_id === shop.id;
        const lastVisit = visits[visits.length - 1];
        const dist = gps && shop.target_lat ? Math.round(getDistance(gps.lat, gps.lng, parseFloat(shop.target_lat), parseFloat(shop.target_lng))) : null;

        return (
          <div key={shop.id} className="card" style={{ borderColor: isHere ? "rgba(76,175,80,.5)" : "rgba(255,255,255,.08)" }}>
            <div className="row" style={{ marginBottom: 8 }}>
              <div style={{ flex: 1 }}>
                <p style={{ color: "#fff", fontWeight: 700 }}>{shop.shop_name}</p>
                <p style={{ fontSize: 11 }}>{shop.full_name}</p>
              </div>
              {isHere && <span className="badge bg-green" style={{ animation: "blink 1.5s infinite" }}>● এখানে</span>}
              {!isHere && visits.length > 0 && <span className="badge bg-blue">{visits.length}× ভিজিট</span>}
              {!isHere && visits.length === 0 && <span className="badge bg-red">ভিজিট নেই</span>}
            </div>
            <p style={{ fontSize: 11, marginBottom: 6 }}>📍 {shop.address}</p>
            {dist !== null && (
              <p style={{ fontSize: 11, color: dist < GEOFENCE_RADIUS ? "#81c784" : "rgba(255,255,255,.4)" }}>
                {dist < GEOFENCE_RADIUS ? `✅ এই দোকানের কাছে (${dist}m)` : `🗺️ ${dist}m দূরে`}
              </p>
            )}
            {!shop.target_lat && <p style={{ fontSize: 11, color: "#ffd54f", marginTop: 4 }}>⚠️ GPS Location set করা নেই</p>}
            {lastVisit && (
              <div style={{ marginTop: 8, background: "rgba(255,255,255,.04)", borderRadius: 8, padding: "6px 10px" }}>
                <p style={{ fontSize: 11 }}>শেষ ভিজিট: {fmtTime(lastVisit.time_in)} → {fmtTime(lastVisit.time_out)}</p>
              </div>
            )}
          </div>
        );
      })}
    </div>
  );
}

// ── ASM Reports ───────────────────────────────────────────────────
function ASMReports({ user, myShops }) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api("asm_report", { asm_id: user.id }).then(res => {
      if (res.success) setData(res);
      setLoading(false);
    });
  }, [user.id]);

  if (loading) return <div style={{ textAlign: "center", padding: 40 }}><div className="spinner" /></div>;

  const stats = [
    { label: "আজ ভিজিট", value: data?.today_visits || 0, icon: "📍", color: "#2196f3" },
    { label: "দোকান কভার", value: `${data?.shops_covered || 0}/${myShops.length}`, icon: "🏪", color: "#4caf50" },
    { label: "মোট সময়", value: `${data?.total_minutes || 0}মি`, icon: "⏱", color: "#ff9800" },
    { label: "মোট ভিজিট", value: data?.total_visits || 0, icon: "📊", color: "#9c27b0" },
  ];

  return (
    <div className="screen" style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10 }}>
        {stats.map(s => (
          <div key={s.label} className="card" style={{ textAlign: "center", padding: "16px 12px" }}>
            <div style={{ fontSize: 26, marginBottom: 4 }}>{s.icon}</div>
            <div style={{ fontSize: 26, fontWeight: 800, color: s.color }}>{s.value}</div>
            <p style={{ fontSize: 11, marginTop: 2 }}>{s.label}</p>
          </div>
        ))}
      </div>

      <div className="card">
        <h3 style={{ marginBottom: 12 }}>আজকের ভিজিট বিস্তারিত</h3>
        {(data?.today_detail || []).length === 0 ? <p style={{ textAlign: "center", padding: 16 }}>আজ কোনো ভিজিট নেই</p> :
          (data.today_detail || []).map((v, i) => {
            const dur = v.time_out ? Math.round((new Date(v.time_out) - new Date(v.time_in)) / 60000) : null;
            return (
              <div key={i} style={{ padding: "10px 0", borderBottom: "1px solid rgba(255,255,255,.05)" }}>
                <div className="row">
                  <div style={{ flex: 1 }}>
                    <p style={{ color: "#fff", fontWeight: 700, fontSize: 13 }}>{v.shop_name}</p>
                    <p style={{ fontSize: 11 }}>{fmtTime(v.time_in)} → {fmtTime(v.time_out)}</p>
                  </div>
                  <div style={{ textAlign: "right" }}>
                    <span className={`badge ${v.time_out ? "bg-blue" : "bg-green"}`}>{dur ? `${dur}মিনিট` : "চলছে"}</span>
                    <p style={{ fontSize: 10, marginTop: 3, color: "rgba(255,255,255,.4)" }}>{v.is_manual == 1 ? "Manual" : "Auto GPS"}</p>
                  </div>
                </div>
              </div>
            );
          })}
      </div>
    </div>
  );
}
