import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { getPublicStats } from "../services/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

export default function Home() {
  const [stats, setStats] = useState({
    total: 0,
    approved: 0,
    pending: 0,
    verified: 0,
    byStrand: [],
  });

  useEffect(() => {
    const load = async () => {
      try {
        const res = await getPublicStats();
        const payload = res?.data?.data ?? {};
        setStats({
          total: payload?.summary?.total || 0,
          approved: payload?.summary?.approved || 0,
          pending: payload?.summary?.pending || 0,
          verified: payload?.summary?.verified || 0,
          byStrand: Array.isArray(payload.by_strand) ? payload.by_strand : [],
        });
      } catch (err) {
        console.error(err);
      }
    };
    load();
  }, []);

  return (
    <>
      <section className="hero" role="banner">
        <div className="inner">
          <h1>Welcome to Our Senior High Enrollment</h1>
          <p>
            Enroll now and secure your future with the right strand for your
            career path.
          </p>
          <Link to="/login" className="cta">
            Go to Login
          </Link>
        </div>
      </section>

      <main className="container space-y-6">
        <section>
          <h2 className="mb-3 text-center text-2xl font-semibold">
            Live Enrollment Snapshot
          </h2>
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-xs text-muted-foreground">Total</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">{stats.total}</div>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-xs text-muted-foreground">Pending</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">{stats.pending}</div>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-xs text-muted-foreground">Approved</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">{stats.approved}</div>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-xs text-muted-foreground">Verified Emails</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">{stats.verified}</div>
              </CardContent>
            </Card>
          </div>
        </section>

        <section style={{ textAlign: "center", marginTop: "1.6rem" }}>
          <h2>Choose Your Strand</h2>
          <p style={{ color: "#475569" }}>
            We offer trusted strands to help you achieve your goals.
          </p>
        </section>

        <section className="features" style={{ marginTop: "1rem" }}>
          <div className="feature">
            <h3>STEM</h3>
            <p>
              Science, Technology, Engineering & Mathematics for engineering and
              science careers.
            </p>
          </div>

          <div className="feature">
            <h3>ABM</h3>
            <p>
              Accountancy, Business & Management for entrepreneurship and business
              careers.
            </p>
          </div>

          <div className="feature">
            <h3>HUMSS</h3>
            <p>
              Humanities & Social Sciences for education, sociology, and arts.
            </p>
          </div>
        </section>

        {stats.byStrand.length > 0 && (
          <section>
            <h3 className="mb-3 text-lg font-semibold">Current Applicants by Strand</h3>
            <div className="grid gap-2 sm:grid-cols-2 md:grid-cols-3">
              {stats.byStrand.map((item) => (
                <div
                  key={item.strand}
                  className="rounded-md border border-border bg-muted/20 px-3 py-2 text-sm"
                >
                  <div className="font-medium">{item.strand}</div>
                  <div className="text-muted-foreground">{item.total} applicants</div>
                </div>
              ))}
            </div>
          </section>
        )}
      </main>
    </>
  );
}
