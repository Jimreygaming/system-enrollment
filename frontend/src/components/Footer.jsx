export default function Footer() {
  return (
    <footer className="site-footer">
      <div className="container" style={{ maxWidth: "var(--container)" }}>
        © {new Date().getFullYear()} Your Enrollment System — All rights
        reserved.
      </div>
    </footer>
  );
}
