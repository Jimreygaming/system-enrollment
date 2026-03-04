import { useState } from "react";
import { createEnrollment } from "../api";

export default function EnrollmentForm() {
  const [form, setForm] = useState({
    first_name: "",
    last_name: "",
    email: "",
    course: "",
  });

  const handleChange = (e) => {
    setForm({ ...form, [e.target.name]: e.target.value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    await createEnrollment(form);
    alert("Enrollment submitted!");
  };

  return (
    <form onSubmit={handleSubmit}>
      <input
        name="first_name"
        placeholder="First Name"
        onChange={handleChange}
      />
      <input name="last_name" placeholder="Last Name" onChange={handleChange} />
      <input name="email" placeholder="Email" onChange={handleChange} />
      <input name="course" placeholder="Course" onChange={handleChange} />
      <button type="submit">Enroll</button>
    </form>
  );
}
