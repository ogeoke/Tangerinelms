<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Known technical and soft skills. CVs name skills in very different places (a "Technical Skills"
 * list, a "Soft Skills" list, or only inside the job descriptions), so the rules engine also looks
 * for these terms in the text. Technical terms are searched in the whole CV; soft skills only in
 * the skills and summary sections, where they are meant as skills and not as ordinary words.
 */
final class SkillDictionary
{
    public const TECH = [
        'Python', 'Java', 'JavaScript', 'TypeScript', 'C++', 'C#', 'Golang', 'Rust', 'PHP', 'Ruby', 'Swift', 'Kotlin', 'Scala', 'R Programming',
        'SQL', 'NoSQL', 'HTML', 'CSS', 'React', 'React Native', 'Angular', 'Vue.js', 'Node.js', 'Django', 'Flask', 'FastAPI', 'Spring Boot',
        '.NET', 'Laravel', 'GraphQL', 'REST API', 'gRPC', 'Microservices', 'Docker', 'Kubernetes', 'Terraform', 'Ansible', 'Jenkins', 'CI/CD',
        'Git', 'GitHub', 'GitLab', 'AWS', 'Azure', 'Google Cloud', 'Linux', 'PostgreSQL', 'MySQL', 'MongoDB', 'Redis', 'DynamoDB', 'Kafka',
        'RabbitMQ', 'Elasticsearch', 'Hadoop', 'Airflow', 'Tableau', 'Power BI', 'Excel', 'Microsoft Excel', 'PowerPoint', 'Salesforce', 'SAP',
        'Figma', 'Jira', 'Agile', 'Scrum', 'Kanban', 'Machine Learning', 'Data Analysis', 'Data Science', 'Data Visualization', 'TensorFlow',
        'PyTorch', 'Pandas', 'NumPy', 'OAuth2', 'JWT', 'Selenium', 'Postman', 'Zapier', 'Moodle', 'SCORM', 'Articulate Storyline', 'Camtasia',
        'Photoshop', 'QuickBooks', 'Power Automate', 'Financial Modelling', 'Financial Reporting', 'Risk Management', 'Cybersecurity',
        'Network Security', 'DevOps', 'Cloud Computing', 'API Design', 'Unit Testing', 'Test Automation', 'UX Design', 'SEO',
    ];

    public const SOFT = [
        'Leadership', 'Team Leadership', 'Communication', 'Teamwork', 'Collaboration', 'Problem Solving', 'Critical Thinking', 'Time Management',
        'Stakeholder Management', 'Project Management', 'Negotiation', 'Presentation', 'Public Speaking', 'Mentoring', 'Coaching',
        'Adaptability', 'Decision Making', 'Customer Service', 'Conflict Resolution', 'Strategic Planning', 'Analytical Thinking',
        'Creativity', 'Attention to Detail', 'Emotional Intelligence', 'Relationship Management',
    ];

    /** Terms that are also ordinary words: only matched with exactly this capitalisation. */
    private const CASE_SENSITIVE = ['Excel', 'Swift', 'Rust', 'Ruby', 'Scala', 'Flask', 'Git', 'Kafka', 'Agile', 'Scrum', 'Kanban', 'React', 'Angular', 'Java', 'SAP', 'SEO', 'Presentation'];

    /**
     * @param string[] $terms
     *
     * @return string[] the terms found in the text, in the order of $terms
     */
    public static function find(string $text, array $terms): array
    {
        $found = [];
        foreach ($terms as $term) {
            $flags = in_array($term, self::CASE_SENSITIVE, true) ? 'u' : 'iu';
            $re = '/(?<![A-Za-z0-9+#.])' . preg_quote($term, '/') . '(?![A-Za-z0-9+#])/' . $flags;
            if (preg_match($re, $text)) {
                $found[] = $term;
            }
        }

        return $found;
    }
}
