/* ========================================
   PeerTutor - Tutoring Management JavaScript
   Author: PeerTutor Team
   Version: 1.0.0
======================================== */

// ========================================
// Tutoring Configuration
// ========================================

const TUTORING_CONFIG = {
    SESSION_DURATIONS: [30, 45, 60, 90, 120], // minutes
    MAX_SESSIONS_PER_DAY: 8,
    MIN_HOURS_BEFORE_SESSION: 1,
    MAX_ADVANCE_BOOKING_DAYS: 30,
    CANCELLATION_HOURS: 24,
    RATING_CATEGORIES: ['knowledge', 'communication', 'punctuality', 'helpfulness', 'overall'],
    SUBJECT_CATEGORIES: [
        'mathematics',
        'physics',
        'chemistry',
        'biology',
        'computer-science',
        'engineering',
        'business',
        'economics',
        'languages',
        'humanities',
        'social-sciences',
        'test-prep'
    ]
};

// ========================================
// Tutor Data Management
// ========================================

/**
 * Tutor class for managing tutor data
 */
class Tutor {
    constructor(data) {
        this.id = data.id || generateId();
        this.name = data.name || '';
        this.email = data.email || '';
        this.bio = data.bio || '';
        this.avatar = data.avatar || null;
        this.subjects = data.subjects || [];
        this.expertise = data.expertise || [];
        this.education = data.education || [];
        this.experience = data.experience || [];
        this.certifications = data.certifications || [];
        this.rating = data.rating || 0;
        this.totalReviews = data.totalReviews || 0;
        this.totalSessions = data.totalSessions || 0;
        this.totalStudents = data.totalStudents || 0;
        this.hourlyRate = data.hourlyRate || 0;
        this.availability = data.availability || [];
        this.languages = data.languages || [];
        this.verified = data.verified || false;
        this.featured = data.featured || false;
        this.createdAt = data.createdAt || new Date().toISOString();
        this.updatedAt = new Date().toISOString();
    }

    // Calculate average rating
    getAverageRating() {
        if (!this.rating) return 0;
        return this.rating.toFixed(1);
    }

    // Get rating stars
    getRatingStars() {
        const stars = [];
        const rating = this.rating || 0;
        
        for (let i = 1; i <= 5; i++) {
            if (i <= Math.floor(rating)) {
                stars.push('fas fa-star');
            } else if (i - rating < 1 && i - rating > 0) {
                stars.push('fas fa-star-half-alt');
            } else {
                stars.push('far fa-star');
            }
        }
        
        return stars;
    }

    // Check if available at specific time
    isAvailable(date, time, duration) {
        const dayOfWeek = new Date(date).getDay();
        const startTime = time;
        const endTime = addMinutesToTime(time, duration);
        
        return this.availability.some(slot => {
            if (slot.dayOfWeek !== dayOfWeek) return false;
            return isTimeInRange(startTime, slot.startTime, slot.endTime) &&
                   isTimeInRange(endTime, slot.startTime, slot.endTime);
        });
    }

    // Get formatted subjects
    getFormattedSubjects() {
        return this.subjects.map(s => s.name).join(', ');
    }

    // Get expertise level for subject
    getExpertiseLevel(subjectId) {
        const subject = this.expertise.find(e => e.subjectId === subjectId);
        return subject ? subject.level : 'beginner';
    }

    // Calculate experience in years
    getTotalExperience() {
        return this.experience.reduce((total, exp) => {
            const years = (new Date(exp.endDate || new Date()) - new Date(exp.startDate)) / (1000 * 60 * 60 * 24 * 365);
            return total + years;
        }, 0).toFixed(1);
    }
}

/**
 * Session class for managing tutoring sessions
 */
class TutoringSession {
    constructor(data) {
        this.id = data.id || generateId();
        this.tutorId = data.tutorId || '';
        this.studentId = data.studentId || '';
        this.subjectId = data.subjectId || '';
        this.subjectName = data.subjectName || '';
        this.topic = data.topic || '';
        this.date = data.date || '';
        this.startTime = data.startTime || '';
        this.endTime = data.endTime || '';
        this.duration = data.duration || 60;
        this.status = data.status || 'pending'; // pending, confirmed, completed, cancelled, no-show
        this.type = data.type || 'online'; // online, in-person, hybrid
        this.location = data.location || '';
        this.meetingLink = data.meetingLink || '';
        this.notes = data.notes || '';
        self.studentNotes = data.studentNotes || '';
        self.tutorNotes = data.tutorNotes || '';
        this.materials = data.materials || [];
        this.recording = data.recording || null;
        this.price = data.price || 0;
        this.paymentStatus = data.paymentStatus || 'pending'; // pending, paid, refunded
        self.paymentMethod = data.paymentMethod || '';
        this.rating = data.rating || null;
        self.review = data.review || null;
        self.cancellationReason = data.cancellationReason || '';
        self.cancelledBy = data.cancelledBy || '';
        self.cancelledAt = data.cancelledAt || null;
        this.createdAt = data.createdAt || new Date().toISOString();
        this.updatedAt = new Date().toISOString();
    }

    // Check if session is upcoming
    isUpcoming() {
        const sessionDateTime = new Date(`${this.date}T${this.startTime}`);
        return sessionDateTime > new Date() && ['pending', 'confirmed'].includes(this.status);
    }

    // Check if session is ongoing
    isOngoing() {
        const now = new Date();
        const sessionStart = new Date(`${this.date}T${this.startTime}`);
        const sessionEnd = new Date(`${this.date}T${this.endTime}`);
        return now >= sessionStart && now <= sessionEnd && this.status === 'confirmed';
    }

    // Check if session is past
    isPast() {
        const sessionEnd = new Date(`${this.date}T${this.endTime}`);
        return sessionEnd < new Date();
    }

    // Check if can be joined
    canJoin() {
        if (this.status !== 'confirmed') return false;
        if (this.type !== 'online') return false;
        
        const now = new Date();
        const sessionStart = new Date(`${this.date}T${this.startTime}`);
        const joinWindowStart = new Date(sessionStart.getTime() - 15 * 60000); // 15 minutes before
        
        return now >= joinWindowStart && this.isOngoing();
    }

    // Check if can be cancelled
    canCancel(userId) {
        if (this.status !== 'pending' && this.status !== 'confirmed') return false;
        
        const sessionStart = new Date(`${this.date}T${this.startTime}`);
        const hoursUntilSession = (sessionStart - new Date()) / (1000 * 60 * 60);
        
        return hoursUntilSession > TUTORING_CONFIG.CANCELLATION_HOURS;
    }

    // Get session duration in hours
    getDurationHours() {
        return (this.duration / 60).toFixed(1);
    }

    // Get formatted session time
    getFormattedTime() {
        return `${formatTime(this.startTime)} - ${formatTime(this.endTime)}`;
    }

    // Get session status badge class
    getStatusBadgeClass() {
        const classes = {
            'pending': 'badge-warning',
            'confirmed': 'badge-success',
            'completed': 'badge-info',
            'cancelled': 'badge-danger',
            'no-show': 'badge-dark'
        };
        return classes[this.status] || 'badge-secondary';
    }
}

// ========================================
// Sample Data
// ========================================

// Sample tutors data
const sampleTutors = [
    new Tutor({
        id: 1,
        name: 'Dr. Sarah Chen',
        email: 'sarah.chen@university.edu',
        bio: 'PhD in Applied Mathematics with 5+ years teaching experience. Specializing in calculus and linear algebra.',
        avatar: 'https://randomuser.me/api/portraits/women/45.jpg',
        subjects: [
            { id: 101, name: 'Calculus I', level: 'advanced' },
            { id: 102, name: 'Calculus II', level: 'advanced' },
            { id: 103, name: 'Linear Algebra', level: 'expert' },
            { id: 104, name: 'Differential Equations', level: 'advanced' }
        ],
        expertise: [
            { subjectId: 101, level: 'advanced' },
            { subjectId: 102, level: 'advanced' },
            { subjectId: 103, level: 'expert' },
            { subjectId: 104, level: 'advanced' }
        ],
        education: [
            {
                degree: 'PhD in Applied Mathematics',
                institution: 'Stanford University',
                year: 2019
            },
            {
                degree: 'MS in Mathematics',
                institution: 'UC Berkeley',
                year: 2015
            }
        ],
        experience: [
            {
                position: 'Teaching Assistant',
                institution: 'Stanford University',
                startDate: '2019-09-01',
                endDate: '2023-06-30',
                description: 'Taught calculus and linear algebra courses'
            }
        ],
        certifications: [
            {
                name: 'Advanced Teaching Certificate',
                issuer: 'Stanford Teaching Center',
                year: 2020
            }
        ],
        rating: 4.9,
        totalReviews: 124,
        totalSessions: 342,
        totalStudents: 156,
        hourlyRate: 45,
        availability: [
            { dayOfWeek: 1, startTime: '09:00', endTime: '17:00' }, // Monday
            { dayOfWeek: 2, startTime: '09:00', endTime: '17:00' }, // Tuesday
            { dayOfWeek: 3, startTime: '09:00', endTime: '17:00' }, // Wednesday
            { dayOfWeek: 4, startTime: '09:00', endTime: '17:00' }, // Thursday
            { dayOfWeek: 5, startTime: '09:00', endTime: '15:00' }  // Friday
        ],
        languages: ['English', 'Mandarin'],
        verified: true,
        featured: true
    }),
    new Tutor({
        id: 2,
        name: 'Prof. James Wilson',
        email: 'j.wilson@university.edu',
        bio: 'Physics researcher with focus on quantum mechanics. Makes complex topics simple and engaging.',
        avatar: 'https://randomuser.me/api/portraits/men/46.jpg',
        subjects: [
            { id: 201, name: 'Physics I', level: 'advanced' },
            { id: 202, name: 'Physics II', level: 'advanced' },
            { id: 203, name: 'Quantum Mechanics', level: 'expert' },
            { id: 204, name: 'Thermodynamics', level: 'advanced' }
        ],
        expertise: [
            { subjectId: 201, level: 'advanced' },
            { subjectId: 202, level: 'advanced' },
            { subjectId: 203, level: 'expert' },
            { subjectId: 204, level: 'advanced' }
        ],
        education: [
            {
                degree: 'PhD in Physics',
                institution: 'MIT',
                year: 2018
            }
        ],
        experience: [
            {
                position: 'Research Assistant',
                institution: 'MIT Physics Lab',
                startDate: '2018-09-01',
                endDate: '2024-01-31',
                description: 'Quantum computing research'
            }
        ],
        rating: 4.8,
        totalReviews: 98,
        totalSessions: 215,
        totalStudents: 89,
        hourlyRate: 55,
        availability: [
            { dayOfWeek: 1, startTime: '13:00', endTime: '21:00' },
            { dayOfWeek: 3, startTime: '13:00', endTime: '21:00' },
            { dayOfWeek: 5, startTime: '09:00', endTime: '17:00' },
            { dayOfWeek: 6, startTime: '10:00', endTime: '16:00' }
        ],
        languages: ['English'],
        verified: true,
        featured: true
    }),
    new Tutor({
        id: 3,
        name: 'Emily Rodriguez',
        email: 'e.rodriguez@university.edu',
        bio: 'Software engineer at Google. Teaching programming fundamentals to advanced algorithms.',
        avatar: 'https://randomuser.me/api/portraits/women/47.jpg',
        subjects: [
            { id: 301, name: 'Python', level: 'expert' },
            { id: 302, name: 'JavaScript', level: 'expert' },
            { id: 303, name: 'Data Structures', level: 'advanced' },
            { id: 304, name: 'Algorithms', level: 'advanced' },
            { id: 305, name: 'Web Development', level: 'advanced' }
        ],
        expertise: [
            { subjectId: 301, level: 'expert' },
            { subjectId: 302, level: 'expert' },
            { subjectId: 303, level: 'advanced' },
            { subjectId: 304, level: 'advanced' },
            { subjectId: 305, level: 'advanced' }
        ],
        education: [
            {
                degree: 'MS in Computer Science',
                institution: 'Stanford University',
                year: 2020
            },
            {
                degree: 'BS in Computer Science',
                institution: 'UC San Diego',
                year: 2018
            }
        ],
        experience: [
            {
                position: 'Software Engineer',
                institution: 'Google',
                startDate: '2020-06-01',
                endDate: null,
                description: 'Frontend development'
            },
            {
                position: 'Teaching Assistant',
                institution: 'Stanford',
                startDate: '2019-09-01',
                endDate: '2020-05-31',
                description: 'CS106A - Introduction to Programming'
            }
        ],
        certifications: [
            {
                name: 'Google Cloud Certified',
                issuer: 'Google',
                year: 2022
            }
        ],
        rating: 5.0,
        totalReviews: 156,
        totalSessions: 412,
        totalStudents: 203,
        hourlyRate: 60,
        availability: [
            { dayOfWeek: 2, startTime: '18:00', endTime: '22:00' },
            { dayOfWeek: 4, startTime: '18:00', endTime: '22:00' },
            { dayOfWeek: 6, startTime: '09:00', endTime: '17:00' },
            { dayOfWeek: 7, startTime: '10:00', endTime: '16:00' }
        ],
        languages: ['English', 'Spanish'],
        verified: true,
        featured: true
    })
];

// Sample sessions data
const sampleSessions = [
    new TutoringSession({
        id: 1,
        tutorId: 1,
        studentId: 101,
        subjectId: 102,
        subjectName: 'Calculus II',
        topic: 'Integration Techniques',
        date: '2024-03-15',
        startTime: '14:00',
        endTime: '15:00',
        duration: 60,
        status: 'confirmed',
        type: 'online',
        meetingLink: 'https://meet.google.com/abc-defg-hij',
        notes: 'Review integration by parts and trigonometric substitution',
        price: 45,
        paymentStatus: 'paid'
    }),
    new TutoringSession({
        id: 2,
        tutorId: 3,
        studentId: 101,
        subjectId: 301,
        subjectName: 'Python',
        topic: 'Data Structures',
        date: '2024-03-17',
        startTime: '16:30',
        endTime: '18:00',
        duration: 90,
        status: 'pending',
        type: 'online',
        notes: 'Cover lists, stacks, queues, and basic algorithms',
        price: 60,
        paymentStatus: 'pending'
    }),
    new TutoringSession({
        id: 3,
        tutorId: 2,
        studentId: 101,
        subjectId: 203,
        subjectName: 'Quantum Mechanics',
        topic: 'Wave Functions',
        date: '2024-03-10',
        startTime: '11:00',
        endTime: '12:00',
        duration: 60,
        status: 'completed',
        type: 'online',
        meetingLink: 'https://zoom.us/j/123456789',
        notes: 'Introduction to quantum mechanics',
        price: 55,
        paymentStatus: 'paid',
        rating: 5,
        review: 'Excellent explanation of complex concepts!'
    })
];

// ========================================
// Tutor Management Functions
// ========================================

/**
 * Get all tutors with optional filters
 */
async function getTutors(filters = {}) {
    try {
        showLoading();
        
        // Simulate API call
        let tutors = await mockGetTutorsAPI(filters);
        
        // Apply filters
        if (filters.subject) {
            tutors = tutors.filter(t => 
                t.subjects.some(s => s.name.toLowerCase().includes(filters.subject.toLowerCase()))
            );
        }
        
        if (filters.minRating) {
            tutors = tutors.filter(t => t.rating >= filters.minRating);
        }
        
        if (filters.maxPrice) {
            tutors = tutors.filter(t => t.hourlyRate <= filters.maxPrice);
        }
        
        if (filters.availability) {
            tutors = tutors.filter(t => 
                t.availability.some(a => a.dayOfWeek === filters.availability)
            );
        }
        
        return tutors;
    } catch (error) {
        console.error('Error fetching tutors:', error);
        showNotification('Failed to load tutors', 'error');
        return [];
    } finally {
        hideLoading();
    }
}

/**
 * Get tutor by ID
 */
async function getTutorById(tutorId) {
    try {
        showLoading();
        
        // Simulate API call
        const tutors = await mockGetTutorsAPI();
        const tutor = tutors.find(t => t.id === parseInt(tutorId));
        
        if (!tutor) {
            showNotification('Tutor not found', 'error');
            return null;
        }
        
        return tutor;
    } catch (error) {
        console.error('Error fetching tutor:', error);
        showNotification('Failed to load tutor', 'error');
        return null;
    } finally {
        hideLoading();
    }
}

/**
 * Mock get tutors API
 */
function mockGetTutorsAPI(filters = {}) {
    return new Promise((resolve) => {
        setTimeout(() => {
            resolve(sampleTutors);
        }, 800);
    });
}

/**
 * Get tutor availability for a specific date
 */
async function getTutorAvailability(tutorId, date) {
    try {
        const tutor = await getTutorById(tutorId);
        if (!tutor) return [];
        
        const dayOfWeek = new Date(date).getDay();
        const daySchedule = tutor.availability.find(a => a.dayOfWeek === dayOfWeek);
        
        if (!daySchedule) return [];
        
        // Generate available time slots
        const slots = generateTimeSlots(daySchedule.startTime, daySchedule.endTime, 60);
        
        // Filter out booked slots
        const bookedSlots = await getBookedSlots(tutorId, date);
        
        return slots.filter(slot => 
            !bookedSlots.some(booked => 
                isTimeOverlap(slot.start, slot.end, booked.start, booked.end)
            )
        );
    } catch (error) {
        console.error('Error getting availability:', error);
        return [];
    }
}

/**
 * Generate time slots
 */
function generateTimeSlots(startTime, endTime, duration) {
    const slots = [];
    let current = startTime;
    
    while (compareTimes(current, endTime) < 0) {
        const end = addMinutesToTime(current, duration);
        if (compareTimes(end, endTime) <= 0) {
            slots.push({
                start: current,
                end: end,
                formatted: `${formatTime(current)} - ${formatTime(end)}`
            });
        }
        current = addMinutesToTime(current, 30); // 30-minute increments
    }
    
    return slots;
}

/**
 * Get booked slots for tutor on date
 */
async function getBookedSlots(tutorId, date) {
    // Simulate API call
    return new Promise((resolve) => {
        setTimeout(() => {
            const booked = sampleSessions
                .filter(s => s.tutorId === parseInt(tutorId) && s.date === date)
                .map(s => ({
                    start: s.startTime,
                    end: s.endTime
                }));
            resolve(booked);
        }, 500);
    });
}

// ========================================
// Session Management Functions
// ========================================

/**
 * Create new tutoring session
 */
async function createSession(sessionData) {
    try {
        showLoading();
        
        // Validate session data
        const validation = validateSession(sessionData);
        if (!validation.valid) {
            showNotification(validation.error, 'error');
            return null;
        }
        
        // Simulate API call
        const session = await mockCreateSessionAPI(sessionData);
        
        if (session) {
            showNotification('Session created successfully!', 'success');
            
            // Send notifications
            sendSessionNotifications(session);
            
            return session;
        } else {
            showNotification('Failed to create session', 'error');
            return null;
        }
    } catch (error) {
        console.error('Error creating session:', error);
        showNotification('Failed to create session', 'error');
        return null;
    } finally {
        hideLoading();
    }
}

/**
 * Validate session data
 */
function validateSession(data) {
    if (!data.tutorId) {
        return { valid: false, error: 'Tutor is required' };
    }
    
    if (!data.subjectId) {
        return { valid: false, error: 'Subject is required' };
    }
    
    if (!data.date) {
        return { valid: false, error: 'Date is required' };
    }
    
    if (!data.startTime) {
        return { valid: false, error: 'Start time is required' };
    }
    
    if (!data.duration) {
        return { valid: false, error: 'Duration is required' };
    }
    
    // Check if date is in the past
    const sessionDate = new Date(`${data.date}T${data.startTime}`);
    if (sessionDate < new Date()) {
        return { valid: false, error: 'Cannot book sessions in the past' };
    }
    
    // Check advance booking limit
    const maxDate = new Date();
    maxDate.setDate(maxDate.getDate() + TUTORING_CONFIG.MAX_ADVANCE_BOOKING_DAYS);
    if (sessionDate > maxDate) {
        return { valid: false, error: `Cannot book more than ${TUTORING_CONFIG.MAX_ADVANCE_BOOKING_DAYS} days in advance` };
    }
    
    return { valid: true };
}

/**
 * Mock create session API
 */
function mockCreateSessionAPI(sessionData) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const session = new TutoringSession({
                id: sampleSessions.length + 1,
                ...sessionData,
                status: 'pending',
                createdAt: new Date().toISOString()
            });
            resolve(session);
        }, 1000);
    });
}

/**
 * Update session status
 */
async function updateSessionStatus(sessionId, status, reason = '') {
    try {
        showLoading();
        
        // Simulate API call
        const updated = await mockUpdateSessionAPI(sessionId, { status, reason });
        
        if (updated) {
            showNotification(`Session ${status} successfully!`, 'success');
            
            // Send notifications
            sendSessionStatusNotification(sessionId, status);
            
            return updated;
        } else {
            showNotification('Failed to update session', 'error');
            return null;
        }
    } catch (error) {
        console.error('Error updating session:', error);
        showNotification('Failed to update session', 'error');
        return null;
    } finally {
        hideLoading();
    }
}

/**
 * Mock update session API
 */
function mockUpdateSessionAPI(sessionId, updates) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const session = sampleSessions.find(s => s.id === parseInt(sessionId));
            if (session) {
                Object.assign(session, updates);
                session.updatedAt = new Date().toISOString();
                resolve(session);
            } else {
                resolve(null);
            }
        }, 800);
    });
}

/**
 * Get user sessions
 */
async function getUserSessions(userId, role = 'student') {
    try {
        showLoading();
        
        // Simulate API call
        const sessions = await mockGetSessionsAPI(userId, role);
        
        // Sort by date (most recent first)
        return sessions.sort((a, b) => 
            new Date(`${b.date}T${b.startTime}`) - new Date(`${a.date}T${a.startTime}`)
        );
    } catch (error) {
        console.error('Error fetching sessions:', error);
        showNotification('Failed to load sessions', 'error');
        return [];
    } finally {
        hideLoading();
    }
}

/**
 * Mock get sessions API
 */
function mockGetSessionsAPI(userId, role) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const sessions = sampleSessions.filter(s => 
                role === 'student' ? s.studentId === parseInt(userId) : s.tutorId === parseInt(userId)
            );
            resolve(sessions);
        }, 800);
    });
}

/**
 * Get session by ID
 */
async function getSessionById(sessionId) {
    try {
        showLoading();
        
        // Simulate API call
        const session = await mockGetSessionAPI(sessionId);
        
        if (!session) {
            showNotification('Session not found', 'error');
            return null;
        }
        
        return session;
    } catch (error) {
        console.error('Error fetching session:', error);
        showNotification('Failed to load session', 'error');
        return null;
    } finally {
        hideLoading();
    }
}

/**
 * Mock get session API
 */
function mockGetSessionAPI(sessionId) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const session = sampleSessions.find(s => s.id === parseInt(sessionId));
            resolve(session || null);
        }, 500);
    });
}

// ========================================
// Review Functions
// ========================================

/**
 * Submit session review
 */
async function submitReview(sessionId, reviewData) {
    try {
        showLoading();
        
        if (!reviewData.rating || reviewData.rating < 1 || reviewData.rating > 5) {
            showNotification('Please provide a rating between 1 and 5', 'error');
            return false;
        }
        
        // Simulate API call
        const success = await mockSubmitReviewAPI(sessionId, reviewData);
        
        if (success) {
            showNotification('Review submitted successfully!', 'success');
            
            // Update tutor rating
            await updateTutorRating(reviewData.tutorId);
            
            return true;
        } else {
            showNotification('Failed to submit review', 'error');
            return false;
        }
    } catch (error) {
        console.error('Error submitting review:', error);
        showNotification('Failed to submit review', 'error');
        return false;
    } finally {
        hideLoading();
    }
}

/**
 * Mock submit review API
 */
function mockSubmitReviewAPI(sessionId, reviewData) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const session = sampleSessions.find(s => s.id === parseInt(sessionId));
            if (session) {
                session.rating = reviewData.rating;
                session.review = reviewData.comment;
                resolve(true);
            } else {
                resolve(false);
            }
        }, 800);
    });
}

/**
 * Update tutor rating based on reviews
 */
async function updateTutorRating(tutorId) {
    try {
        const sessions = sampleSessions.filter(s => s.tutorId === parseInt(tutorId) && s.rating);
        
        if (sessions.length === 0) return;
        
        const totalRating = sessions.reduce((sum, s) => sum + s.rating, 0);
        const averageRating = totalRating / sessions.length;
        
        const tutor = sampleTutors.find(t => t.id === parseInt(tutorId));
        if (tutor) {
            tutor.rating = averageRating;
            tutor.totalReviews = sessions.length;
        }
    } catch (error) {
        console.error('Error updating tutor rating:', error);
    }
}

// ========================================
// Calendar Functions
// ========================================

/**
 * Generate calendar for month
 */
function generateCalendar(year, month, sessions = []) {
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);
    
    const startDate = new Date(firstDay);
    startDate.setDate(startDate.getDate() - startDate.getDay());
    
    const endDate = new Date(lastDay);
    endDate.setDate(endDate.getDate() + (6 - endDate.getDay()));
    
    const calendar = [];
    let currentDate = new Date(startDate);
    
    while (currentDate <= endDate) {
        const week = [];
        for (let i = 0; i < 7; i++) {
            const dateStr = currentDate.toISOString().split('T')[0];
            const daySessions = sessions.filter(s => s.date === dateStr);
            
            week.push({
                date: new Date(currentDate),
                dateStr: dateStr,
                isCurrentMonth: currentDate.getMonth() === month,
                isToday: isToday(currentDate),
                sessions: daySessions,
                sessionCount: daySessions.length
            });
            
            currentDate.setDate(currentDate.getDate() + 1);
        }
        calendar.push(week);
    }
    
    return calendar;
}

/**
 * Check if date is today
 */
function isToday(date) {
    const today = new Date();
    return date.getDate() === today.getDate() &&
           date.getMonth() === today.getMonth() &&
           date.getFullYear() === today.getFullYear();
}

// ========================================
// Time Utility Functions
// ========================================

/**
 * Format time (HH:MM to readable format)
 */
function formatTime(time) {
    const [hours, minutes] = time.split(':');
    const hour = parseInt(hours);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const hour12 = hour % 12 || 12;
    return `${hour12}:${minutes} ${ampm}`;
}

/**
 * Compare two times
 */
function compareTimes(time1, time2) {
    const [h1, m1] = time1.split(':').map(Number);
    const [h2, m2] = time2.split(':').map(Number);
    
    if (h1 !== h2) return h1 - h2;
    return m1 - m2;
}

/**
 * Add minutes to time
 */
function addMinutesToTime(time, minutes) {
    const [hours, mins] = time.split(':').map(Number);
    const totalMinutes = hours * 60 + mins + minutes;
    const newHours = Math.floor(totalMinutes / 60) % 24;
    const newMins = totalMinutes % 60;
    return `${String(newHours).padStart(2, '0')}:${String(newMins).padStart(2, '0')}`;
}

/**
 * Check if time ranges overlap
 */
function isTimeOverlap(start1, end1, start2, end2) {
    return compareTimes(start1, end2) < 0 && compareTimes(start2, end1) < 0;
}

// ========================================
// Notification Functions
// ========================================

/**
 * Send session notifications
 */
function sendSessionNotifications(session) {
    // Notify tutor
    showNotification(`New session request from ${session.studentName}`, 'info');
    
    // Notify student
    showNotification(`Session request sent to ${session.tutorName}`, 'success');
    
    // In real app, this would send emails/push notifications
    debugLog('Session notifications sent:', session);
}

/**
 * Send session status notification
 */
function sendSessionStatusNotification(sessionId, status) {
    const messages = {
        'confirmed': 'Session confirmed!',
        'cancelled': 'Session cancelled',
        'completed': 'Session completed',
        'no-show': 'Student did not show up'
    };
    
    showNotification(messages[status] || `Session ${status}`, 'info');
}

// ========================================
// Export functions
// ========================================

// Make functions available globally
window.Tutoring = {
    // Classes
    Tutor,
    TutoringSession,
    
    // Tutor functions
    getTutors,
    getTutorById,
    getTutorAvailability,
    
    // Session functions
    createSession,
    getSessionById,
    getUserSessions,
    updateSessionStatus,
    
    // Review functions
    submitReview,
    
    // Calendar functions
    generateCalendar,
    
    // Utility functions
    formatTime,
    compareTimes,
    addMinutesToTime,
    isTimeOverlap,
    
    // Sample data
    sampleTutors,
    sampleSessions
};

// Export individual functions
window.getTutors = getTutors;
window.createSession = createSession;
window.getUserSessions = getUserSessions;
window.updateSessionStatus = updateSessionStatus;
window.submitReview = submitReview;

// ========================================
// Initialize tutoring features
// ========================================

document.addEventListener('DOMContentLoaded', function() {
    debugLog('Tutoring.js initialized');
    
    // Load featured tutors on homepage
    if (document.getElementById('featuredTutors')) {
        loadFeaturedTutors();
    }
    
    // Load tutor calendar if on tutor profile
    if (document.getElementById('tutorCalendar')) {
        loadTutorCalendar();
    }
});

/**
 * Load featured tutors on homepage
 */
async function loadFeaturedTutors() {
    const tutors = await getTutors({ featured: true });
    const container = document.getElementById('featuredTutors');
    
    if (container && tutors.length > 0) {
        container.innerHTML = tutors.slice(0, 4).map(tutor => `
            <div class="tutor-card" onclick="viewTutor(${tutor.id})">
                <div class="tutor-header">
                    <img src="${tutor.avatar}" alt="${tutor.name}" class="tutor-avatar">
                </div>
                <div class="tutor-info">
                    <h3>${tutor.name}</h3>
                    <p class="tutor-subject">${tutor.getFormattedSubjects()}</p>
                    <div class="tutor-rating">
                        ${tutor.getRatingStars().map(star => `<i class="${star}"></i>`).join('')}
                        <span>(${tutor.totalReviews} reviews)</span>
                    </div>
                    <p class="tutor-bio">${tutor.bio.substring(0, 100)}...</p>
                </div>
                <div class="tutor-footer">
                    <span class="tutor-price">$${tutor.hourlyRate}/hr</span>
                    <button class="btn-primary" onclick="event.stopPropagation(); bookTutor(${tutor.id})">
                        Book Now
                    </button>
                </div>
            </div>
        `).join('');
    }
}

/**
 * Load tutor calendar
 */
async function loadTutorCalendar() {
    const urlParams = new URLSearchParams(window.location.search);
    const tutorId = urlParams.get('id');