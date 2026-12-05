// The deck icon set (config/decks.php → icons). Generated list: keep in step with the config.
import {
    Shield, ShieldCheck, Lock, Eye, EyeOff, Scale, Gavel, BookOpen, MessageCircle, Megaphone, Users, UserCheck, Baby, School, GraduationCap, Smartphone, Laptop, Wifi, WifiOff, Bot, Brain, Lightbulb, Sparkles, Heart, HandHeart, Handshake, Flag, Target, Compass, Map, Clock, Calendar, Bell, Search, ThumbsUp, ThumbsDown, AlertTriangle, CheckCircle, Star, Rocket, Accessibility, Ear, Globe,
} from 'lucide-react';

export const ICONS = {
    'shield': Shield,
    'shield-check': ShieldCheck,
    'lock': Lock,
    'eye': Eye,
    'eye-off': EyeOff,
    'scale': Scale,
    'gavel': Gavel,
    'book-open': BookOpen,
    'message-circle': MessageCircle,
    'megaphone': Megaphone,
    'users': Users,
    'user-check': UserCheck,
    'baby': Baby,
    'school': School,
    'graduation-cap': GraduationCap,
    'smartphone': Smartphone,
    'laptop': Laptop,
    'wifi': Wifi,
    'wifi-off': WifiOff,
    'bot': Bot,
    'brain': Brain,
    'lightbulb': Lightbulb,
    'sparkles': Sparkles,
    'heart': Heart,
    'hand-heart': HandHeart,
    'handshake': Handshake,
    'flag': Flag,
    'target': Target,
    'compass': Compass,
    'map': Map,
    'clock': Clock,
    'calendar': Calendar,
    'bell': Bell,
    'search': Search,
    'thumbs-up': ThumbsUp,
    'thumbs-down': ThumbsDown,
    'alert-triangle': AlertTriangle,
    'check-circle': CheckCircle,
    'star': Star,
    'rocket': Rocket,
    'accessibility': Accessibility,
    'ear': Ear,
    'globe': Globe,
};

export function DeckIcon({ name, ...props }) {
    const Icon = ICONS[name];
    return Icon ? <Icon aria-hidden="true" {...props} /> : null;
}
