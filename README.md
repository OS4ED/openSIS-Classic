<div align="center">

<img src="docs/readme/opensis-logo-light.svg#gh-dark-mode-only" alt="openSIS logo" width="210">

# openSIS Classic

### Community Edition

**Free, open-source Student Information System for educational institutions.**

[![Community Edition](https://img.shields.io/badge/Community%20Edition-9.3-1769aa)](https://github.com/OS4ED/openSIS-Classic)
[![License](https://img.shields.io/badge/License-GPL%20v2-2e7d32)](docs/License.txt)
[![GitHub Stars](https://img.shields.io/github/stars/OS4ED/openSIS-Classic?style=flat)](https://github.com/OS4ED/openSIS-Classic/stargazers)
[![GitHub Forks](https://img.shields.io/github/forks/OS4ED/openSIS-Classic?style=flat)](https://github.com/OS4ED/openSIS-Classic/forks)

[Download Source Code](https://github.com/OS4ED/openSIS-Classic/archive/refs/heads/master.zip) · [Installation Guide](docs/openSIS-CE%20Installation%20Guide.pdf) · [GitHub Issues](https://github.com/OS4ED/openSIS-Classic/issues) · [Official Website](https://opensis.com/)

</div>

---

## About openSIS Classic

openSIS Classic is the self-hosted, open-source Community Edition of openSIS, developed by Open Solutions for Education, Inc. (OS4Ed).

It helps K–12 schools, higher education institutions, trade schools and other educational organizations centralize student records and manage everyday academic and administrative processes.

Built with PHP and a MySQL-compatible database, openSIS Classic gives institutions access to the source code and control over their own deployment. It can be configured to manage one or multiple schools within a single installation.

## What you can do with openSIS Classic

| Capability | What it helps you manage |
| --- | --- |
| Student Information | Student profiles, demographic details and enrollment records |
| Staff Management | Staff profiles and institutional records |
| School Administration | School information, academic calendars and marking periods |
| Courses and Scheduling | Course setup, class schedules and student enrollment in classes |
| Attendance | Attendance recording and reporting |
| Grades and Teacher Gradebook | Grade entry and classroom assessment records |
| Academic Reporting | Progress reports, report cards and transcripts |
| Portals | Access for students and parents to relevant academic information |
| Communication | Built-in communication tools |
| Data Import | Bulk import of supported institutional data |

## Product screenshots

Explore the core modules of openSIS Classic through these illustrative screenshots. The images have been edited to replace test-server records with fictional demonstration data; they are not live student records or unedited application captures. Select an image to view it at full size.

| Student Information | Student Scheduling |
| :--- | :--- |
| [![Student profile](docs/readme/screenshots/student-profile.png)](docs/readme/screenshots/student-profile.png) | [![Student schedule](docs/readme/screenshots/student-schedule.png)](docs/readme/screenshots/student-schedule.png) |
| Manage demographic, enrollment and access details. | Organize course schedules and class enrollments. |

| Teacher Gradebook | Attendance |
| :--- | :--- |
| [![Teacher gradebook](docs/readme/screenshots/teacher-gradebook.png)](docs/readme/screenshots/teacher-gradebook.png) | [![Attendance](docs/readme/screenshots/attendance.png)](docs/readme/screenshots/attendance.png) |
| Record assessment scores and monitor student grades. | Record and review class attendance. |

| Report Card | Transcript |
| :--- | :--- |
| [![Student report card](docs/readme/screenshots/report-card.png)](docs/readme/screenshots/report-card.png) | [![Student transcript](docs/readme/screenshots/transcript.png)](docs/readme/screenshots/transcript.png) |
| View academic performance by marking period. | Review completed courses, credit hours and GPA. |

## Who is it for?

- Schools and institutions with IT resources to manage their own hosting and system administration.
- Educational organizations looking for an open-source SIS with core academic and administrative functionality.
- Developers and technology partners interested in adapting or contributing to an open-source educational software project.

## Choose the right openSIS for your institution

openSIS Classic and openSIS SaaS are distinct offerings from OS4Ed.

| | openSIS Classic — Community Edition | openSIS SaaS |
| --- | --- | --- |
| Deployment | Self-hosted | Managed cloud |
| Software license | Open source | Commercial |
| Pricing model | No software license fee | Subscription |
| Infrastructure and maintenance | Managed by the institution or its hosting provider | Managed cloud service |
| Product access | GitHub repository | [opensis.com](https://opensis.com/) |

**Looking for a fully managed cloud SIS?** Explore [openSIS SaaS](https://opensis.com/) for a modern institutional management platform with cloud hosting and additional capabilities available by subscription plan.

## Get started

### Download

Download the [source code](https://github.com/OS4ED/openSIS-Classic/archive/refs/heads/master.zip) or clone the repository:

```bash
git clone https://github.com/OS4ED/openSIS-Classic.git
```

The default branch is `master`. Check the version and changes before selecting code for a production deployment.

### System requirements

The project documents the following software compatibility for Community Edition:

| Component | Documented requirement |
| --- | --- |
| Web server | Apache 2.4 or newer |
| Database | MySQL 5.7, MySQL 8.0 or MariaDB 10.4.x |
| PHP | PHP 8.x, using a supported, security-patched version compatible with the application |

> [!IMPORTANT]
> Some database versions listed above are legacy compatibility targets, not recommendations for a new production installation. Use a security-maintained database and PHP release, and validate compatibility in a test environment before deploying or upgrading.

### Verified deployment environment — Community Edition 9.3

The following configuration has been confirmed on the openSIS Classic test server:

| Component | Installed version |
| --- | --- |
| Operating system | Ubuntu 24.04.3 LTS |
| Web server | Apache 2.4.58 |
| Database | MySQL 8.0.46 |
| PHP CLI | 8.5.12 |
| PHP-FPM | 8.5 series (running) |

This is a verified deployment example, not an exhaustive compatibility matrix. Use supported, security-maintained components and test updates before deploying to production.

### Installation and maintenance

- [Community Edition Installation Guide (PDF)](docs/openSIS-CE%20Installation%20Guide.pdf)
- [PHP upgrade guidance](UPGRADE.md)

Follow the installation guide to configure your web server, database and application. Back up both application files and the database before upgrading an existing installation, and verify functionality in a test environment before applying changes to production.

## Security

### PHP security notice — October 2026

PHP security updates released on October 21, 2026 addressed CVE-2026-109618 and CVE-2026-109619. For the PHP branches listed below, the following were the initial fixed versions:

- PHP 8.3.36
- PHP 8.4.27
- PHP 8.5.12

Use the latest security-patched release of a supported, compatible PHP branch rather than treating these versions as the current recommended versions.

These vulnerabilities concern the PHP runtime itself. Installing openSIS updates does not replace the need to patch PHP on the hosting server. See the [official PHP security advisory](https://www.php.net/news/2026-10-21-5/security-advisory-critical-remote-code-execution-vulnerabilities-update-now) for details.

### Responsible vulnerability disclosure

If you discover a potential security vulnerability in openSIS Classic, please report it privately through the official support contact, [info@os4ed.com](mailto:info@os4ed.com), with a description of the affected version and issue.

Please avoid posting vulnerability details, student records, database exports, credentials or other sensitive information in public GitHub issues.

Self-hosted installations require ongoing attention to operating system, database, web server and application updates, HTTPS, access control and backups.

## Support and community

For general support inquiries, email [info@os4ed.com](mailto:info@os4ed.com). For community bug reports and suggestions, use [GitHub Issues](https://github.com/OS4ED/openSIS-Classic/issues).

### Contributions

We welcome contributions from the open-source community.

- Search [existing issues](https://github.com/OS4ED/openSIS-Classic/issues) before reporting a new bug.
- Include your openSIS version, environment details and reproducible steps when submitting an issue.
- For code contributions, fork the repository, work in a separate branch, test the changes and submit a pull request.
- Do not include real student data, credentials or other confidential information in issues or pull requests.

## License

openSIS Classic is distributed under the GNU General Public License (GPL), version 2. For the full license terms, see [License.txt](docs/License.txt).

---

<div align="center">

Developed by **[Open Solutions for Education, Inc. (OS4Ed)](https://opensis.com/)**

[Official Website](https://opensis.com/) · [GitHub Organization](https://github.com/OS4ED) · [Community Edition Repository](https://github.com/OS4ED/openSIS-Classic)

</div>
