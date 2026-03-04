import { useEffect, useMemo, useRef, useState } from "react";
import { ImagePlus, Search, Upload } from "lucide-react";
import { useNavigate } from "react-router-dom";
import {
  createEnrollmentWithPhoto,
  getSession,
  resendVerificationEmail,
  trackEnrollment,
} from "../services/api";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";

const MAX_PHOTO_SIZE = 2 * 1024 * 1024;
const ALLOWED_PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"];

function validateForm(form, photoFile) {
  const errors = {};
  const firstName = form.first_name.trim();
  const lastName = form.last_name.trim();
  const email = form.email.trim();

  if (!firstName) {
    errors.first_name = "First name is required.";
  } else if (firstName.length < 2) {
    errors.first_name = "First name must be at least 2 characters.";
  }

  if (!lastName) {
    errors.last_name = "Last name is required.";
  } else if (lastName.length < 2) {
    errors.last_name = "Last name must be at least 2 characters.";
  }

  if (!email) {
    errors.email = "Email is required.";
  } else {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
      errors.email = "Enter a valid email address.";
    }
  }

  if (!form.strand) {
    errors.strand = "Please select a strand.";
  }

  if (photoFile) {
    if (!ALLOWED_PHOTO_TYPES.includes(photoFile.type)) {
      errors.photo = "Only JPG, PNG, and WEBP files are allowed.";
    } else if (photoFile.size > MAX_PHOTO_SIZE) {
      errors.photo = "Photo must be 2MB or less.";
    }
  }

  return errors;
}

function FieldError({ message }) {
  if (!message) return null;
  return <p className="mt-1 text-xs text-destructive">{message}</p>;
}

function statusBadgeVariant(status) {
  if (status === "approved") return "default";
  if (status === "rejected") return "destructive";
  return "secondary";
}

export default function Enroll() {
  const navigate = useNavigate();
  const [form, setForm] = useState({
    first_name: "",
    last_name: "",
    email: "",
    strand: "",
  });
  const [sessionUser, setSessionUser] = useState(null);
  const [sessionReady, setSessionReady] = useState(false);
  const [accountVerified, setAccountVerified] = useState(false);
  const [photoFile, setPhotoFile] = useState(null);
  const [previewUrl, setPreviewUrl] = useState(null);
  const [errors, setErrors] = useState({});
  const [loading, setLoading] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const [trackerForm, setTrackerForm] = useState({
    email: "",
    last_name: "",
    reference_code: "",
  });
  const [trackerLoading, setTrackerLoading] = useState(false);
  const [trackerError, setTrackerError] = useState("");
  const [trackerResult, setTrackerResult] = useState(null);
  const [resendLoading, setResendLoading] = useState(false);
  const [resendMessage, setResendMessage] = useState("");

  const fileInputRef = useRef(null);

  const isFormValid = useMemo(
    () => Object.keys(validateForm(form, photoFile)).length === 0,
    [form, photoFile],
  );

  useEffect(() => {
    return () => {
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
      }
    };
  }, [previewUrl]);

  useEffect(() => {
    const init = async () => {
      try {
        const res = await getSession();
        const user = res?.data?.data?.user;
        if (!user) {
          navigate("/login");
          return;
        }

        if (user.role === "admin") {
          navigate("/admin");
          return;
        }
        if (user.role === "teacher") {
          navigate("/monitor");
          return;
        }

        setSessionUser(user);
        setAccountVerified(user.email_verified === true);
        setForm((prev) => ({
          ...prev,
          first_name: user.first_name || prev.first_name,
          last_name: user.last_name || prev.last_name,
          email: user.email || prev.email,
        }));
        setTrackerForm((prev) => ({
          ...prev,
          email: user.email || prev.email,
          last_name: user.last_name || prev.last_name,
          reference_code: prev.reference_code || "",
        }));
        setSessionReady(true);
      } catch (err) {
        console.error(err);
        navigate("/login");
      }
    };
    init();
  }, [navigate]);

  const setField = (name, value) => {
    setForm((prev) => ({ ...prev, [name]: value }));
    setFeedback(null);
    setErrors((prev) => {
      if (!prev[name]) return prev;
      const next = { ...prev };
      delete next[name];
      return next;
    });
  };

  const handleFileChange = (e) => {
    const file = e.target.files[0];
    setFeedback(null);

    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
      setPreviewUrl(null);
    }

    if (!file) {
      setPhotoFile(null);
      setErrors((prev) => {
        const next = { ...prev };
        delete next.photo;
        return next;
      });
      return;
    }

    setPhotoFile(file);
    setPreviewUrl(URL.createObjectURL(file));
  };

  const clearForm = () => {
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
    }
    setForm({
      first_name: sessionUser?.first_name || "",
      last_name: sessionUser?.last_name || "",
      email: sessionUser?.email || "",
      strand: "",
    });
    setPhotoFile(null);
    setPreviewUrl(null);
    setErrors({});
    if (fileInputRef.current) fileInputRef.current.value = "";
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFeedback(null);

    const validationErrors = validateForm(form, photoFile);
    setErrors(validationErrors);
    if (Object.keys(validationErrors).length > 0) return;
    if (!accountVerified) {
      setFeedback({
        type: "error",
        text: "Please verify your account email before submitting enrollment.",
      });
      return;
    }

    setLoading(true);
    try {
      const fd = new FormData();
      fd.append("first_name", form.first_name.trim());
      fd.append("last_name", form.last_name.trim());
      fd.append("email", form.email.trim());
      fd.append("strand", form.strand);
      if (photoFile) fd.append("photo", photoFile);

      const response = await createEnrollmentWithPhoto(fd);
      const sent = response?.data?.data?.verification_sent === true;
      const referenceCode = response?.data?.data?.reference_code || "";
      setFeedback({
        type: "success",
        text: sent
          ? `Enrollment submitted. Your reference code is ${referenceCode}. Check your email to verify your enrollment before approval.`
          : `Enrollment submitted. Your reference code is ${referenceCode}. Verification email could not be sent. Please use the tracker below and click Resend Verification Email.`,
      });
      setTrackerForm((prev) => ({
        ...prev,
        email: form.email,
        last_name: form.last_name,
        reference_code: referenceCode,
      }));
      clearForm();
    } catch (err) {
      console.error(err);
      const errorMessage = err?.response?.data?.error || "Failed to submit enrollment.";
      const existing = err?.response?.data?.existing;
      if (existing?.status) {
        setFeedback({
          type: "error",
          text: `${errorMessage} Current status: ${existing.status}.`,
        });
      } else {
        setFeedback({ type: "error", text: errorMessage });
      }
    } finally {
      setLoading(false);
    }
  };

  const handleTrack = async (e) => {
    e.preventDefault();
    setTrackerError("");
    setResendMessage("");
    setTrackerResult(null);
    setTrackerLoading(true);

    try {
      const referenceCode = (trackerForm.reference_code || "").trim().toUpperCase();
      const email = trackerForm.email.trim();
      const lastName = trackerForm.last_name.trim();

      if (!referenceCode && (!email || !lastName)) {
        setTrackerError("Provide reference code or email + last name.");
        return;
      }

      const response = await trackEnrollment({
        email,
        last_name: lastName,
        reference_code: referenceCode,
      });
      const payload = response?.data?.data || null;
      if (payload?.found === false) {
        setTrackerResult(null);
        setTrackerError("Unable to find enrollment. Check your reference code or email + last name.");
        return;
      }
      setTrackerResult(payload);
    } catch (err) {
      console.error(err);
      setTrackerError(
        err?.response?.data?.error ||
          "Unable to find enrollment. Check your reference code or email + last name.",
      );
    } finally {
      setTrackerLoading(false);
    }
  };

  const handleResendVerification = async () => {
    setResendLoading(true);
    setTrackerError("");
    setResendMessage("");

    try {
      if ((trackerForm.reference_code || "").trim() !== "") {
        setTrackerError("Resend requires email + last name. Clear reference code first.");
        return;
      }
      const response = await resendVerificationEmail({
        email: trackerForm.email.trim(),
        last_name: trackerForm.last_name.trim(),
      });
      setResendMessage(response?.data?.message || "Verification email sent.");
    } catch (err) {
      console.error(err);
      setTrackerError(err?.response?.data?.error || "Failed to resend verification email.");
    } finally {
      setResendLoading(false);
    }
  };

  if (!sessionReady) {
    return (
      <div className="container">
        <Card className="mx-auto max-w-3xl">
          <CardContent className="p-6 text-sm text-muted-foreground">
            Loading enrollment page...
          </CardContent>
        </Card>
      </div>
    );
  }

  return (
    <div className="container space-y-5">
      <Card className="mx-auto max-w-3xl">
        <CardHeader>
          <CardTitle className="text-center text-2xl">Enrollment Form</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {feedback?.type === "success" && (
            <Alert>
              <AlertTitle>Success</AlertTitle>
              <AlertDescription>{feedback.text}</AlertDescription>
            </Alert>
          )}
          {feedback?.type === "error" && (
            <Alert variant="destructive">
              <AlertTitle>Error</AlertTitle>
              <AlertDescription>{feedback.text}</AlertDescription>
            </Alert>
          )}
          {!accountVerified && (
            <Alert variant="destructive">
              <AlertTitle>Email Verification Required</AlertTitle>
              <AlertDescription>
                Verify your account email from your inbox before submitting enrollment.
              </AlertDescription>
            </Alert>
          )}

          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label className="mb-1 block text-sm font-medium">First name</label>
                <Input
                  name="first_name"
                  value={form.first_name}
                  onChange={(e) => setField("first_name", e.target.value)}
                  placeholder="Enter first name"
                />
                <FieldError message={errors.first_name} />
              </div>

              <div>
                <label className="mb-1 block text-sm font-medium">Last name</label>
                <Input
                  name="last_name"
                  value={form.last_name}
                  onChange={(e) => setField("last_name", e.target.value)}
                  placeholder="Enter last name"
                />
                <FieldError message={errors.last_name} />
              </div>
            </div>

            <div>
              <label className="mb-1 block text-sm font-medium">Email address</label>
                <Input
                  name="email"
                  type="email"
                  value={form.email}
                  readOnly
                  disabled
                  placeholder="name@example.com"
                />
              <FieldError message={errors.email} />
            </div>

            <div>
              <label className="mb-1 block text-sm font-medium">Strand</label>
              <select
                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-sm"
                name="strand"
                value={form.strand}
                onChange={(e) => setField("strand", e.target.value)}
              >
                <option value="">Select Strand</option>
                <option value="STEM">STEM</option>
                <option value="ABM">ABM</option>
                <option value="HUMSS">HUMSS</option>
                <option value="GAS">GAS</option>
                <option value="TVL">TVL</option>
              </select>
              <FieldError message={errors.strand} />
            </div>

            <div className="grid items-start gap-4 md:grid-cols-[1fr_120px]">
              <div>
                <label className="mb-1 block text-sm font-medium">
                  Upload photo (optional)
                </label>
                <Input
                  ref={fileInputRef}
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  onChange={handleFileChange}
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Accepted: JPG, PNG, WEBP. Maximum size: 2MB.
                </p>
                <FieldError message={errors.photo} />
              </div>

              <div className="flex h-[110px] w-[110px] items-center justify-center overflow-hidden rounded-md border bg-muted">
                {previewUrl ? (
                  <img
                    src={previewUrl}
                    alt="Preview"
                    className="h-full w-full object-cover"
                  />
                ) : (
                  <div className="flex flex-col items-center gap-1 text-xs text-muted-foreground">
                    <ImagePlus className="h-4 w-4" />
                    Preview
                  </div>
                )}
              </div>
            </div>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={clearForm} disabled={loading}>
                Clear
              </Button>
              <Button type="submit" disabled={loading || !isFormValid || !accountVerified}>
                <Upload className="mr-2 h-4 w-4" />
                {loading ? "Submitting..." : "Submit Enrollment"}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <Card className="mx-auto max-w-3xl">
        <CardHeader>
          <CardTitle className="flex items-center gap-2 text-xl">
            <Search className="h-5 w-5" />
            Track Enrollment Status
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {resendMessage && (
            <Alert>
              <AlertTitle>Verification</AlertTitle>
              <AlertDescription>{resendMessage}</AlertDescription>
            </Alert>
          )}

          {trackerError && (
            <Alert variant="destructive">
              <AlertTitle>Tracking Error</AlertTitle>
              <AlertDescription>{trackerError}</AlertDescription>
            </Alert>
          )}

          <form onSubmit={handleTrack} className="grid gap-3 md:grid-cols-2">
            <Input
              placeholder="Reference code (optional)"
              value={trackerForm.reference_code || ""}
              onChange={(e) =>
                setTrackerForm((prev) => ({ ...prev, reference_code: e.target.value }))
              }
            />
            <Input
              type="email"
              placeholder="Email"
              value={trackerForm.email}
              onChange={(e) =>
                setTrackerForm((prev) => ({ ...prev, email: e.target.value }))
              }
            />
            <Input
              placeholder="Last name"
              value={trackerForm.last_name}
              onChange={(e) =>
                setTrackerForm((prev) => ({ ...prev, last_name: e.target.value }))
              }
            />
            <Button type="submit" disabled={trackerLoading} className="md:col-span-2">
              {trackerLoading ? "Checking..." : "Check Status"}
            </Button>
          </form>

          {trackerResult && (
            <div className="rounded-md border border-border bg-muted/20 p-4 text-sm">
              <div className="mb-1 font-semibold">
                {trackerResult.first_name} {trackerResult.last_name}
              </div>
              <div className="mb-1 text-muted-foreground">
                Reference: {trackerResult.reference_code || "Not available"}
              </div>
              <div className="mb-1 text-muted-foreground">{trackerResult.email}</div>
              <div className="mb-2 text-muted-foreground">
                Strand: {trackerResult.strand}
              </div>
              <Badge variant={statusBadgeVariant(trackerResult.status)}>
                {trackerResult.status}
              </Badge>
              <div className="mt-2">
                <Badge variant={trackerResult.email_verified ? "default" : "secondary"}>
                  {trackerResult.email_verified ? "Email Verified" : "Email Not Verified"}
                </Badge>
              </div>
              <div className="mt-2 text-xs text-muted-foreground">
                Submitted:{" "}
                {trackerResult.created_at
                  ? new Date(trackerResult.created_at).toLocaleString()
                  : "Not available"}
              </div>
              {trackerResult.review_note && (
                <div className="mt-2 rounded-md border border-border bg-background p-2 text-xs">
                  <div className="font-medium">Admin Note</div>
                  <div>{trackerResult.review_note}</div>
                </div>
              )}
              {Array.isArray(trackerResult.events) && trackerResult.events.length > 0 && (
                <div className="mt-2 rounded-md border border-border bg-background p-2 text-xs">
                  <div className="mb-1 font-medium">Timeline</div>
                  <div className="space-y-2">
                    {trackerResult.events.map((event) => (
                      <div key={event.id}>
                        <div className="font-medium">{event.event_label}</div>
                        <div className="text-muted-foreground">
                          {event.created_at
                            ? new Date(event.created_at).toLocaleString()
                            : "Not available"}
                        </div>
                        {event.event_note && <div>{event.event_note}</div>}
                      </div>
                    ))}
                  </div>
                </div>
              )}
              {!trackerResult.email_verified && (
                <div className="mt-3">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleResendVerification}
                    disabled={resendLoading}
                  >
                    {resendLoading ? "Resending..." : "Resend Verification Email"}
                  </Button>
                </div>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
