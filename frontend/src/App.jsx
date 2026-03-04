import { BrowserRouter as Router, Navigate, Route, Routes } from "react-router-dom";
import Home from "./pages/Home";
import Enroll from "./pages/Enroll";
import Admin from "./pages/Admin";
import Navbar from "./components/Navbar";
import Footer from "./components/Footer";
import Login from "./pages/Login";
import Me from "./pages/Me";
import VerifyEmail from "./pages/VerifyEmail";
import VerifyAccount from "./pages/VerifyAccount";

function App() {
  return (
    <Router>
      <div className="app-root">
        <Navbar />
        <div style={{ flex: 1 }}>
          <Routes>
            <Route path="/" element={<Navigate to="/home" replace />} />
            <Route path="/home" element={<Home />} />
            <Route path="/login" element={<Login />} />
            <Route path="/me" element={<Me />} />
            <Route path="/dashboard" element={<Navigate to="/home" replace />} />
            <Route path="/enroll" element={<Enroll />} />
            <Route path="/admin" element={<Admin />} />
            <Route path="/monitor" element={<Admin />} />
            <Route path="/admin/login" element={<Navigate to="/login" replace />} />
            <Route path="/verify-email" element={<VerifyEmail />} />
            <Route path="/verify-account" element={<VerifyAccount />} />
          </Routes>
        </div>
        <Footer />
      </div>
    </Router>
  );
}

export default App;
