import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { LogIn, UserPlus } from "lucide-react";
import {
  login,
  registerStudent,
  sendRegistrationCode,
  setAdminCsrfToken,
  verifyRegistrationCode,
} from "../services/api";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";

function destinationByRole(role) {
  if (role === "admin") return "/admin";
  if (role === "teacher") return "/monitor";
  return "/home";
}

function isValidComEmail(value) {
  const email = value.trim().toLowerCase();
  if (!email) return false;
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return emailRegex.test(email) && email.endsWith(".com");
}

export default function Login() {
  const navigate = useNavigate();
  const [mode, setMode] = useState("login");

  const [loginForm, setLoginForm] = useState({
    role: "student",
    identifier: "",
    password: "",
  });
  const [registerForm, setRegisterForm] = useState({
    first_name: "",
    last_name: "",
    email: "",
    code: "",
    password: "",
    confirm_password: "",
  });

  const [loadingLogin, setLoadingLogin] = useState(false);
  const [loadingRegister, setLoadingRegister] = useState(false);
  const [loadingSendCode, setLoadingSendCode] = useState(false);
  const [loadingVerifyCode, setLoadingVerifyCode] = useState(false);

  const [loginError, setLoginError] = useState("");
  const [registerError, setRegisterError] = useState("");
  const [registerNotice, setRegisterNotice] = useState("");

  const [codeSent, setCodeSent] = useState(false);
  const [codeVerified, setCodeVerified] = useState(false);
  const [verifiedEmail, setVerifiedEmail] = useState("");

  const onLoginChange = (name, value) => {
    setLoginForm((prev) => ({ ...prev, [name]: value }));
    setLoginError("");
  };

  const onRegisterChange = (name, value) => {
    setRegisterForm((prev) => {
      const next = { ...prev, [name]: value };
      if (name === "email") {
        next.code = "";
      }
      return next;
    });
    setRegisterError("");
    setRegisterNotice("");
    if (name === "email") {
      setCodeSent(false);
      setCodeVerified(false);
      setVerifiedEmail("");
    }
  };

  const handleLogin = async (e) => {
    e.preventDefault();
    setLoadingLogin(true);
    setLoginError("");

    try {
      const payload = {
        role: loginForm.role,
        identifier: loginForm.identifier.trim(),
        password: loginForm.password,
      };
      const res = await login(payload);
      const token = res?.data?.data?.csrf_token;
      const role = res?.data?.data?.user?.role || loginForm.role;
      if (token) {
        setAdminCsrfToken(token);
      }
      navigate(destinationByRole(role));
    } catch (err) {
      console.error(err);
      setLoginError(err?.response?.data?.error || "Login failed");
    } finally {
      setLoadingLogin(false);
    }
  };

  const handleSendCode = async () => {
    const email = registerForm.email.trim().toLowerCase();
    setRegisterError("");
    setRegisterNotice("");

    if (!isValidComEmail(email)) {
      setRegisterError("Enter a valid .com email first.");
      return;
    }

    setLoadingSendCode(true);
    try {
      const res = await sendRegistrationCode({ email });
      setCodeSent(true);
      setCodeVerified(false);
      setVerifiedEmail("");
      setRegisterNotice(res?.data?.message || "Verification code sent to your email.");
    } catch (err) {
      console.error(err);
      setRegisterError(err?.response?.data?.error || "Failed to send verification code.");
    } finally {
      setLoadingSendCode(false);
    }
  };

  const handleVerifyCode = async () => {
    const email = registerForm.email.trim().toLowerCase();
    const code = registerForm.code.trim();

    setRegisterError("");
    setRegisterNotice("");

    if (!isValidComEmail(email)) {
      setRegisterError("Enter a valid .com email.");
      return;
    }
    if (!/^\d{6}$/.test(code)) {
      setRegisterError("Enter the 6-digit verification code.");
      return;
    }

    setLoadingVerifyCode(true);
    try {
      const res = await verifyRegistrationCode({ email, code });
      setCodeVerified(true);
      setVerifiedEmail(email);
      setRegisterNotice(res?.data?.message || "Email verified.");
    } catch (err) {
      console.error(err);
      setRegisterError(err?.response?.data?.error || "Failed to verify code.");
      setCodeVerified(false);
    } finally {
      setLoadingVerifyCode(false);
    }
  };

  const handleRegister = async (e) => {
    e.preventDefault();
    setLoadingRegister(true);
    setRegisterError("");
    setRegisterNotice("");

    try {
      const email = registerForm.email.trim().toLowerCase();
      if (!codeVerified || verifiedEmail !== email) {
        setRegisterError("Please verify your email code first.");
        return;
      }

      const payload = {
        first_name: registerForm.first_name.trim(),
        last_name: registerForm.last_name.trim(),
        email,
        password: registerForm.password,
        confirm_password: registerForm.confirm_password,
      };

      const res = await registerStudent(payload);
      const token = res?.data?.data?.csrf_token;
      if (token) {
        setAdminCsrfToken(token);
      }
      navigate("/home");
    } catch (err) {
      console.error(err);
      setRegisterError(err?.response?.data?.error || "Registration failed");
    } finally {
      setLoadingRegister(false);
    }
  };

  return (
    <div className="container">
      <Card className="mx-auto max-w-xl">
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            {mode === "login" ? <LogIn className="h-5 w-5" /> : <UserPlus className="h-5 w-5" />}
            {mode === "login" ? "Login" : "Student Registration"}
          </CardTitle>
        </CardHeader>

        <CardContent className="space-y-4">
          {mode === "login" ? (
            <>
              {loginError && (
                <Alert variant="destructive">
                  <AlertTitle>Login Error</AlertTitle>
                  <AlertDescription>{loginError}</AlertDescription>
                </Alert>
              )}

              <form onSubmit={handleLogin} className="space-y-3">
                <div>
                  <label className="mb-1 block text-sm font-medium">Role</label>
                  <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-sm"
                    value={loginForm.role}
                    onChange={(e) => onLoginChange("role", e.target.value)}
                  >
                    <option value="student">Student</option>
                    <option value="teacher">Teacher</option>
                    <option value="admin">Admin</option>
                  </select>
                </div>

                <div>
                  <label className="mb-1 block text-sm font-medium">
                    {loginForm.role === "admin" ? "Username" : "Email"}
                  </label>
                  <Input
                    value={loginForm.identifier}
                    onChange={(e) => onLoginChange("identifier", e.target.value)}
                    placeholder={loginForm.role === "admin" ? "Enter username" : "name@example.com"}
                    required
                  />
                </div>

                <div>
                  <label className="mb-1 block text-sm font-medium">Password</label>
                  <Input
                    type="password"
                    value={loginForm.password}
                    onChange={(e) => onLoginChange("password", e.target.value)}
                    placeholder="Enter password"
                    required
                  />
                </div>

                <Button type="submit" className="w-full" disabled={loadingLogin}>
                  {loadingLogin ? "Signing in..." : "Sign in"}
                </Button>
              </form>

              <p className="text-center text-sm text-muted-foreground">
                Don't have an account?{" "}
                <button
                  type="button"
                  className="font-medium text-primary underline"
                  onClick={() => {
                    setMode("register");
                    setLoginError("");
                  }}
                >
                  Register
                </button>
              </p>
            </>
          ) : (
            <>
              {registerError && (
                <Alert variant="destructive">
                  <AlertTitle>Registration Error</AlertTitle>
                  <AlertDescription>{registerError}</AlertDescription>
                </Alert>
              )}
              {registerNotice && (
                <Alert>
                  <AlertTitle>Notice</AlertTitle>
                  <AlertDescription>{registerNotice}</AlertDescription>
                </Alert>
              )}

              <form onSubmit={handleRegister} className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-sm font-medium">First name</label>
                    <Input
                      value={registerForm.first_name}
                      onChange={(e) => onRegisterChange("first_name", e.target.value)}
                      required
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-sm font-medium">Last name</label>
                    <Input
                      value={registerForm.last_name}
                      onChange={(e) => onRegisterChange("last_name", e.target.value)}
                      required
                    />
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-sm font-medium">Email (.com only)</label>
                  <div className="flex gap-2">
                    <Input
                      type="email"
                      value={registerForm.email}
                      onChange={(e) => onRegisterChange("email", e.target.value)}
                      placeholder="name@gmail.com"
                      required
                    />
                    <Button
                      type="button"
                      variant={codeVerified ? "secondary" : "outline"}
                      onClick={handleSendCode}
                      disabled={loadingSendCode || !isValidComEmail(registerForm.email)}
                    >
                      {loadingSendCode ? "Sending..." : "Verify"}
                    </Button>
                  </div>
                </div>

                {codeSent && (
                  <div>
                    <label className="mb-1 block text-sm font-medium">Verification code</label>
                    <div className="flex gap-2">
                      <Input
                        value={registerForm.code}
                        onChange={(e) => onRegisterChange("code", e.target.value)}
                        placeholder="Enter 6-digit code"
                        maxLength={6}
                        required
                      />
                      <Button
                        type="button"
                        variant={codeVerified ? "secondary" : "outline"}
                        onClick={handleVerifyCode}
                        disabled={loadingVerifyCode || registerForm.code.trim().length !== 6}
                      >
                        {loadingVerifyCode
                          ? "Checking..."
                          : codeVerified
                            ? "Verified"
                            : "Check Code"}
                      </Button>
                    </div>
                  </div>
                )}

                <div>
                  <label className="mb-1 block text-sm font-medium">Password</label>
                  <Input
                    type="password"
                    value={registerForm.password}
                    onChange={(e) => onRegisterChange("password", e.target.value)}
                    placeholder="At least 8 characters"
                    required
                  />
                </div>

                <div>
                  <label className="mb-1 block text-sm font-medium">Confirm password</label>
                  <Input
                    type="password"
                    value={registerForm.confirm_password}
                    onChange={(e) => onRegisterChange("confirm_password", e.target.value)}
                    required
                  />
                </div>

                <Button
                  type="submit"
                  className="w-full"
                  disabled={loadingRegister || !codeVerified}
                >
                  {loadingRegister ? "Creating account..." : "Create Student Account"}
                </Button>
              </form>

              <p className="text-center text-sm text-muted-foreground">
                Already have an account?{" "}
                <button
                  type="button"
                  className="font-medium text-primary underline"
                  onClick={() => {
                    setMode("login");
                    setRegisterError("");
                    setRegisterNotice("");
                  }}
                >
                  Login
                </button>
              </p>
            </>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
