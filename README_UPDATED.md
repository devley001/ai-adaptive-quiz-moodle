# AI Adaptive Quiz - Moodle Block (block_aiquizgen) - UPDATED

## Overview
This Moodle block implements a comprehensive Generative AI-driven personalized assessment system that combines Item Response Theory (IRT) with Bloom's Taxonomy to deliver adaptive learning experiences.

## Key Features Implemented

### 1. **Pedagogical Engine Integration**
- **IRT Implementation**: Dynamic difficulty adjustment based on student ability levels (-3 to +3 scale)
- **Bloom's Taxonomy**: Questions structured across all 6 cognitive levels (Remember → Create)
- **Assessment Types**: Formative and diagnostic assessments with appropriate feedback

### 2. **AI-Powered Question Generation**
- **OpenAI GPT-4o-mini Integration**: Context-aware question generation
- **Course Content Analysis**: Questions generated from actual Moodle course materials
- **Adaptive Prompting**: Assessment type and difficulty automatically determined

### 3. **Comprehensive Analytics Dashboard**
- **Educator Dashboard**: `/blocks/aiquizgen/educator_dashboard.php`
- **Student Performance Tracking**: Ability progression, response times, success rates
- **Bloom's Level Analysis**: Performance breakdown by cognitive levels
- **Progress Trends**: Visual indicators for student improvement

### 4. **Enhanced Database Schema**
- **Questions Table**: `block_aiq_question` with assessment_type field
- **Student Tracking**: `block_aiq_student` for ability levels
- **Performance Logs**: `block_aiq_log` with response time tracking

## Installation

1. Drop the `block_aiquizgen` folder into `moodle/blocks/`
2. Create `.env` file in Moodle root:
   ```
   OPENAI_API_KEY=sk-proj-your-real-key-here
   ```
3. Run database upgrade to create tables
4. Seed sample questions: `/blocks/aiquizgen/seed_questions.php`

## Technical Architecture

### Core Components
- **Plugin Core**: Coordinates Moodle Quiz Module with ChatGPT API
- **Pedagogical Engine**: Implements IRT + Bloom's Taxonomy framework
- **Question Database**: Stores questions with cognitive level tagging
- **Performance Analytics**: Tracks student progress and identifies intervention needs

### Assessment Framework
| Theory | Role | Impact |
|--------|------|--------|
| IRT (Item Response Theory) | Adjusts difficulty dynamically | Provides measurement precision |
| Bloom's Taxonomy | Structures questions across cognitive levels | Encourages deep learning and critical thinking |

### Question Progression Example
1. **Diagnostic** (Bloom 1-2): "Define a binary tree" → Identifies knowledge gaps
2. **Formative** (Bloom 3-4): "Implement depth-first search" → Builds application skills  
3. **Advanced** (Bloom 5-6): "Evaluate algorithm efficiency" → Develops critical thinking

## Usage Workflow

1. **Initial Assessment**: System determines student's baseline ability using diagnostic questions
2. **Adaptive Questioning**: IRT algorithm selects appropriately challenging questions
3. **Real-time Feedback**: Detailed explanations based on cognitive level and performance
4. **Progress Tracking**: Educators monitor student advancement through dashboard
5. **Intervention Alerts**: System identifies students requiring additional support

## Files Updated/Added

### New Files
- `educator_dashboard.php` - Comprehensive analytics interface
- `README_UPDATED.md` - This documentation

### Enhanced Files
- `db/install.xml` - Fixed table naming, added assessment_type and response_time fields
- `classes/pedagogical_engine.php` - Enhanced with diagnostic insights and assessment type awareness
- `externallib.php` - Added response time tracking and assessment type determination
- `block_aiquizgen.php` - Added educator dashboard link and response time tracking
- `seed_questions.php` - Added assessment type categorization to sample questions
- `ajax.php` - Enhanced to handle response time data

## Requirements Met

✅ **IRT Integration**: Dynamic difficulty adjustment based on student ability
✅ **Bloom's Taxonomy**: Questions structured across all cognitive levels  
✅ **Formative/Diagnostic Assessment**: Proper categorization and feedback
✅ **Educator Dashboard**: Comprehensive student progress visualization
✅ **Performance Analytics**: Detailed tracking of cognitive development
✅ **Course Integration**: Context-aware question generation from Moodle content
✅ **Real-time Adaptation**: Questions adjust based on performance patterns

This implementation fully aligns with the proposed Generative AI model for supporting personalized learning in computer science education.