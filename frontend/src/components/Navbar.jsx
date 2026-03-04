import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";
import { getSession, logout } from "../services/api";

export default function Navbar() {
  const [open, setOpen] = useState(false);
  const [user, setUser] = useState(null);
  const navigate = useNavigate();
  const location = useLocation();

  // close menu on route change or resize
  useEffect(() => {
    const handler = () => setOpen(false);
    window.addEventListener("resize", handler);
    return () => window.removeEventListener("resize", handler);
  }, []);

  useEffect(() => {
    let mounted = true;
    const loadSession = async () => {
      try {
        const res = await getSession();
        if (!mounted) return;
        setUser(res?.data?.data?.user || null);
      } catch {
        if (!mounted) return;
        setUser(null);
      }
    };
    loadSession();
    return () => {
      mounted = false;
    };
  }, [location.pathname]);

  const handleLogout = async () => {
    try {
      await logout();
    } catch {
      // Ignore UI-only error here and force local logout navigation.
    }
    setUser(null);
    setOpen(false);
    navigate("/login");
  };

  return (
    <header className="navbar">
      <div className="brand">
        <img src="/assets/logo.png" alt="logo" className="logo" />
        <div style={{ lineHeight: 1 }}>
          <div style={{ fontWeight: 700 }}>Enrollment System</div>
          <div style={{ fontSize: 12, opacity: 0.85 }}>Senior High</div>
        </div>
      </div>

      <nav>
        <button
          className="nav-toggle"
          onClick={() => setOpen(!open)}
          aria-label="Toggle navigation"
        >
          ☰
        </button>
        <div className={`nav-links ${open ? "show" : ""}`}>
          {!user && (
            <Link to="/login" onClick={() => setOpen(false)}>
              Login
            </Link>
          )}
          <Link to="/home" onClick={() => setOpen(false)}>
            Home
          </Link>
          {user?.role === "student" && (
            <>
              <Link to="/enroll" onClick={() => setOpen(false)}>
                Enroll
              </Link>
              <Link to="/me" onClick={() => setOpen(false)}>
                Me
              </Link>
            </>
          )}
          {user?.role === "teacher" && (
            <Link to="/monitor" onClick={() => setOpen(false)}>
              Monitor
            </Link>
          )}
          {user?.role === "admin" && (
            <Link to="/admin" onClick={() => setOpen(false)}>
              Admin
            </Link>
          )}
          {user && (
            <button className="nav-logout" onClick={handleLogout}>
              Logout
            </button>
          )}
        </div>
      </nav>
    </header>
  );
}
